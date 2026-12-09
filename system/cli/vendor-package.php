<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/vendor-deployed.php';
try {
    if($argc===3&&$argv[1]==='review') {
        $path=realpath($argv[2]);
        if($path===false||!is_file($path))throw new InvalidArgumentException('Vendor archive unavailable.');
        $result=cms_vendor_zip_review($path);
    } elseif($argc===6&&$argv[1]==='stage') {
        // The operator owns the isolated stage and independently pins the
        // copied archive. No destination is derived from request values.
        [$path,$sha,$stage,$site]=array_slice($argv,2);
        if(!cms_package_digest($sha)||realpath($path)!==$path||!is_file($path)||
            !hash_equals($sha,hash_file('sha256',$path))||realpath($stage)!==$stage||
            !is_dir($stage)||scandir($stage)!==['.','..']||realpath($site)!==$site)
            throw new InvalidArgumentException('Canonical archive, digest and empty stage required.');
        $review=cms_vendor_zip_review($path);
        if(!isset(cms_vendor_registry()['vendors'][$review['id']]))
            throw new DomainException('Unregistered vendor.');
        cms_package_zip_unpack($path,$review['files'],$stage);
        if(!hash_equals($sha,hash_file('sha256',$path)))throw new RuntimeException('Archive changed during staging.');
        $result=cms_vendor_switch_compatible($stage,$site,$review['id']);
        $result['sha256']=$sha;
    } elseif($argc===5&&$argv[1]==='check-tree') {
        [$stage,$site,$id]=array_slice($argv,2);
        if(realpath($stage)!==$stage||realpath($site)!==$site)throw new InvalidArgumentException('Canonical sites required.');
        $result=cms_vendor_switch_compatible($stage,$site,$id);
    } else throw new InvalidArgumentException('vendor-package.php review ZIP | stage ZIP SHA256 EMPTY_STAGE SITE | check-tree STAGE SITE ID');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
