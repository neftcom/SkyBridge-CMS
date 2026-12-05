<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/core/diagnostics/monitor.php';
try {
    sps_storage_assert_layout();
    if (count($argv)===3&&$argv[1]==='source-baseline') {
        if (!is_file($argv[2])||is_link($argv[2])||filesize($argv[2])>4*1024*1024) throw new RuntimeException('Invalid source inventory file.');
        $manifest=json_decode(file_get_contents($argv[2]),true,64,JSON_THROW_ON_ERROR);
        cms_diag_source_import($manifest);echo "Source baseline verified and saved.\n";exit;
    }
    if (count($argv)===2&&$argv[1]==='source-checks') {
        $r=cms_diag_run(true,false,true);
        echo "Source checks recorded.\n";
        $bad=false;foreach(['php_syntax','js_syntax'] as $key) if (($r['facts'][$key]['status']??null)!=='ok') $bad=true;
        exit($bad?1:0);
    }
    if (count($argv)!==1) throw new InvalidArgumentException('Usage: php system/cli/diagnostics.php [source-checks | source-baseline TRUSTED_MANIFEST]');
    $r=cms_diag_run();
    echo $r===null?"Not due or disabled.\n":"Diagnostic snapshot recorded.\n";
} catch(Throwable $e) {
    fwrite(STDERR,"Diagnostic check failed.\n");exit(1);
}
