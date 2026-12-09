<?php
// SPDX-License-Identifier: MIT
// Read-only operator inspection. No registry mutation or execution admission.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/vendor-inventory.php';
require_once dirname(__DIR__).'/core/release-identity.php';
try {
    if($argc!==4||$argv[1]!=='inspect')throw new InvalidArgumentException('vendor-browser-set.php inspect SITE REGISTERED_SET');
    [$site,$id]=array_slice($argv,2);
    if(realpath($site)!==$site||!is_dir($site))throw new InvalidArgumentException('Canonical site required.');
    $set=cms_vendor_browser_set($id);$build=(string)cms_release_identity($site)['build'];
    $path=$site.'/'.$set['directory'];
    $result=null;
    if(file_exists($path)||is_link($path)) {
        $r=cms_vendor_browser_report($site,$id,$build);
        if(!in_array($r['status'],['ready','receipt-build-mismatch'],true))
            throw new DomainException('Browser set cannot be adopted: '.$r['status']);
        $result=['id'=>$id,'kind'=>'browser-set','build'=>$r['build'],'versions'=>$r['versions'],'status'=>$r['status']];
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
