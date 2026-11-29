<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/core/diagnostics/monitor.php';
try {
    if (count($argv)!==1) throw new InvalidArgumentException('Usage: php system/cli/diagnostics.php');
    sps_storage_assert_layout();
    $r=cms_diag_run();
    echo $r===null?"Not due or disabled.\n":"Diagnostic snapshot recorded.\n";
} catch(Throwable $e) {
    fwrite(STDERR,"Diagnostic check failed.\n");exit(1);
}
