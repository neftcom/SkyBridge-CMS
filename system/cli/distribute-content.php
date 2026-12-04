<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/messaging/publication.php';
if ($argc!==1) {fwrite(STDERR,"Usage: php system/cli/distribute-content.php\n");exit(2);}
if (!cms_db_exists()) {fwrite(STDERR,"Initialize the site before distribution.\n");exit(1);}
$failed=false;
foreach(['telegram','max'] as $service) {
    try {
        $n=0;
        // A processing batch, not a catalog limit. Subsequent invocations resume.
        while($n<25&&($result=cms_messaging_auto_next($service))!==null) {
            if ($result!=='sent') break;
            ++$n;
        }
        echo $service.': sent='.$n."\n";
    } catch(Throwable $e) {fwrite(STDERR,$service.": delivery not completed; inspect channel configuration and receipts.\n");$failed=true;}
}
exit($failed?1:0);
