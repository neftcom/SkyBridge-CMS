<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/core/diagnostics/monitor.php';
try {
    sps_storage_assert_layout();
    if ((count($argv)===4||count($argv)===5)&&$argv[1]==='browser-import') {
        require_once DR.'/system/core/diagnostics/browser-translation.php';
        $language=cms_diag_browser_translation_language($argv[4]??cms_diag_language());
        require_once DR.'/system/classes/Module.dat';
        if(!Module::enabled('site-diagnostics')) throw new DomainException('Site Diagnostics is disabled.');
        if(!is_file($argv[3])||is_link($argv[3])) throw new RuntimeException('Invalid browser report file.');
        $fp=fopen($argv[3],'rb');if(!$fp) throw new RuntimeException('Cannot read report.');
        try {$raw=stream_get_contents($fp,16*1024*1024+1);}finally{fclose($fp);}
        if(!is_string($raw)||strlen($raw)>16*1024*1024) throw new RuntimeException('Browser report exceeds import budget.');
        $input=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
        if(!is_array($input)) throw new InvalidArgumentException('Invalid browser report.');
        $id=cms_diag_browser_import($argv[2],$input);
        echo $id.PHP_EOL;
        // Import success remains independent of optional AI availability.
        try {$translated=cms_diag_browser_translate($language);fwrite(STDERR,'Diagnostic translation: '.$translated['state'].' ('.$language.')'.PHP_EOL);}
        catch(Throwable){fwrite(STDERR,'Diagnostic translation unavailable.'.PHP_EOL);}
        exit;
    }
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
    if (count($argv)===2&&$argv[1]==='media-audit') {
        $r=cms_diag_run(true,false,false,true);
        $fact=$r['facts']['media_audit'];
        echo json_encode($fact,JSON_THROW_ON_ERROR).PHP_EOL;
        exit(in_array($fact['status'],['ok','warning'],true)?0:1);
    }
    if (count($argv)!==1) throw new InvalidArgumentException('Usage: php system/cli/diagnostics.php [media-audit | source-checks | source-baseline TRUSTED_MANIFEST | browser-import CRAWL_SNAPSHOT TRUSTED_JSON [LANG]]');
    $r=cms_diag_run();
    echo $r===null?"Not due or disabled.\n":"Diagnostic snapshot recorded.\n";
} catch(Throwable $e) {
    fwrite(STDERR,"Diagnostic check failed.\n");exit(1);
}
