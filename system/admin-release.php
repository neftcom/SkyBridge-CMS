<?php
// The owner selects a release from the project's published channel. No migration code lives here.
const SPS_RELEASE_SOURCE='https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/refs/heads/main/docs/downloads/';
function sps_release_read(string $name,int $limit): string {
    $request=curl_init(SPS_RELEASE_SOURCE.rawurlencode($name));
    $bytes='';
    curl_setopt_array($request,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_USERAGENT=>'SkyBridge-CMS',
        CURLOPT_HTTPHEADER=>['Accept-Encoding: identity'],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($request,string $chunk) use (&$bytes,$limit): int {
            if (strlen($chunk)>$limit-strlen($bytes)) return 0;
            $bytes.=$chunk;return strlen($chunk);
        }]);
    if (curl_exec($request)!==true||curl_getinfo($request,CURLINFO_RESPONSE_CODE)!==200)
        throw new RuntimeException('up_offline');
    return $bytes;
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
            try {
                $count=stream_copy_to_stream($input,$out);
                if ($count===false||$count!==$zip->statName($name)['size']||!fflush($out)) throw new RuntimeException('up_storage');
            } finally {fclose($input);fclose($out);}
        }
    } finally {$zip->close();}
    if (file_exists($site.'/install')||is_link($site.'/install')) throw new RuntimeException('up_existing');
    if (!rename($stage,$site.'/install')) throw new RuntimeException('up_storage');
}
function sps_release_download(string $site,array $offer): void {
    if (!is_writable($site)) throw new RuntimeException('up_storage');
    $private=sps_private_area('updates');
    $lock=sps_storage_lock($private.'/download.lock',true,false,true);
    $stage=$private.'/install-'.bin2hex(random_bytes(12));$archive=$stage.'.zip';
    try {
        if (file_exists($site.'/install')||is_link($site.'/install')) throw new RuntimeException('up_existing');
        $bytes=sps_release_read($offer['file'],$offer['bytes']);
        if (strlen($bytes)!==$offer['bytes']||!hash_equals($offer['sha256'],hash('sha256',$bytes))) throw new RuntimeException('up_offline');
        if (!mkdir($stage,0755)||file_put_contents($archive,$bytes)!==strlen($bytes)) throw new RuntimeException('up_storage');
        unset($bytes);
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
