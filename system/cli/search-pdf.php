<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/pdf-document.php';
require DR.'/system/storage/media-access.php';
try {
    $action=$argv[1] ?? '--status';
    if ($action==='--document') {
        if (count($argv)!==3||cms_media_record_id_from_address($argv[2])===null||!str_ends_with($argv[2],'.pdf'))
            throw new InvalidArgumentException('search-pdf.php --document <media-id.pdf>');
        // Explicit local operator selection; no public visibility requirement.
        $state=cms_pdf_document_prepare(DR,$argv[2]);
        echo json_encode(['state'=>$state],JSON_THROW_ON_ERROR),PHP_EOL;
        exit(in_array($state,['ready','created','no-text'],true)?0:1);
    }
    $documents=in_array($action,['--status-documents','--build-documents','--clear-documents','--prune-documents'],true);
    if ($documents) $action=substr($action,0,-strlen('-documents'));
    if (count($argv)>2 || !in_array($action,['--status','--build','--clear','--prune'],true))
        throw new InvalidArgumentException('search-pdf.php [--status|--build|--clear|--prune][ -documents] or --document <media-id.pdf>');
    $processor=$documents?'pdf-document':'pdf';
    $dir=sps_derived_cache_dir(DR,$processor,$action!=='--status');
    $counts=[];
    $pruned=null;
    if (in_array($action,['--clear','--prune'],true)) {
        $pruned=sps_derived_cache_clean(DR,$processor,$action==='--clear');
    } elseif ($action==='--build') {
        $binary=sps_pdf_search_binary();
        if (!$binary || !function_exists('proc_open')) throw new RuntimeException('Установите pdftotext (poppler-utils) и разрешите CLI proc_open.');
        $pruned=sps_derived_cache_clean(DR,$processor);
        $paths=array_values(array_filter(array_keys(cms_media_snapshot(DR,static fn(PDO $db)=>cms_media_record_inventory($db))??[]),static fn($r)=>strtolower(pathinfo($r,PATHINFO_EXTENSION))==='pdf'));
        // Authorization remains separate from the derivative lifecycle.
        $access=sps_media_access_many(DR,$paths);
        foreach ($paths as $relative) {
            if (!$access[$relative]['allowed']) {$counts['hidden']=($counts['hidden'] ?? 0)+1;continue;}
            $state=$documents?cms_pdf_document_prepare(DR,$relative):sps_pdf_search_prepare(DR,$relative,$binary);$counts[$state]=($counts[$state] ?? 0)+1;
        }
    }
    $cached=iterator_count(sps_derived_cache_entries($dir,$processor));
    echo json_encode(['pdftotext'=>sps_pdf_search_binary()!==null,'cached'=>$cached,'states'=>$counts,'pruned'=>$pruned],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $error) {fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
