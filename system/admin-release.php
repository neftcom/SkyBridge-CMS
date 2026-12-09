<?php
// The owner selects a release from the project's published channel. No migration code lives here.
require_once __DIR__.'/install-cleanup.php';
require_once __DIR__.'/core/release-identity.php';
require_once __DIR__.'/runtime-check.php';
require_once __DIR__.'/network/transport.php';
const SPS_RELEASE_SOURCE='https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/refs/heads/main/downloads/';
function sps_release_source_url(string $name): string {
    // Core filenames and independent catalogues share a fixed HTTPS origin.
    $parts=explode('/',$name);
    if (count($parts)===1) {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D',$name)) throw new InvalidArgumentException('Invalid release filename.');
    } elseif (count($parts)!==2||!in_array($parts[0],['blocks','modules','templates','vendor'],true)||
        !preg_match('/^(?:manifest\.json|[a-z][A-Za-z0-9._-]*\.zip)$/D',$parts[1])) {
        throw new InvalidArgumentException('Invalid package source.');
    }
    return SPS_RELEASE_SOURCE.implode('/',array_map('rawurlencode',$parts));
}
function sps_release_fetch(string $name,int $limit,callable $write): void {
    $url=sps_release_source_url($name);
    sps_runtime_require_feature('transport');
    $r=cms_net_attempt($url,'GET',['Accept-Encoding: identity'],null,
        ['connect_ms'=>8000,'timeout_ms'=>45000,'limit'=>$limit,'response'=>'sink','agent'=>'SkyBridge-CMS'],$write);
    if (!$r['ok']||$r['http']!==200) throw new RuntimeException('up_offline');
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
    cms_build_key($r['build']);
    if (array_key_exists('transition',$r)) {
        $t=$r['transition'];
        if (!is_array($t)||!is_int($t['schema']??null)||$t['schema']<1||$t['schema']>2147483647)
            throw new RuntimeException('up_offline');
        if (($t['kind']??null)==='database-update') {
            if (count($t)!==3||!is_int($t['base_schema']??null)||$t['base_schema']<1||$t['base_schema']>$t['schema'])
                throw new RuntimeException('up_offline');
        } elseif (($t['kind']??null)==='file-patch') {
            if (count($t)!==4||!is_int($t['base_build']??null)||!is_string($t['base_sha256']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$t['base_sha256'])||cms_build_compare($t['base_build'],$r['build'])>=0)
                throw new RuntimeException('up_offline');
        } else throw new RuntimeException('up_offline');
    }
    return $r;
}
// Only the enrolled agent can establish the exact trusted baseline digest.
function sps_release_transition_compatible(array $offer,int|string $build,int $schema): bool {
    $t=$offer['transition']??null;
    return match($t['kind']??null) {
        'file-patch'=>((string)$t['base_build']===(string)$build&&$t['schema']===$schema),
        'database-update'=>$t['base_schema']<=$schema&&$schema<=$t['schema'],
        default=>true
    };
}
function sps_release_unpack(string $site,string $archive,string $stage,?callable $inspect=null): void {
    sps_runtime_require_feature('archives');
    $zip=new ZipArchive();
    if ($zip->open($archive,ZipArchive::RDONLY)!==true) throw new RuntimeException('up_offline');
    try {
        $names=['.htaccess','folder.php','index.php','release.json','release.zip','template.php'];
        if ($zip->numFiles!==count($names)) throw new RuntimeException('up_offline');
        $seen=[];
        for($i=0;$i<$zip->numFiles;++$i) {
            $stat=$zip->statIndex($i);$name=$stat['name']??null;
            if(!is_string($name)||!in_array($name,$names,true)||isset($seen[$name])||
                ($stat['encryption_method']??0)!==0||!$zip->getExternalAttributesIndex($i,$os,$attrs)||
                ($os===ZipArchive::OPSYS_UNIX&&!in_array(($attrs>>16)&0170000,[0,0100000],true))) throw new RuntimeException('up_offline');
            $limit=$name==='release.zip'?268435456:4194304;
            if(!is_int($stat['size']??null)||$stat['size']<1||$stat['size']>$limit) throw new RuntimeException('up_offline');
            $seen[$name]=true;
        }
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
    if($inspect!==null) $inspect($stage);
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
    return !file_exists($dir.'/update-request.json')&&($job['phase']??null)==='done'
        &&($job['package']??null)===hash_file('sha256',$manifest)
        &&(sps_maintenance_read($dir,'update')['phase']??null)==='accepted';
}

function sps_release_download(string $site,array $offer): void {
    if (array_key_exists('transition',$offer)) throw new RuntimeException('up_agent_rejected');
    sps_runtime_require_feature('transport');
    sps_release_stage_folder($site,static fn($archive)=>sps_release_save_archive($archive,$offer));
}
function sps_release_stage_folder(string $site,callable $receive,?callable $inspect=null): void {
    sps_runtime_require_feature('archives');
    if (!sps_release_can_install($site)) throw new RuntimeException('up_storage');
    $private=sps_private_area('updates');
    $lock=sps_storage_lock($private.'/download.lock',true,false,true);
    $stage=$private.'/install-'.bin2hex(random_bytes(12));$archive=$stage.'.zip';
    try {
        if (file_exists($site.'/install')||is_link($site.'/install')) throw new RuntimeException('up_existing');
        if (!mkdir($stage,0755)) throw new RuntimeException('up_storage');
        $receive($archive);
        sps_release_unpack($site,$archive,$stage,$inspect);
    } finally {
        if (is_dir($stage)) {
            foreach (array_diff(scandir($stage),['.','..']) as $n) unlink($stage.'/'.$n);
            rmdir($stage);
        }
        if (is_file($archive)) unlink($archive);
        fclose($lock);
    }
}
