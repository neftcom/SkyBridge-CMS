<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/pdf-search.php';
require DR.'/system/storage/media-access.php';
try {
    $action=$argv[1] ?? '--status';
    if (count($argv)>2 || !in_array($action,['--status','--build','--clear','--prune'],true))
        throw new InvalidArgumentException('search-pdf.php [--status|--build|--clear|--prune]');
    $dir=sps_derived_cache_dir(DR,'pdf',$action!=='--status');
    $counts=[];
    $pruned=null;
    if (in_array($action,['--clear','--prune'],true)) {
        $pruned=sps_derived_cache_clean(DR,'pdf',$action==='--clear');
    } elseif ($action==='--build') {
        $binary=sps_pdf_search_binary();
        if (!$binary || !function_exists('proc_open')) throw new RuntimeException('Установите pdftotext (poppler-utils) и разрешите CLI proc_open.');
        $pruned=sps_derived_cache_clean(DR,'pdf');
        $paths=array_values(array_filter(array_keys(cms_media_snapshot(DR,static fn(PDO $db)=>cms_media_record_inventory($db))??[]),static fn($r)=>strtolower(pathinfo($r,PATHINFO_EXTENSION))==='pdf'));
        // Authorization remains separate from the derivative lifecycle.
        $access=sps_media_access_many(DR,$paths);
        foreach ($paths as $relative) {
            if (!$access[$relative]['allowed']) {$counts['hidden']=($counts['hidden'] ?? 0)+1;continue;}
            $state=sps_pdf_search_prepare(DR,$relative,$binary);$counts[$state]=($counts[$state] ?? 0)+1;
        }
    }
    $cached=iterator_count(sps_derived_cache_entries($dir,'pdf'));
    echo json_encode(['pdftotext'=>sps_pdf_search_binary()!==null,'cached'=>$cached,'states'=>$counts,'pruned'=>$pruned],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $error) {fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
