<?php
// SPDX-License-Identifier: MIT
// Deployment-owned optional core libraries. No module registry, no uploaded
// code, no dynamic path supplied by a browser, AI or site content.
// The catalogue describes known service contracts even when code is absent.
require_once __DIR__.'/component-settings-format.php';
function cms_core_block_release_valid($value): bool {
    return is_string($value)&&preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D',$value)===1;
}
// Deterministic topological order of the requested roots and their complete
// dependency closure. The supplied catalogue is trusted deployment metadata.
function cms_core_service_block_order(array $ids,?array $blocks=null): array {
    $blocks??=cms_core_service_blocks();$visiting=[];$done=[];$out=[];
    $visit=static function(string $id)use(&$visit,$blocks,&$visiting,&$done,&$out): void {
        if(isset($done[$id])) return;
        if(isset($visiting[$id])) throw new InvalidArgumentException('Cyclic thematic block dependency: '.$id);
        if(!isset($blocks[$id])) throw new InvalidArgumentException('Unknown thematic block dependency: '.$id);
        $visiting[$id]=true;
        $needs=array_keys($blocks[$id]['dependencies']);sort($needs,SORT_STRING);
        foreach($needs as $need) $visit($need);
        unset($visiting[$id]);$done[$id]=true;$out[]=$id;
    };
    foreach($ids as $id) if(!is_string($id)) throw new InvalidArgumentException('Invalid thematic block ID.');
    sort($ids,SORT_STRING);
    foreach($ids as $id) $visit($id);
    return $out;
}
// Current format only. Known-but-unselected contracts may have no code,
// but their dependency metadata must still be coherent and acyclic.
function cms_core_service_block_validate(array $m): array {
    if(count($m)!==3||($m['format']??null)!==2||!is_array($m['blocks']??null)||
        !is_array($m['selected']??null)||!array_is_list($m['selected']))
        throw new RuntimeException('Invalid core service block catalogue.');
    foreach($m['blocks'] as $id=>$row) {
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$id)||
            !is_array($row)||array_diff(array_keys($row),['api','version','operations','dependencies','settings'])||($row['api']??null)!==1||!is_array($row['operations']??null)||
            !is_array($row['dependencies']??null)||!cms_core_block_release_valid($row['version']??null))
            throw new RuntimeException('Invalid core service block descriptor.');
        if(array_key_exists('settings',$row)) $m['blocks'][$id]['settings']=cms_component_settings_contract($row['settings']);
        foreach($row['operations'] as $name=>$op)
            if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||!is_array($op)||
                !is_int($op['version']??null)||$op['version']<1)
                throw new InvalidArgumentException('Invalid thematic operation version: '.$id);
    }
    foreach($m['blocks'] as $id=>$row) foreach($row['dependencies'] as $need=>$pin) {
        $dep=$m['blocks'][$need]??null;
        if(!is_string($need)||$need===$id||!$dep||!is_array($pin)||count($pin)!==3||
            !is_int($pin['api']??null)||$pin['api']<1||!cms_core_block_release_valid($pin['min_version']??null)||
            !is_array($pin['operations']??null)||!$pin['operations'])
            throw new InvalidArgumentException('Invalid thematic block dependency: '.$id);
        if($dep['api']!==$pin['api']||version_compare($dep['version'],$pin['min_version'],'<'))
            throw new InvalidArgumentException('Incompatible thematic block dependency: '.$id.' -> '.$need);
        foreach($pin['operations'] as $operation=>$version)
            if(!is_string($operation)||!is_int($version)||$version<1||($dep['operations'][$operation]['version']??null)!==$version)
                throw new InvalidArgumentException('Incompatible thematic dependency operation: '.$id.' -> '.$need);
    }
    cms_core_service_block_order(array_keys($m['blocks']),$m['blocks']);
    $seen=[];
    foreach($m['selected'] as $id) {
        if(!is_string($id)||!isset($m['blocks'][$id])||isset($seen[$id]))
            throw new RuntimeException('Invalid core service block selection.');
        $seen[$id]=true;
    }
    return $m;
}
function cms_core_service_block_catalogue(): array {
    static $catalogue=null;
    if($catalogue!==null) return $catalogue;
    $path=__DIR__.'/service-blocks.json';
    if(realpath($path)!==$path||!is_file($path)||!is_readable($path)) throw new RuntimeException('Core service block catalogue unavailable.');
    $raw=file_get_contents($path);
    if($raw===false) throw new RuntimeException('Core service block catalogue unavailable.');
    $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($m)) throw new RuntimeException('Invalid core service block catalogue.');
    return $catalogue=cms_core_service_block_validate($m);
}
function cms_core_service_blocks(): array {return cms_core_service_block_catalogue()['blocks'];}
function cms_core_service_block_selection(): array {return cms_core_service_block_catalogue()['selected'];}
// Distribution selection is the verified availability ceiling; the site's
// logical configuration may choose a subset. Never change deployed code here.
function cms_core_site_block_selection(?PDO $db=null): array {
    $deployed=cms_core_service_block_selection();
    if($db===null) {
        if(!defined('DR')||!function_exists('cms_db_exists')||!cms_db_exists()) return $deployed;
        $db=cms_db();
    }
    $raw=$db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='site-profile.json'")->fetchColumn();
    if($raw===false) return $deployed;
    $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($p)) throw new RuntimeException('Invalid site profile.');
    if(!array_key_exists('core_blocks',$p)) return $deployed;
    $selected=$p['core_blocks'];
    if(!is_array($selected)||!array_is_list($selected)) throw new RuntimeException('Invalid site thematic block selection.');
    $seen=[];
    foreach($selected as $id) {
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$id)||isset($seen[$id]))
            throw new RuntimeException('Invalid site thematic block selection.');
        $seen[$id]=true;
    }
    return $selected;
}
function cms_core_service_block_member(string $id): string {
    if(!isset(cms_core_service_blocks()[$id])) throw new InvalidArgumentException('Unknown core service block.');
    return 'system/core/service-blocks/'.$id.'/service.php';
}
function cms_core_service_block_files(string $id): array {
    $entry=cms_core_service_block_member($id);
    return cms_core_service_blocks()[$id]['operations']?[$entry,dirname($entry).'/api.php']:[$entry];
}
function cms_core_service_block_code_state(string $id): string {
    foreach(cms_core_service_block_files($id) as $relative) {
        $path=dirname(__DIR__,2).'/'.$relative;
        clearstatcache(true,$path);
        if(is_link($path)) return 'invalid';
        if(!is_file($path)) return 'missing';
        if(realpath($path)!==$path||!is_readable($path)) return 'invalid';
    }
    return 'ready';
}
// Check the complete closure in dependency order, without executing any PHP.
function cms_core_service_block_report(array $ids,array $selected): array {
    $known=cms_core_service_blocks();$out=[];$enabled=array_fill_keys($selected,true);
    foreach(cms_core_service_block_order($ids,$known) as $id) {
        $code=cms_core_service_block_code_state($id);$dependencies=[];
        foreach($known[$id]['dependencies'] as $need=>$pin) $dependencies[$need]=$out[$need]['state'];
        $state=!isset($enabled[$id])?'disabled':$code;
        if($state==='ready'&&in_array(false,array_map(static fn($v)=>$v==='ready',$dependencies),true))
            $state='dependency_unavailable';
        $out[$id]=['state'=>$state,'selected'=>isset($enabled[$id]),'code'=>$code,'dependencies'=>$dependencies];
    }
    return $out;
}
function cms_core_service_block_require_selection(array $selected,?array $ceiling=null): array {
    if(!array_is_list($selected)||count($selected)!==count(array_unique($selected,SORT_REGULAR)))
        throw new InvalidArgumentException('Invalid thematic block selection.');
    $ordered=cms_core_service_block_order($selected);
    if($ceiling!==null&&array_diff($selected,$ceiling))
        throw new DomainException('Selected thematic block unavailable in distribution.');
    $report=cms_core_service_block_report($selected,$selected);
    foreach($report as $id=>$row) if($row['state']!=='ready')
        throw new DomainException('Selected thematic block unavailable: '.$id.'; '.$row['state']);
    return $ordered;
}
function cms_core_service_block_state(string $id,?PDO $db=null): string {
    $selected=array_values(array_intersect(cms_core_service_block_selection(),cms_core_site_block_selection($db)));
    return cms_core_service_block_report([$id],$selected)[$id]['state'];
}
function cms_core_service_block_required_states(array $uses): array {
    $ids=array_values(array_intersect($uses,array_keys(cms_core_service_blocks())));
    if(!$ids) return [];
    $selected=array_values(array_intersect(cms_core_service_block_selection(),cms_core_site_block_selection()));
    $report=cms_core_service_block_report($ids,$selected);$states=[];
    foreach($ids as $id) $states[$id]=$report[$id]['state'];
    return $states;
}
function cms_core_service_blocks_ready(array $uses): bool {
    foreach(cms_core_service_block_required_states($uses) as $state) if($state!=='ready') return false;
    return true;
}
function cms_core_service_block_caller(string $file,?string $root=null): ?string {
    $prefix=rtrim($root??dirname(__DIR__,2),'/').'/system/core/service-blocks/';
    if(!str_starts_with($file,$prefix)) return null;
    return preg_match('~^([^/]+)/~D',substr($file,strlen($prefix)),$m)?$m[1]:null;
}
function cms_core_service_block_load(string $id,?PDO $db=null): void {
    if(cms_core_service_block_caller(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'')!==null)
        throw new DomainException('Direct thematic peer loading is forbidden.');
    if(cms_core_service_block_state($id,$db)!=='ready') throw new RuntimeException('Core service block unavailable: '.$id);
    require_once dirname(__DIR__,2).'/'.cms_core_service_block_member($id);
}
// Reuse module health's existing required-file projection; a missing
// optional core service must not invalidate unrelated module manifests.
function cms_core_service_block_members(array $uses): array {
    $out=[];
    $ids=array_values(array_intersect($uses,array_keys(cms_core_service_blocks())));
    foreach(cms_core_service_block_order($ids) as $id) array_push($out,...cms_core_service_block_files($id));
    return array_values(array_unique($out));
}


// Module requirements are independent of current activation. Validate the
// declaration during manifest discovery, then check availability at review,
// installation, upgrade and runtime. A compatible API + minimum release
// permits fixes without forcing every consumer to change its manifest.
function cms_core_module_block_pins(array $uses,$pins): array {
    $known=cms_core_service_blocks();
    $needed=array_values(array_intersect($uses,array_keys($known)));
    if(!is_array($pins)||array_diff($needed,array_keys($pins))||array_diff(array_keys($pins),$needed))
        throw new InvalidArgumentException('Each thematic service in uses requires one core_blocks pin.');
    foreach($pins as $id=>$pin) {
        if(!is_string($id)||!is_array($pin)||count($pin)!==2||
            !is_int($pin['api']??null)||$pin['api']<1||
            !is_string($pin['min_version']??null)||
            !preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D',$pin['min_version']))
            throw new InvalidArgumentException('Invalid thematic block version requirement: '.$id);
    }
    ksort($pins,SORT_STRING);
    return $pins;
}
function cms_core_module_block_report(array $package,?array $selected=null): array {
    $pins=cms_core_module_block_pins($package['uses']??[],$package['core_blocks']??[]);
    if(!$pins) return [];
    $known=cms_core_service_blocks();$selected??=array_values(array_intersect(cms_core_site_block_selection(),cms_core_service_block_selection()));$out=[];
    $closure=cms_core_service_block_report(array_keys($pins),$selected);
    foreach($pins as $id=>$pin) {
        $block=$known[$id];$code=$closure[$id]['code'];
        $enabled=$closure[$id]['selected'];$state=$closure[$id]['state'];
        if($block['api']!==$pin['api']) $state='api_mismatch';
        elseif(version_compare($block['version'],$pin['min_version'],'<')) $state='version_mismatch';
        $operations=[];
        foreach($package['api_operations']??[] as $name=>$version) {
            $prefix='block.'.$id.'.';
            if(!str_starts_with($name,$prefix)) continue;
            $actual=$block['operations'][substr($name,strlen($prefix))]['version']??null;
            $operations[$name]=['required'=>$version,'actual'=>$actual];
            if($version!==$actual) $state='operation_mismatch';
        }
        ksort($operations,SORT_STRING);
        $out[$id]=['state'=>$state,'selected'=>$enabled,'code'=>$code,'required'=>$pin,
            'actual'=>['api'=>$block['api'],'version'=>$block['version']],'operations'=>$operations,
            'dependencies'=>array_intersect_key($closure,array_fill_keys(array_diff(cms_core_service_block_order([$id],$known),[$id]),true))];
    }
    return $out;
}
function cms_core_module_blocks_ready(array $package,?array $selected=null): bool {
    foreach(cms_core_module_block_report($package,$selected) as $row) if($row['state']!=='ready') return false;
    return true;
}
function cms_core_require_module_blocks(array $package,?array $selected=null): array {
    $report=cms_core_module_block_report($package,$selected);
    foreach($report as $id=>$row) if($row['state']!=='ready')
        throw new DomainException('Module '.($package['id']??'?').' requires thematic block '.$id.
            ' API '.$row['required']['api'].' version >= '.$row['required']['min_version'].
            '; actual API '.$row['actual']['api'].' version '.$row['actual']['version'].'; '.$row['state'].'.');
    return $report;
}
// Include only verified, deployment-owned block files in a stable plan.
// This is a receipt, not a replacement for the signed release inventory.
function cms_core_distribution_block_preflight(array $packages): array {
    $selected=cms_core_service_block_require_selection(cms_core_service_block_selection());$blocks=[];$modules=[];
    foreach($selected as $id) {
        $files=[];
        foreach(cms_core_service_block_files($id) as $relative) {
            $path=dirname(__DIR__,2).'/'.$relative;
            $hash=hash_file('sha256',$path);
            if(!is_string($hash)) throw new RuntimeException('Cannot hash thematic block: '.$id);
            $files[$relative]=$hash;
        }
        $blocks[$id]=['contract'=>cms_core_service_blocks()[$id],'files'=>$files];
    }
    foreach($packages as $id=>$package) {
        $report=cms_core_require_module_blocks($package,$selected);
        if($report) $modules[$id]=$report;
    }
    ksort($blocks,SORT_STRING);ksort($modules,SORT_STRING);
    return ['blocks'=>$blocks,'modules'=>$modules];
}

function cms_core_site_blocks_preflight(PDO $db,array $packages): array {
    $selected=cms_core_site_block_selection($db);$deployed=cms_core_service_block_selection();
    cms_core_service_block_require_selection($selected,$deployed);
    require_once __DIR__.'/component-settings.php';
    cms_component_block_settings_preflight($db,$selected);
    $raw=$db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $state=$raw===false?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($state)) throw new RuntimeException('Invalid requested module state.');
    foreach($state as $id=>$on) {
        if(!is_string($id)||!is_bool($on)) throw new RuntimeException('Invalid requested module state.');
        if($on&&!isset($packages[$id])) throw new DomainException('Active module missing from target: '.$id);
    }
    $registry=cms_module_raw_registry();
    foreach($packages as $id=>$p) {
        $def=$registry[$id]??[];
        if($def&&cms_module_requested_state($def,$state,$id)) cms_core_require_module_blocks($p,$selected);
    }
    return $selected;
}
