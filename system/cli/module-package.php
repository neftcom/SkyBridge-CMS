<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/module-attach.php';
require_once DR.'/system/classes/Module.dat';
try {
    sps_storage_assert_layout();
    if (!cms_db_exists()) throw new RuntimeException('Initialize the site before managing modules.');
    $db=cms_db();$cmd=$argv[1]??'';
    if ($cmd==='pending'&&$argc===2) $result=['pending'=>cms_module_zip_pending_ids()];
    elseif ($cmd==='recover'&&$argc===3) {
        $id=$argv[2];if (!in_array($id,cms_module_zip_pending_ids(),true)) throw new DomainException('No pending package.');
        $receipt=cms_module_zip_recover_locked($db,$id);
        $result=['status'=>$receipt===null?'ROLLED_BACK':'COMMITTED','receipt'=>$receipt];
    } elseif (($cmd==='review'&&$argc===3)||($cmd==='apply'&&($argc===4||($argc===5&&$argv[4]==='--offline')))) {
        $path=realpath($argv[2]);if ($path===false||!is_file($path)) throw new InvalidArgumentException('Module archive unavailable.');
        $review=cms_module_zip_review($db,$path,Module::registry());$offer=cms_module_zip_offer($review);
        if ($cmd==='review') $result=['review'=>$review,'trusted'=>cms_module_zip_trusted($review),'offer'=>$offer];
        else {
            if (!hash_equals($review['sha256'],$argv[3])) throw new DomainException('Reviewed package digest changed.');
            $result=cms_module_zip_attach($db,$path,$offer,$argc===5);
        }
    } else throw new InvalidArgumentException('module-package.php review ZIP | apply ZIP SHA256 [--offline] | pending | recover ID');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
