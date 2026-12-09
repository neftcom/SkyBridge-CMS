<?php
// SPDX-License-Identifier: MIT
// One inventory for all registered vendors, independent of their consumers.
require_once __DIR__.'/vendor-inventory.php';
require_once __DIR__.'/vendor-deployed.php';
function cms_vendor_candidates(): array {
    $out=[];
    foreach(cms_vendor_registry()['vendors'] as $id=>$row)if($row['kind']==='candidate')
        $out[$id]=['name'=>$row['name'],'category'=>$row['category'],'target'=>$row['target'],'adapter'=>null];
    return $out;
}
function cms_vendor_local_metadata(string $path): array {
    $out=['present'=>false,'version'=>''];
    if (!is_dir($path)||is_link($path)||realpath($path)!==$path) return $out;
    $out['present']=true;
    foreach(['package.json','composer.json'] as $name) {
        $manifest=$path.'/'.$name;
        if (!is_file($manifest)||is_link($manifest)||realpath($manifest)!==$manifest||filesize($manifest)>131072) continue;
        try {
            $m=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
            $v=$m['version']??null;
            if (is_string($v)&&strlen($v)<=128&&!preg_match('/[\x00-\x1f\x7f]/',$v)) {$out['version']=$v;break;}
        } catch(Throwable) {}
    }
    return $out;
}

function cms_vendor_inventory(array $editors,?string $root=null,?string $build=null): array {
    $root??=dirname(__DIR__,2).'/vendor';$site=dirname($root);
    $build??=defined('BUILD_ID')?(string)BUILD_ID:'';
    $registry=cms_vendor_registry();$rows=[];$issues=[];$browser=[];$setDirectories=[];
    $editorRows=[];
    foreach($editors['rows']??[] as $row)
        if(is_array($row)&&is_string($row['id']??null))$editorRows[$row['id']]=$row;
    foreach($registry['browser_sets'] as $setId=>$set) {
        $report=cms_vendor_browser_report($site,$setId,$build);
        $setDirectories[basename(dirname($set['directory']))]=true;
        foreach($set['vendors'] as $id)$browser[$id]=[$report,$set['directory']];
    }
    foreach($registry['vendors'] as $id=>$spec) {
        $local=cms_vendor_local_metadata($root.'/'.$id);
        $row=['id'=>$id,'name'=>$spec['name'],'category'=>$spec['category'],'target'=>$spec['target'],
            'adapter'=>null,'directory'=>'vendor/'.$id,'version'=>'','qualified_version'=>'',
            'consumers'=>$spec['consumers'],'state'=>'admin_vendor_candidate','expected_version'=>'',
            'receipt_build'=>'','diagnostic'=>'','upstream_version'=>'','ready'=>false,'enabled'=>false,'approved'=>false];
        switch($spec['kind']) {
            case 'editor':
                $asset=$editorRows[$id]??[];
                $row=array_replace($row,$asset,['adapter'=>'editor','version'=>($asset['version']??'')!==''?$asset['version']:$local['version']]);
                $row['state']=empty($row['ready'])?'editor_missing':
                    (empty($row['enabled'])?'up_vendor_inactive':(!empty($row['approved'])?'editor_ready':'editor_review'));
                break;
            case 'candidate':
                $row['version']=$local['version'];
                $row['state']=$local['present']?'admin_vendor_no_adapter':'admin_vendor_candidate';
                $package=cms_vendor_deployed_summary($root.'/'.$id,$id);
                if($package!==null) {
                    $row['version']=$package['version'];$row['upstream_version']=$package['upstream_version'];
                    $row['diagnostic']=$package['status'];
                    if($row['version']==='')$row['state']='up_vendor_unverified';
                }
                break;
            case 'browser':
                [$report,$directory]=$browser[$id];$row['adapter']='browser';
                $row['directory']=$directory.'/'.$id;
                $row['version']=$report['versions'][$id]??'';
                $row['expected_version']=$spec['browser']['version'];
                $row['receipt_build']=$report['build'];$row['diagnostic']=$report['status'];
                $row['state']=$row['version']!==''?
                    ($report['status']==='ready'?($report['admitted']?'up_vendor_admitted':'up_vendor_staged'):'up_vendor_stale'):
                    (!empty($report['present'][$id])?'up_vendor_unverified':
                        ($local['present']?'up_vendor_source':'admin_vendor_candidate'));
                break;
            case 'php-tree':
                $report=cms_vendor_php_tree_report($site,$spec['tree']);
                $row['adapter']='php-tree';$row['directory']=$spec['tree']['directory'];
                $row['version']=$report['version'];$row['expected_version']=$report['expected_version'];
                $row['target']=$report['expected_version'];$row['diagnostic']=$report['status'];
                $row['state']=$row['version']!==''?'up_vendor_verified':
                    (($report['present']||$local['present'])?'up_vendor_unverified':'admin_vendor_candidate');
                $package=cms_vendor_deployed_summary($root.'/'.$id,$id);
                if($package!==null) {
                    $row['upstream_version']=$report['version'];
                    if($report['status']==='ready'&&$package['version']!==''&&$package['upstream_version']===$report['version']) {
                        $row['version']=$package['version'];$row['diagnostic']=$package['status'];
                    } else {
                        $row['version']='';$row['diagnostic']='package-integrity';$row['state']='up_vendor_unverified';
                    }
                }
                break;
        }
        $rows[$id]=$row;
    }
    // A folder alone is never registration, and never an execution grant.
    if(is_dir($root)&&realpath($root)===$root)foreach(new DirectoryIterator($root) as $entry)
        if(!$entry->isDot()&&($entry->isDir()||$entry->isLink())&&
            !isset($registry['vendors'][$entry->getFilename()])&&!isset($setDirectories[$entry->getFilename()])&&cms_package_id($entry->getFilename()))
            $issues[]=$entry->getFilename();
    sort($issues,SORT_STRING);
    uasort($rows,static fn($a,$b)=>strcasecmp($a['name'],$b['name'])?:strcmp($a['id'],$b['id']));
    return ['rows'=>array_values($rows),'unregistered'=>$issues];
}
function cms_vendor_apps(array $editors,?string $root=null): array {
    return cms_vendor_inventory($editors,$root)['rows'];
}
