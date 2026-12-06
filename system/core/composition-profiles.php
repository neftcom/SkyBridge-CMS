<?php
// SPDX-License-Identifier: MIT
// Deployment composition is not the installed site identity or live module
// state. Review never writes configuration, activates modules or loads code.
require_once __DIR__.'/services.php';
require_once __DIR__.'/module-catalog.php';
require_once dirname(__DIR__).'/site-templates.php';

require_once __DIR__.'/theme-setup.php';

function cms_core_composition_profiles(): array {
    $out=[];
    foreach(cms_theme_setup_catalogue() as $theme=>$setup)
        $out[$theme]=['theme'=>$theme,'blocks'=>$setup['core_blocks'],'modules'=>array_keys($setup['modules']),
            'module_requirements'=>$setup['modules']];
    return $out;
}

// An absent optional block can be installed with a verified distribution.
// A profile pin or requested module cannot be silently replaced or dropped.
// With null live state the report is a source candidate, not an apply permit.
function cms_core_composition_review(string $id,?array $requested=null): array {
    $p=cms_core_composition_profiles()[$id]??throw new InvalidArgumentException('Unknown composition profile.');
    $catalogue=cms_core_service_block_catalogue();
    $known=$catalogue['blocks'];$target=array_keys($p['blocks']);
    $packages=cms_module_discovery()['packages'];$errors=[];$blockStates=[];$modules=[];$blocked=[];$settings=[];
    try {$settings=cms_component_settings_plan(cms_theme_setup($id),$packages);}
    catch(InvalidArgumentException|DomainException|RuntimeException $e) {$errors[]=['code'=>'component_settings_invalid','id'=>$id];}
    $closure=cms_core_service_block_report(array_values(array_intersect($target,array_keys($known))),$target);
    foreach($closure as $need=>$state) {
        if(!$state['selected']) $errors[]=['code'=>'block_dependency_not_selected','id'=>$need];
        elseif($state['state']==='dependency_unavailable') $errors[]=['code'=>'block_dependency_unavailable','id'=>$need];
    }
    if(!sps_site_template_valid($p['theme'])) $errors[]=['code'=>'theme_unavailable','id'=>$p['theme']];
    foreach($p['blocks'] as $block=>$pin) {
        if(!isset($known[$block])) {$errors[]=['code'=>'unknown_block','id'=>$block];continue;}
        if($known[$block]['api']!==$pin['api']||$known[$block]['version']!==$pin['version'])
            $errors[]=['code'=>'block_version_mismatch','id'=>$block];
        $code=cms_core_service_block_code_state($block);
        $blockStates[$block]=['pin'=>$pin,'code'=>$code,'current'=>cms_core_service_block_state($block),
            'target'=>$closure[$block]['state'],'dependencies'=>$closure[$block]['dependencies']];
        if($code!=='ready') $errors[]=['code'=>'block_code_unavailable','id'=>$block];
    }
    foreach($p['modules'] as $module) {
        $package=$packages[$module]??null;
        if($package===null) {$errors[]=['code'=>'module_unavailable','id'=>$module];continue;}
        $pin=$p['module_requirements'][$module];
        if($package['api']!==$pin['api']||!is_string($package['version']??null)||version_compare($package['version'],$pin['min_version'],'<'))
            $errors[]=['code'=>'module_version_mismatch','id'=>$module];
        $needs=cms_core_service_block_order(array_values(array_intersect($package['uses']??[],array_keys($known))),$known);
        $requirements=cms_core_module_block_report($package,$target);
        $modules[$module]=['api'=>$package['api'],'version'=>$package['version']??null,'blocks'=>$needs,'core_blocks'=>$requirements];
        foreach($requirements as $block=>$row) if($row['state']!=='ready'&&$row['state']!=='disabled')
            $errors[]=['code'=>'module_block_'.$row['state'],'id'=>$module,'block'=>$block];
        foreach(array_diff($needs,$target) as $need) $errors[]=['code'=>'module_block_not_selected','id'=>$module,'block'=>$need];
    }
    if($requested!==null) {
        foreach($packages as $module=>$package) {
            $needs=array_values(array_diff(cms_core_service_block_order(array_values(array_intersect($package['uses']??[],array_keys($known))),$known),$target));
            if(!$needs) continue;
            $state=$requested[$module]??null;
            if($state===true||$state===null) $blocked[$module]=['state'=>$state===true?'requested':'unknown','blocks'=>$needs];
            elseif($state!==false) throw new InvalidArgumentException('Invalid requested module state.');
        }
    }
    $candidate=$catalogue;$candidate['selected']=$errors?$target:cms_core_service_block_order($target,$known);
    return ['schema'=>1,'profile'=>$id,'theme'=>$p['theme'],'blocks'=>$blockStates,'modules'=>$modules,
        'select'=>array_values(array_diff($target,$catalogue['selected'])),
        'deselect'=>array_values(array_diff($catalogue['selected'],$target)),
        'errors'=>$errors,'blocking_consumers'=>$blocked,'component_settings'=>$settings,
        'state'=>$errors||$blocked?'blocked':($requested===null?'source-candidate':'reviewed-plan'),
        'candidate_service_catalogue'=>$candidate,'writes_performed'=>false];
}
