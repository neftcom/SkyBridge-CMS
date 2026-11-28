<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/modules/telegram/client.php';
require_once DR.'/modules/max/client.php';
if ($argc!==1) {fwrite(STDERR,"Usage: php system/cli/distribute-content.php\n");exit(2);}
if (!cms_db_exists()) {fwrite(STDERR,"Initialize the site before distribution.\n");exit(1);}
$failed=false;
foreach(['telegram'=>'sps_tg_api','max'=>'sps_max_content_send'] as $service=>$api) {
    try {
        $n=0;
        // A processing batch, not a catalog limit. Subsequent invocations resume.
        while($n<25&&($result=sps_tg_auto_next($service,$api))!==null) {
            if ($result!=='sent') break;
            ++$n;
        }
        echo $service.': sent='.$n."\n";
    } catch(Throwable $e) {fwrite(STDERR,$service.": delivery not completed; inspect channel configuration and receipts.\n");$failed=true;}
}
exit($failed?1:0);
