<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/pdf-search.php';
require DR.'/system/storage/media-access.php';
try {
    $action=$argv[1] ?? '--status';
    if (count($argv)>2 || !in_array($action,['--status','--build','--clear'],true))
        throw new InvalidArgumentException('search-pdf.php [--status|--build|--clear]');
    $dir=sps_derived_cache_dir(DR,'pdf',$action!=='--status');
    $counts=[];
    if ($action!=='--status') {
        $lockPath=$dir.'/write.lock';
        if (is_link($lockPath) || !($lock=fopen($lockPath,'c')) || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Кеш занят.');
        try {
            if ($action==='--clear') {
                foreach(glob($dir.'/*.txt') ?: [] as $file)
                    if (!is_link($file) && preg_match('/^[a-f0-9]{64}\.txt$/D',basename($file)) && !unlink($file))
                        throw new RuntimeException('Не удалось очистить кеш.');
            } else {
                $binary=sps_pdf_search_binary();
                if (!$binary || !function_exists('proc_open')) throw new RuntimeException('Установите pdftotext (poppler-utils) и разрешите CLI proc_open.');
                $root=sps_media_root();$paths=[];
                foreach(cms_file_disk_walk($root,false,static fn(string $name)=>cms_file_name_valid($name,'media-public')) as $entry) {
                    if ($entry['kind']!=='file'||strtolower(pathinfo($entry['name'],PATHINFO_EXTENSION))!=='pdf') continue;
                    $paths[]=cms_media_relative_path($entry['node_id'],DR);
                }
                // One current authorization pass. Search checks visibility again
                // before reading the private cache, including after a later edit.
                $access=sps_media_access_many(DR,$paths);
                foreach ($paths as $relative) {
                    if (!$access[$relative]['allowed']) {$counts['hidden']=($counts['hidden'] ?? 0)+1;continue;}
                    $state=sps_pdf_search_prepare(DR,$relative,$binary);$counts[$state]=($counts[$state] ?? 0)+1;
                }
            }
        } finally {fclose($lock);}
    }
    $files=glob($dir.'/*.txt') ?: [];
    echo json_encode(['pdftotext'=>sps_pdf_search_binary()!==null,'cached'=>count($files),'states'=>$counts],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $error) {fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
