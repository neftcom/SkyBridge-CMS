<?php
// SPDX-License-Identifier: MIT
// Read-only verification of registered deployment resources. A local
// receipt describes installed bytes, not a production qualification.
require_once __DIR__.'/vendor-registry.php';

function cms_vendor_inventory_members(string $base,array $expected): bool {
    if(!is_dir($base)||realpath($base)!==$base)return false;
    $seen=[];
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $file) {
        $path=$file->getPathname();
        if($file->isLink()||realpath($path)!==$path)return false;
        if($file->isDir())continue;
        $name=substr($path,strlen($base)+1);
        if(!$file->isFile()||!isset($expected[$name])||isset($seen[$name]))return false;
        $seen[$name]=true;
    }
    return count($seen)===count($expected);
}
// Same deployment guard for the stager, runtime and inventory.
function cms_vendor_browser_access_policy(): string {
    return "Options -Indexes -ExecCGI -MultiViews\nRequire all denied\n<FilesMatch \"\\.(?:js|css|json|wasm|png|jpg|gif|svg)$\">\n    Require all granted\n</FilesMatch>\n<Files \"receipt.json\">\n    Require all denied\n</Files>\n";
}
function cms_vendor_browser_report(string $site,string $id,string $build): array {
    $set=cms_vendor_browser_set($id);$vendors=$set['vendors'];$base=$site.'/'.$set['directory'];
    $present=[];
    foreach($vendors as $vendor=>$_) {
        $path=$base.'/'.$vendor;$present[$vendor]=file_exists($path)||is_link($path);
    }
    $result=['status'=>'receipt-missing','build'=>'','versions'=>[],'present'=>$present,'admitted'=>false];
    if(realpath($base)!==$base||!is_dir($base))return $result;
    try {
        $r=cms_vendor_read_json($base.'/receipt.json',262144);
        if(count($r)!==4||($r['format']??null)!==1||!is_array($r['files']??null)||!array_is_list($r['files'])||
            count($r['files'])>4096||!is_string($r['build']??null)||!preg_match('/^[0-9]{11}$/D',$r['build'])) {
            $result['status']='receipt-invalid';return $result;
        }
        $result['build']=$r['build'];
        if(($r['pins']??null)!==cms_vendor_browser_pins($id)) {
            $result['status']='receipt-pins-mismatch';return $result;
        }
        $seen=[];$caseNames=[];$total=0;
        foreach($r['files'] as $entry) {
            if(!is_array($entry)||count($entry)!==3) {
                $result['status']='receipt-invalid';return $result;
            }
            $name=$entry['path']??null;$hash=$entry['sha256']??null;$bytes=$entry['bytes']??null;
            if(!cms_vendor_registry_path($name)||!str_contains($name,'/')||
                !isset($vendors[explode('/',$name,2)[0]])||isset($caseNames[strtolower($name)])||
                !cms_package_digest($hash)||!is_int($bytes)||$bytes<0||$bytes>8388608||
                ($total+=$bytes)>134217728) {
                $result['status']='receipt-invalid';return $result;
            }
            $path=$base.'/'.$name;clearstatcache(true,$path);
            if(realpath($path)!==$path||!is_file($path)||!is_readable($path)||filesize($path)!==$bytes) {
                $result['status']='asset-integrity';return $result;
            }
            $actual=hash_file('sha256',$path);
            if(!is_string($actual)||!hash_equals($hash,$actual)) {
                $result['status']='asset-integrity';return $result;
            }
            $seen[$name]=true;$caseNames[strtolower($name)]=true;
        }
        foreach($vendors as $vendor=>$spec)foreach($spec['required'] as $member)
            if(!isset($seen[$vendor.'/'.$member])) {
                $result['status']='asset-incomplete';return $result;
            }
        $guard=$base.'/.htaccess';clearstatcache(true,$guard);
        $policy=cms_vendor_browser_access_policy();
        if(realpath($guard)!==$guard||!is_file($guard)||filesize($guard)!==strlen($policy)||
            file_get_contents($guard)!==$policy||!cms_vendor_inventory_members($base,$seen+['receipt.json'=>true,'.htaccess'=>true])) {
            $result['status']='asset-integrity';return $result;
        }
        $result['versions']=array_map(static fn($pin)=>$pin['version'],$r['pins']);
        $result['status']=$r['build']===$build?'ready':'receipt-build-mismatch';
        $result['admitted']=$result['status']==='ready'&&
            cms_vendor_build_admitted($build,getenv($set['admission_env']));
    } catch(Throwable $e) {
        $result['status']=$e->getMessage()==='receipt-missing'?'receipt-missing':'receipt-invalid';
    }
    return $result;
}
// Verify a pinned PHP/data tree without including or autoloading any library.
// The existing provider pin remains the source of the expected upstream bytes.
function cms_vendor_php_tree_report(string $site,array $spec,?string $pinSite=null): array {
    $base=$site.'/'.$spec['directory'];$present=file_exists($base)||is_link($base);
    $out=['present'=>$present,'version'=>'','expected_version'=>'','status'=>'receipt-missing'];
    try {
        $pin=cms_vendor_read_json(($pinSite??$site).'/'.$spec['pin'],262144);
        if(($pin['format']??null)!==1||!cms_package_version($pin['version']??null)||
            !is_array($pin['files']??null)||!array_is_list($pin['files'])||!$pin['files']||count($pin['files'])>4096)
            throw new InvalidArgumentException('receipt-invalid');
        $out['expected_version']=$pin['version'];
        if(!$present){$out['status']='library-missing';return $out;}
        if(!is_dir($base)||realpath($base)!==$base)throw new RuntimeException('asset-integrity');
        $seen=[];$names=[];$total=0;
        foreach($pin['files'] as $row) {
            if(!is_array($row)||count($row)!==3)throw new InvalidArgumentException('receipt-invalid');
            $name=$row['path']??null;$size=$row['bytes']??null;$sha=$row['git_blob_sha1']??null;
            if(!cms_vendor_registry_path($name)||isset($names[strtolower($name)])||
                !is_int($size)||$size<0||$size>8388608||($total+=$size)>134217728||
                !is_string($sha)||!preg_match('/^[a-f0-9]{40}$/D',$sha))
                throw new InvalidArgumentException('receipt-invalid');
            $path=$base.'/'.$name;clearstatcache(true,$path);
            if(realpath($path)!==$path||!is_file($path)||!is_readable($path)||filesize($path)!==$size)
                throw new RuntimeException('asset-integrity');
            $stream=fopen($path,'rb');if($stream===false)throw new RuntimeException('asset-integrity');
            try {
                $hash=hash_init('sha1');hash_update($hash,'blob '.$size."\0");
                $read=hash_update_stream($hash,$stream,$size+1);
                if($read!==$size||!hash_equals($sha,hash_final($hash)))throw new RuntimeException('asset-integrity');
            } finally {fclose($stream);}
            $seen[$name]=true;$names[strtolower($name)]=true;
        }
        if(!cms_vendor_inventory_members($base,$seen))throw new RuntimeException('asset-integrity');
        $out['version']=$pin['version'];$out['status']='ready';
    } catch(Throwable $e) {
        $out['status']=in_array($e->getMessage(),['receipt-missing','asset-integrity'],true)?$e->getMessage():'receipt-invalid';
    }
    return $out;
}
