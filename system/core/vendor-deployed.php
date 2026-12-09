<?php
// SPDX-License-Identifier: MIT
// Shared read-only verification of the generic independent package format.
// Self-consistent files are inventory evidence, not execution admission.
require_once __DIR__.'/vendor-package.php';
require_once __DIR__.'/vendor-inventory.php';

function cms_vendor_deployed_package(string $root,string $id): array {
    if(!cms_package_id($id)||realpath($root)!==$root||!is_dir($root))
        throw new InvalidArgumentException('Invalid deployed vendor root.');
    $path=$root.'/vendor.json';
    $raw=cms_vendor_read_json($path,1048576);
    $m=cms_vendor_package_manifest($raw,$id);
    $expected=['vendor.json'=>true];
    foreach($m['inventory'] as $name=>$row) {
        $file=$root.'/'.$name;clearstatcache(true,$file);
        if(realpath($file)!==$file||!is_file($file)||!is_readable($file)||filesize($file)!==$row['bytes'])
            throw new RuntimeException('Vendor file missing or changed.');
        $hash=hash_file('sha256',$file);
        if(!is_string($hash)||!hash_equals($row['sha256'],$hash))
            throw new RuntimeException('Vendor file missing or changed.');
        if(str_starts_with($name,'library/')&&in_array(basename($name),['package.json','composer.json'],true))
            cms_vendor_package_dependencies(basename($name),cms_vendor_read_json($file,1048576),$m['php_extensions']);
        $expected[$name]=true;
    }
    cms_vendor_read_json($root.'/'.$m['sbom'],1048576);
    if(!cms_vendor_inventory_members($root,$expected))
        throw new RuntimeException('Vendor files differ from package manifest.');
    return $m;
}
function cms_vendor_deployed_summary(string $root,string $id): ?array {
    if(!file_exists($root.'/vendor.json')&&!is_link($root.'/vendor.json'))return null;
    try {
        $m=cms_vendor_deployed_package($root,$id);
        return ['version'=>$m['version'],'upstream_version'=>$m['upstream_version'],'status'=>'package-files-match-manifest'];
    } catch(Throwable $e) {
        return ['version'=>'','upstream_version'=>'','status'=>'package-integrity'];
    }
}
// The generic package switch must not infer a browser/editor adapter or
// alter a consumer's independently reviewed resource contract.
function cms_vendor_switch_compatible(string $staged,string $site,string $id): array {
    $spec=cms_vendor_registry()['vendors'][$id]??throw new InvalidArgumentException('Unregistered vendor.');
    $m=cms_vendor_deployed_package($staged.'/vendor/'.$id,$id);
    foreach($m['php_extensions'] as $extension)if(!extension_loaded($extension))
        throw new DomainException('Required PHP extension missing.');
    if($spec['kind']==='candidate'&&$spec['consumers']===[]) {
        // The current public vendor exception is reserved for the two
        // existing WYSIWYG adapters. An inactive package cannot use it.
        foreach(array_keys($m['inventory']) as $member)
            if(preg_match('/^(?:jodit|suneditor)\.min\.(?:js|css)$/iD',basename($member)))
                throw new DomainException('Reserved public editor asset.');
    } elseif($spec['kind']==='php-tree') {
        $report=cms_vendor_php_tree_report($staged,$spec['tree'],$site);
        if($report['status']!=='ready'||$report['version']!==$m['upstream_version']||
            !in_array('astronomy.ephemeris',$m['capabilities'],true))
            throw new DomainException('Pinned PHP provider compatibility not established.');
        // Neither the generic adapter nor any new upstream version is
        // loaded by this action. The existing thematic provider stays fixed.
    } else throw new DomainException('Consumer-specific deployment compatibility required.');
    return ['id'=>$id,'version'=>$m['version'],'upstream_version'=>$m['upstream_version'],
        'kind'=>$spec['kind'],'status'=>'COMPATIBLE_NOT_ACTIVATED'];
}
