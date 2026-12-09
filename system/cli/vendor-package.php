<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/vendor-deployed.php';
require_once dirname(__DIR__).'/core/vendor-preparation.php';
try {
    if($argc===3&&$argv[1]==='review') {
        $path=realpath($argv[2]);
        if($path===false||!is_file($path))throw new InvalidArgumentException('Vendor archive unavailable.');
        $result=cms_vendor_zip_review($path);
    } elseif($argc===6&&$argv[1]==='stage') {
        $result=cms_vendor_stage_archive(...array_slice($argv,2));
    } elseif($argc===4&&$argv[1]==='check-installed') {
        [$site,$id]=array_slice($argv,2);
        if(realpath($site)!==$site)throw new InvalidArgumentException('Canonical site required.');
        $result=cms_vendor_switch_previous($site,$id);
    } elseif($argc===5&&$argv[1]==='check-tree') {
        [$stage,$site,$id]=array_slice($argv,2);
        if(realpath($stage)!==$stage||realpath($site)!==$site)throw new InvalidArgumentException('Canonical sites required.');
        $result=cms_vendor_switch_compatible($stage,$site,$id);
    } else throw new InvalidArgumentException('vendor-package.php review ZIP | stage ZIP SHA256 EMPTY_STAGE SITE | check-tree STAGE SITE ID | check-installed SITE ID');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
