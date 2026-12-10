<?php
// SPDX-License-Identifier: MIT
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/pdf-raster.php';
try {
    $action=$argv[1]??'--status';$processor='pdf-raster';
    if ($action==='--page'&&count($argv)===4&&cms_media_record_id_from_address($argv[2])!==null&&str_ends_with($argv[2],'.pdf')) {
        $state=cms_pdf_raster_prepare(DR,$argv[2],cms_pdf_raster_page($argv[3]));
        echo json_encode(['state'=>$state],JSON_THROW_ON_ERROR),PHP_EOL;
        exit(in_array($state,['created','ready'],true)?0:1);
    }
    if (count($argv)>2||!in_array($action,['--status','--prune','--clear'],true)) throw new InvalidArgumentException('document-raster.php --page <media-id.pdf> <page> | --status | --prune | --clear');
    $report=$action==='--status'?null:sps_derived_cache_clean(DR,$processor,$action==='--clear');
    echo json_encode(['pdftoppm'=>cms_pdf_raster_binary()!==null,'cached'=>iterator_count(sps_derived_cache_entries(sps_derived_cache_dir(DR,$processor),$processor)),'cleanup'=>$report],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
