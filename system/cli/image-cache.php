<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/image-variants.php';
try {
    $action=$argv[1] ?? '--status';
    if (count($argv)>2 || !in_array($action,['--status','--build','--clear'],true))
        throw new InvalidArgumentException('image-cache.php [--status|--build|--clear]');
    $dir=sps_derived_cache_dir(DR,'image',$action!=='--status');
    if ($action==='--clear') {
        $lockPath=$dir.'/build.lock';
        if (is_link($lockPath) || !($lock=fopen($lockPath,'c')) || !flock($lock,LOCK_EX|LOCK_NB))
            throw new RuntimeException('Cache is busy');
        try {
            foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $entry)
                if ($entry->isFile() && !$entry->isLink() && preg_match('/^[a-f0-9]{64}-(?:thumb|card|large)\.webp$/D',$entry->getFilename()))
                    if (!unlink($entry->getPathname())) throw new RuntimeException('Could not clear variant');
        } finally {fclose($lock);}
    } elseif ($action==='--build') {
        if (!function_exists('imagewebp')) throw new RuntimeException('GD with WebP support is required to build the cache');
        $root=sps_media_root();$created=0;$states=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $entry) {
            if (!$entry->isFile() || $entry->isLink()) continue;
            $relative=substr($entry->getPathname(),strlen($root)+1);
            if (!preg_match('~\.(?:jpe?g|png|webp)$~iD',$relative)) continue;
            $result=sps_image_prepare(DR,$relative);$created+=$result['created'];
            $states[$result['state']]=($states[$result['state']] ?? 0)+1;
        }
        echo json_encode(['created'=>$created,'states'=>$states],JSON_THROW_ON_ERROR),PHP_EOL;
    }
    echo json_encode(['gd_webp'=>function_exists('imagewebp'),'cache_bytes'=>is_dir($dir)?sps_image_cache_used($dir):0,'quota_bytes'=>256*1024*1024],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $error) {fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
