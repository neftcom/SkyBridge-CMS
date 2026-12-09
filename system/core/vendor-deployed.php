<?php
// SPDX-License-Identifier: MIT
// Shared read-only verification of the generic independent package format.
// Self-consistent files are inventory evidence, not execution admission.
require_once __DIR__.'/vendor-package.php';
require_once __DIR__.'/vendor-inventory.php';

function cms_vendor_deployed_json(string $path): array {
    $value=cms_vendor_read_json($path,1048576);
    if(array_is_list($value))throw new InvalidArgumentException('Invalid vendor metadata object.');
    return $value;
}
function cms_vendor_deployed_package(string $root,string $id): array {
    if(!cms_package_id($id)||realpath($root)!==$root||!is_dir($root))
        throw new InvalidArgumentException('Invalid deployed vendor root.');
    $path=$root.'/vendor.json';
    $raw=cms_vendor_deployed_json($path);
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
            cms_vendor_package_dependencies(basename($name),cms_vendor_deployed_json($file),$m['php_extensions']);
        $expected[$name]=true;
    }
    cms_vendor_deployed_json($root.'/'.$m['sbom']);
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
    // The current public vendor exception is reserved for the two
    // existing WYSIWYG adapters, not for generic packages.
    foreach(array_keys($m['inventory']) as $member)
        if(preg_match('/^(?:jodit|suneditor)\.min\.(?:js|css)$/iD',basename($member)))
            throw new DomainException('Reserved public editor asset.');
    if($spec['kind']==='candidate'&&$spec['consumers']===[]) {
        // No consumer can execute the generic adapter.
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

function cms_vendor_switch_previous(string $site,string $id): ?array {
    $spec=cms_vendor_registry()['vendors'][$id]??throw new InvalidArgumentException('Unregistered vendor.');
    $root=$site.'/vendor/'.$id;
    if(!file_exists($root)&&!is_link($root))return null;
    if(realpath($root)!==$root||!is_dir($root))throw new DomainException('Invalid existing vendor root.');
    if(file_exists($root.'/vendor.json')||is_link($root.'/vendor.json'))
        return cms_vendor_switch_compatible($site,$site,$id);
    // The exact pinned legacy PHP library can be adopted without treating
    // an arbitrary existing directory as a managed package.
    if($spec['kind']==='php-tree'&&scandir($root)===['.','..','library']) {
        $report=cms_vendor_php_tree_report($site,$spec['tree']);
        if($report['status']==='ready')
            return ['id'=>$id,'version'=>null,'upstream_version'=>$report['version'],'kind'=>'php-tree','status'=>'PINNED_LEGACY'];
    }
    throw new DomainException('Existing vendor is not a verified managed package.');
}

function cms_vendor_stage_archive(string $path,string $sha,string $stage,string $site): array {
    // CLI-only: the operator owns an isolated, empty stage. This is not a
    // web install handler and never writes to the live site.
    if(PHP_SAPI!=='cli')throw new DomainException('Offline operator staging required.');
    require_once __DIR__.'/vendor-preparation.php';
    if(!cms_package_digest($sha)||realpath($path)!==$path||!is_file($path)||
        !hash_equals($sha,hash_file('sha256',$path))||realpath($stage)!==$stage||
        !is_dir($stage)||scandir($stage)!==['.','..']||realpath($site)!==$site||
        $stage===$site||str_starts_with($stage,$site.'/'))
        throw new InvalidArgumentException('Canonical archive, digest and empty external stage required.');
    $review=cms_vendor_zip_review($path);
    if(!isset(cms_vendor_registry()['vendors'][$review['id']]))
        throw new DomainException('Unregistered vendor.');
    cms_package_zip_unpack($path,$review['files'],$stage);
    if(!hash_equals($sha,hash_file('sha256',$path)))throw new RuntimeException('Archive changed during staging.');
    $result=cms_vendor_switch_compatible($stage,$site,$review['id']);
    $previous=cms_vendor_switch_previous($site,$review['id']);
    if(($previous['version']??null)!==null&&version_compare($result['version'],$previous['version'],'<='))
        throw new DomainException('Managed package version must increase; use rollback for an earlier version.');
    $offer=cms_vendor_preparation_offer($review);
    if($offer===null)throw new DomainException('Invalid registered package.');
    $result['sha256']=$sha;$result['previous']=$previous;
    $result['prepared']=$offer+['status'=>'PREPARED_NOT_INSTALLED'];
    return $result;
}
