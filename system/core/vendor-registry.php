<?php
// SPDX-License-Identifier: MIT
// The single deployment-owned CMS vendor registry. Consumers do not register
// executable paths or grant themselves access. This reader executes no vendor.
require_once __DIR__.'/package-values.php';

function cms_vendor_registry_path($value): bool {
    return is_string($value)&&strlen($value)<=240&&
        preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*$~D',$value)===1;
}
function cms_vendor_read_json(string $path,int $limit): array {
    if(realpath($path)!==$path||!is_file($path)||!is_readable($path)||filesize($path)>$limit)
        throw new RuntimeException('receipt-missing');
    $raw=file_get_contents($path,false,null,0,$limit+1);
    if(!is_string($raw)||strlen($raw)>$limit)throw new RuntimeException('receipt-invalid');
    $doc=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($doc))throw new RuntimeException('receipt-invalid');
    return $doc;
}
function cms_vendor_registry_parse(array $doc): array {
    $vendors=$doc['vendors']??null;$sets=$doc['browser_sets']??null;
    if(count($doc)!==3||($doc['format']??null)!==1||!is_array($vendors)||!$vendors||count($vendors)>256||
        !is_array($sets)||count($sets)>64)throw new InvalidArgumentException('Invalid CMS vendor registry.');
    $common=['name','category','kind','target','consumers'];
    foreach($vendors as $id=>$row) {
        if(!cms_package_id($id)||!is_array($row)||!cms_package_text($row['name']??null)||
            strlen($row['name'])>128||!is_string($row['category']??null)||!preg_match('/^[a-z][a-z0-9_]*$/D',$row['category'])||
            !is_string($row['target']??null)||strlen($row['target'])>128||
            !is_array($row['consumers']??null)||!array_is_list($row['consumers'])||count($row['consumers'])>64)
            throw new InvalidArgumentException('Invalid vendor registration.');
        $seen=[];
        foreach($row['consumers'] as $consumer) {
            if(!is_string($consumer)||!preg_match('/^(core|block|module):[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$consumer)||isset($seen[$consumer]))
                throw new InvalidArgumentException('Invalid vendor consumer.');
            $seen[$consumer]=true;
        }
        $extra=match($row['kind']??null) {
            'candidate'=>null,'editor'=>'editor','browser'=>'browser','php-tree'=>'tree',
            default=>throw new InvalidArgumentException('Unknown vendor registration kind.')
        };
        $keys=$extra===null?$common:[...$common,$extra];
        if(count($row)!==count($keys)||array_diff(array_keys($row),$keys))
            throw new InvalidArgumentException('Invalid vendor fields.');
        if($extra==='editor') {
            $s=$row['editor'];
            if(!is_array($s)||count($s)!==3||!is_int($s['major']??null)||$s['major']<1||
                !cms_vendor_registry_path($s['js']??null)||!str_ends_with($s['js'],'.js')||
                !cms_vendor_registry_path($s['css']??null)||!str_ends_with($s['css'],'.css'))
                throw new InvalidArgumentException('Invalid editor adapter.');
        } elseif($extra==='browser') {
            $s=$row['browser'];
            if(!is_array($s)||count($s)!==3||!cms_package_version($s['version']??null)||
                !cms_package_digest($s['receipt']??null)||!is_array($s['required']??null)||
                !array_is_list($s['required'])||!$s['required']||count($s['required'])>128)
                throw new InvalidArgumentException('Invalid browser vendor.');
            $seen=[];
            foreach($s['required'] as $member) {
                if(!cms_vendor_registry_path($member)||isset($seen[strtolower($member)]))
                    throw new InvalidArgumentException('Invalid browser member.');
                $seen[strtolower($member)]=true;
            }
        } elseif($extra==='tree') {
            $s=$row['tree'];
            if(!is_array($s)||count($s)!==2||!cms_vendor_registry_path($s['directory']??null)||
                $s['directory']!=='vendor/'.$id.'/library'||!cms_vendor_registry_path($s['pin']??null)||
                !str_starts_with($s['pin'],'system/core/')||!str_ends_with($s['pin'],'.json'))
                throw new InvalidArgumentException('Invalid pinned vendor tree.');
        }
    }
    $members=[];
    foreach($sets as $id=>$set) {
        if(!cms_package_id($id)||!is_array($set)||count($set)!==3||
            !cms_vendor_registry_path($set['directory']??null)||
            $set['directory']!=='vendor/'.$id.'/assets'||isset($vendors[$id])||
            !is_string($set['admission_env']??null)||!preg_match('/^CMS_[A-Z0-9_]{1,48}_CANDIDATE$/D',$set['admission_env'])||
            !is_array($set['vendors']??null)||!array_is_list($set['vendors'])||!$set['vendors'])
            throw new InvalidArgumentException('Invalid browser vendor set.');
        foreach($set['vendors'] as $vendor) {
            if(!is_string($vendor)||($vendors[$vendor]['kind']??null)!=='browser'||isset($members[$vendor]))
                throw new InvalidArgumentException('Invalid or duplicate browser set member.');
            $members[$vendor]=$id;
        }
    }
    foreach($vendors as $id=>$row)if($row['kind']==='browser'&&!isset($members[$id]))
        throw new InvalidArgumentException('Browser vendor has no staging set.');
    return $doc;
}
function cms_vendor_registry(): array {
    static $registry=null;
    return $registry??=cms_vendor_registry_parse(cms_vendor_read_json(__DIR__.'/vendor-registry.json',131072));
}
// Only independent, reviewed generic packages may enter the offline ZIP path.
function cms_vendor_generic_package_supported(string $id): bool {
    $spec=cms_vendor_registry()['vendors'][$id]??null;
    return $spec!==null&&($spec['kind']==='php-tree'||($spec['kind']==='candidate'&&$spec['consumers']===[]));
}
function cms_vendor_browser_set(string $id): array {
    $r=cms_vendor_registry();
    $set=$r['browser_sets'][$id]??throw new InvalidArgumentException('Unknown browser vendor set.');
    $vendors=[];
    foreach($set['vendors'] as $vendor)$vendors[$vendor]=$r['vendors'][$vendor]['browser'];
    return ['directory'=>$set['directory'],'admission_env'=>$set['admission_env'],'vendors'=>$vendors];
}
function cms_vendor_browser_pins(string $id): array {
    $pins=[];
    foreach(cms_vendor_browser_set($id)['vendors'] as $vendor=>$spec)
        $pins[$vendor]=['version'=>$spec['version'],'receipt'=>$spec['receipt']];
    return $pins;
}
function cms_vendor_build_admitted(string $build,$value): bool {
    return is_string($value)&&preg_match('/^[0-9]{11}$/D',$build)===1&&hash_equals($build,$value);
}
