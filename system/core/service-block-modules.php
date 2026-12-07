<?php
// SPDX-License-Identifier: MIT
// Module compatibility, installation and administration projections.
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

// Core owns localized names for its compatible technical catalogue. The
// libraries themselves remain locale-independent; IDs stay untranslated.
function cms_core_service_block_label(string $id,string $locale,bool $description=false): string {
    require_once __DIR__.'/dictionary.php';
    $key='thematic_'.$id.($description?'_description':'_title');
    if($description&&cms_locale_slot(CMS_LOCALE_DIR,$key)===0) return '';
    return cms_core_text($key,$locale,$id);
}
function cms_core_service_block_state_label(string $state,string $locale): string {
    require_once __DIR__.'/dictionary.php';
    $key=match($state) {
        'ready'=>'module_ready','disabled'=>'module_off','missing'=>'module_missing',
        'invalid','dependency_unavailable','api_mismatch','version_mismatch','operation_mismatch','not_deployed','unknown'=>'thematic_'.$state,
        default=>'module_incomplete'
    };
    return cms_core_text($key,$locale,$state);
}
// Read-only inventory of known contracts, physical members, distribution
// and site selection. Consumer links are derived from module manifests.
function cms_core_service_block_inventory(array $packages,array $siteSelected): array {
    $known=cms_core_service_blocks();$deployed=cms_core_service_block_selection();
    $effective=array_values(array_intersect($siteSelected,$deployed));
    $health=cms_core_service_block_report(array_keys($known),$effective);
    $rows=[];$issues=[];
    foreach($siteSelected as $id) {
        if(!isset($known[$id])) $issues[$id]='unknown';
        elseif(!in_array($id,$deployed,true)) $issues[$id]='not_deployed';
    }
    foreach($health as $id=>$row) {
        $spec=$known[$id];
        $rows[$id]=['api'=>$spec['api'],'version'=>$spec['version'],
            'deployed'=>in_array($id,$deployed,true),'site_selected'=>in_array($id,$siteSelected,true),
            'state'=>$row['state'],'code'=>$row['code'],'dependencies'=>$spec['dependencies'],
            'dependency_states'=>$row['dependencies'],
            'operation_versions'=>array_map(static fn($operation)=>$operation['version'],$spec['operations']),'consumers'=>[]];
        if($rows[$id]['site_selected']&&$row['state']!=='ready'&&!isset($issues[$id])) $issues[$id]=$row['state'];
    }
    ksort($packages,SORT_STRING);
    foreach($packages as $id=>$package) foreach(cms_core_module_block_report($package,$effective) as $block=>$requirement)
        $rows[$block]['consumers'][$id]=['state'=>$requirement['state'],'required'=>$requirement['required'],'operations'=>$requirement['operations']];
    return ['blocks'=>$rows,'issues'=>$issues];
}
