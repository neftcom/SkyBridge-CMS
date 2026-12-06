<?php
// SPDX-License-Identifier: MIT
// One manifest-facing adapter for existing settings writers. The recipe
// chooses declared fields, never record addresses, handlers or credentials.
require_once __DIR__.'/component-settings-format.php';
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/locale.php';

function cms_component_settings_catalogue(array $setup,array $packages): array {
    $out=['core:language'=>cms_component_settings_contract(['version'=>1,'fields'=>[
        'digest'=>['type'=>'enum','default'=>'ru','values'=>array_keys(CMS_UI_LANGUAGES+CMS_LANGUAGES)]
    ]])];
    foreach($setup['core_blocks'] as $id=>$pin) {
        $spec=cms_core_service_blocks()[$id]['settings']??null;
        if($spec!==null) $out['block:'.$id]=$spec;
    }
    foreach($setup['modules'] as $id=>$pin)
        if($pin['activate']&&isset($packages[$id]['settings'])) $out['module:'.$id]=$packages[$id]['settings'];
    ksort($out,SORT_STRING);return $out;
}
function cms_component_settings_plan(array $setup,array $packages): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $contracts=cms_component_settings_catalogue($setup,$packages);
    $recipe=cms_component_settings_recipe($setup['component_settings'],$contracts);
    $out=[];
    foreach($recipe as $target=>$entry) {
        [$kind,$id]=explode(':',$target,2);
        $path=$kind==='module'?cms_package_directory($id).'/settings.php':__FILE__;
        if(!is_file($path)||realpath($path)!==$path||!is_readable($path)||!is_string($digest=hash_file('sha256',$path)))
            throw new DomainException('Component settings provider unavailable: '.$target);
        $out[$target]=['contract'=>$contracts[$target],'desired'=>$entry['values'],'provider'=>$digest];
    }
    return $out;
}
function cms_component_block_address(): array {
    return cms_store_address(sps_data_path('config/block-settings.json'))??throw new LogicException('Block settings storage unavailable.');
}
function cms_component_block_records(PDO $db): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $raw=cms_store_read(cms_component_block_address(),$db);
    if($raw===null) return [];
    $row=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($row)||count($row)!==2||($row['format']??null)!==1||!is_array($row['blocks']??null))
        throw new RuntimeException('Invalid stored block settings.');
    // Preserve settings for absent or disabled blocks. Validate a known
    // block when it is actually read; do not make unrelated blocks unusable.
    return $row['blocks'];
}
function cms_component_block_resolve(string $id,array $records): array {
    $spec=cms_core_service_blocks()[$id]['settings']??null;
    if($spec===null) {
        if(array_key_exists($id,$records)) throw new DomainException('Block settings contract removed: '.$id);
        return [];
    }
    $defaults=cms_component_settings_defaults($spec);
    if(!array_key_exists($id,$records)) return $defaults;
    $row=$records[$id];
    if(!is_array($row)||count($row)!==2||($row['version']??null)!==$spec['version'])
        throw new DomainException('Block settings contract version changed: '.$id);
    return array_replace($defaults,cms_component_settings_values($spec,$row['values']??null));
}
function cms_component_block_values(string $id,?PDO $db=null): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_component_block_resolve($id,$db===null?[]:cms_component_block_records($db));
}
// Check the deployed target's settings contract before any schema/code
// switch. Do not execute module providers during upgrade preflight.
function cms_component_block_settings_preflight(PDO $db,array $selected): void {
    $records=cms_component_block_records($db);
    foreach($selected as $id) cms_component_block_resolve($id,$records);
}
function cms_component_module_settings_provider(string $id,string $digest): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    static $providers=[];
    $path=cms_package_directory($id).'/settings.php';
    if(!is_file($path)||realpath($path)!==$path||!is_readable($path)||!hash_equals($digest,(string)hash_file('sha256',$path)))
        throw new DomainException('Component settings provider changed.');
    if(isset($providers[$id])) {
        if($providers[$id]['digest']!==$digest) throw new DomainException('Component settings provider changed during request.');
        return $providers[$id]['provider'];
    }
    $p=(static fn(string $path)=>require $path)($path);
    if(!is_array($p)||count($p)!==2||!($p['read']??null) instanceof Closure||!($p['write']??null) instanceof Closure)
        throw new RuntimeException('Invalid module settings provider.');
    $providers[$id]=['digest'=>$digest,'provider'=>$p];return $p;
}
function cms_component_settings_read(PDO $db,string $target,array $entry): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Component settings snapshot required.');
    [$kind,$id]=explode(':',$target,2);$spec=$entry['contract'];
    if($target==='core:language') {
        $r=['revision'=>cms_store_record_revision($db,cms_store_address(sps_data_path('config/languages.json'))),
            'values'=>['digest'=>cms_language_settings_snapshot($db)['digest']]];
    } elseif($kind==='block') {
        $r=['revision'=>cms_store_record_revision($db,cms_component_block_address()),'values'=>cms_component_block_values($id,$db)];
    } elseif($kind==='module') {
        $p=cms_component_module_settings_provider($id,$entry['provider']);$r=$p['read']($db);
    } else throw new LogicException('Unknown component settings target.');
    if(!is_array($r)||count($r)!==2||!is_int($r['revision']??null)||$r['revision']<0)
        throw new RuntimeException('Invalid component settings snapshot.');
    return ['revision'=>$r['revision'],'values'=>cms_component_settings_values($spec,$r['values']??null,true)];
}
function cms_component_settings_write_inside(PDO $db,string $target,array $entry,array $before,array $delta): void {
    if(!$db->inTransaction()) throw new LogicException('Component settings transaction required.');
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_store_reserve_inside($db);
    if(cms_component_settings_read($db,$target,$entry)!==$before)
        throw new DomainException('Component settings changed: '.$target);
    $delta=cms_component_settings_values($entry['contract'],$delta);
    if(!$delta) return;
    $next=array_replace($before['values'],$delta);
    if($next===$before['values']) return;
    [$kind,$id]=explode(':',$target,2);
    if($target==='core:language') {
        $current=cms_language_settings_snapshot($db);
        cms_language_save_inside($db,$current['default'],$next['digest'],cms_language_revision($current));
    } elseif($kind==='block') {
        $selected=array_values(array_intersect(cms_core_site_block_selection($db),cms_core_service_block_selection()));
        if(cms_core_service_block_report([$id],$selected)[$id]['state']!=='ready')
            throw new DomainException('Block settings require an active component.');
        $all=cms_component_block_records($db);
        $all[$id]=['version'=>$entry['contract']['version'],'values'=>$next];ksort($all,SORT_STRING);
        cms_store_write_inside($db,cms_component_block_address(),json_encode(['format'=>1,'blocks'=>$all],JSON_THROW_ON_ERROR));
    } elseif($kind==='module') {
        $registry=cms_module_raw_registry();
        $state=sps_storage_json_read(sps_data_path('config/module-state.dat'),[],$db);
        if(!cms_module_runtime_enabled($id,$registry,$state,$db)) throw new DomainException('Module settings require an active component.');
        $p=cms_component_module_settings_provider($id,$entry['provider']);$p['write']($db,$delta);
    } else throw new LogicException('Unknown component settings target.');
    if(cms_component_settings_read($db,$target,$entry)['values']!==$next)
        throw new DomainException('Component writer did not preserve the exact declared values.');
}
function cms_component_settings_install_inside(PDO $db,array $setup,array $packages): void {
    foreach(cms_component_settings_plan($setup,$packages) as $target=>$entry) {
        $before=cms_component_settings_read($db,$target,$entry);
        cms_component_settings_write_inside($db,$target,$entry,$before,$entry['desired']);
    }
}
