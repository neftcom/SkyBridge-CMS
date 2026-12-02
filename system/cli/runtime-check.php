<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/runtime-check.php';
if (count($argv)>2 || (isset($argv[1]) && !in_array($argv[1],['--full','--release'],true))) {
    fwrite(STDERR,"Usage: php system/cli/runtime-check.php [--full|--release]\n");exit(64);
}
$report=sps_runtime_report(null,($argv[1]??null)==='--release',($argv[1]??null)==='--full');
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
exit($report['ready']?0:2);
