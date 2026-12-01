<?php
// The owner selects a release from the project's published channel. No migration code lives here.
const SPS_RELEASE_SOURCE='https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/refs/heads/main/docs/downloads/';
function sps_release_fetch(string $name,int $limit,callable $write): void {
    $request=curl_init(SPS_RELEASE_SOURCE.rawurlencode($name));
    $received=0;
    curl_setopt_array($request,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_USERAGENT=>'SkyBridge-CMS',
        CURLOPT_HTTPHEADER=>['Accept-Encoding: identity'],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($request,string $chunk) use (&$received,$limit,$write): int {
            $length=strlen($chunk);
            if ($length>$limit-$received) return 0;
            $write($chunk);
            $received+=$length;
            return $length;
        }]);
    if (curl_exec($request)!==true||curl_getinfo($request,CURLINFO_RESPONSE_CODE)!==200)
        throw new RuntimeException('up_offline');
}
function sps_release_read(string $name,int $limit): string {
    $bytes='';
    sps_release_fetch($name,$limit,static function(string $chunk) use (&$bytes) {$bytes.=$chunk;});
    return $bytes;
}
function sps_release_save_archive(string $path,array $offer,?callable $fetch=null): void {
    $fetch??='sps_release_fetch';
    $out=fopen($path,'xb');
    if (!$out) throw new RuntimeException('up_storage');
    $hash=hash_init('sha256');$bytes=0;
    try {
        $fetch($offer['file'],$offer['bytes'],static function(string $chunk) use ($out,$offer,$hash,&$bytes) {
            $length=strlen($chunk);
            if ($length>$offer['bytes']-$bytes) throw new RuntimeException('up_offline');
            if (fwrite($out,$chunk)!==$length) throw new RuntimeException('up_storage');
            hash_update($hash,$chunk);$bytes+=$length;
        });
        if (!fflush($out)) throw new RuntimeException('up_storage');
        if ($bytes!==$offer['bytes']||!hash_equals($offer['sha256'],hash_final($hash))) throw new RuntimeException('up_offline');
    } finally {fclose($out);}
}
function sps_release_offer(string $json): array {
    $r=json_decode($json,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($r)||!is_int($r['build']??null)||$r['build']<1||!is_int($r['bytes']??null)||$r['bytes']<1
        ||!is_string($r['file']??null)||!preg_match('/^SkyBridge-CMS-[a-zA-Z0-9._-]+-folder\.zip$/D',$r['file'])
        ||!is_string($r['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['sha256'])
        ||!is_string($r['version']??null)||!is_string($r['changes']??null)) throw new RuntimeException('up_offline');
    return $r;
}
function sps_release_unpack(string $site,string $archive,string $stage): void {
    $zip=new ZipArchive();
    if ($zip->open($archive,ZipArchive::RDONLY)!==true) throw new RuntimeException('up_offline');
    try {
        $names=['.htaccess','folder.php','index.php','release.json','release.zip','template.php'];
        if ($zip->numFiles!==count($names)) throw new RuntimeException('up_offline');
        foreach ($names as $name) {
            $input=$zip->getStream($name);
            if (!$input) throw new RuntimeException('up_offline');
            $out=fopen($stage.'/'.$name,'xb');
            if (!$out) {fclose($input);throw new RuntimeException('up_storage');}
            try {
                $count=stream_copy_to_stream($input,$out);
                if ($count===false||$count!==$zip->statName($name)['size']||!fflush($out)) throw new RuntimeException('up_storage');
            } finally {fclose($input);fclose($out);}
        }
    } finally {$zip->close();}
    if (file_exists($site.'/install')||is_link($site.'/install')) throw new RuntimeException('up_existing');
    if (!rename($stage,$site.'/install')) throw new RuntimeException('up_storage');
}
function sps_release_can_install(string $site): bool {
    return is_writable($site)&&is_writable($site.'/system');
}

function sps_release_folder_completed(string $site): bool {
    $manifest=$site.'/install/release.json';
    if (realpath($manifest)!==$manifest||!is_file($manifest)) return false;
    $dir=sps_maintenance_dir($site);
    if ($dir===null) return false;
    $job=sps_maintenance_read($dir,'folder-job');
    return ($job['phase']??null)==='done'
        &&($job['package']??null)===hash_file('sha256',$manifest)
        &&(sps_maintenance_read($dir,'update')['phase']??null)==='accepted';
}

function sps_release_download(string $site,array $offer): void {
    if (!sps_release_can_install($site)) throw new RuntimeException('up_storage');
    $private=sps_private_area('updates');
    $lock=sps_storage_lock($private.'/download.lock',true,false,true);
    $stage=$private.'/install-'.bin2hex(random_bytes(12));$archive=$stage.'.zip';
    try {
        if (file_exists($site.'/install')||is_link($site.'/install')) throw new RuntimeException('up_existing');
        if (!mkdir($stage,0755)) throw new RuntimeException('up_storage');
        sps_release_save_archive($archive,$offer);
        sps_release_unpack($site,$archive,$stage);
    } finally {
        if (is_dir($stage)) {
            foreach (array_diff(scandir($stage),['.','..']) as $n) unlink($stage.'/'.$n);
            rmdir($stage);
        }
        if (is_file($archive)) unlink($archive);
        fclose($lock);
    }
}

// On protected hosts the deployer detaches the completed package to this fixed private location.
function sps_release_cleanup_pending(string $site,bool $remove=false): bool {
    $spool=dirname($site).'/.cms-cleanup-'.basename($site);
    $dir=$spool.'/pending';
    if (!is_dir($dir)) return false;
    $receipt=$spool.'/receipt.json';
    if (realpath($dir)!==$dir||realpath($receipt)!==$receipt||fileowner($spool)!==0||fileowner($receipt)!==0
        ||(fileperms($spool)&0022)!==0||(fileperms($receipt)&0022)!==0) throw new RuntimeException('up_cleanup_failed');
    $meta=json_decode(file_get_contents($receipt),true,8,JSON_THROW_ON_ERROR);
    $stat=stat($dir);
    $allowed=['.htaccess','folder.php','index.php','release.json','release.zip','template.php','.unpack.lock'];
    $files=$meta['files']??null;
    if (($meta['identity']??null)!==[$stat['dev'],$stat['ino']]||!is_array($files)||array_diff(array_keys($files),$allowed))
        throw new RuntimeException('up_cleanup_failed');
    $lock=sps_storage_lock(sps_private_area('updates').'/cleanup.lock',true,false,true);
    try {
        $names=scandir($dir);
        if ($names===false) throw new RuntimeException('up_cleanup_failed');
        $names=array_diff($names,['.','..']);
        if (!$remove) return (bool)$names;
        foreach ($names as $n) {
            $p=$dir.'/'.$n;
            if (!isset($files[$n])||realpath($p)!==$p||!is_file($p)||!hash_equals($files[$n],(string)hash_file('sha256',$p)))
                throw new RuntimeException('up_cleanup_failed');
        }
        foreach ($names as $n) if (!unlink($dir.'/'.$n)) throw new RuntimeException('up_cleanup_failed');
        $remaining=scandir($dir);
        if ($remaining===false||array_diff($remaining,['.','..'])) throw new RuntimeException('up_cleanup_failed');
        return false;
    } finally {fclose($lock);}
}
