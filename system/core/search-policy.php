<?php
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/presentation-functions.php';
require_once dirname(__DIR__).'/storage/paths.php';

// The manifest declares a maximum searchable surface. Admin settings can
// narrow it, never expose fields or sources not declared by the provider.
function cms_search_policy_catalog(?array $registry=null): array {
    $out=['disabled'=>[],'files_off'=>[],'omit'=>[]];
    foreach($registry??cms_tool_registry('search') as $id=>$cap) {
        $out['disabled'][]=$id;
        if ($cap['files']) $out['files_off'][]=$id;
        foreach($cap['types'] as $kind=>$type) foreach($type['fields'] as $field)
            if ($field!=='title') $out['omit'][]=$id.'|'.$kind.'|'.$field;
    }
    foreach($out as &$list) sort($list,SORT_STRING);
    unset($list);return $out;
}
function cms_search_policy_normalize(array $input,array $catalog,bool $strict=true): array {
    if (array_diff(array_keys($input),array_keys($catalog))) throw new InvalidArgumentException('Unknown search policy.');
    $out=[];
    foreach($catalog as $key=>$allowed) {
        $values=$input[$key]??[];
        if (!is_array($values)||!array_is_list($values)) throw new InvalidArgumentException('Invalid search policy.');
        $valid=[];
        foreach($values as $v) {
            if (!is_string($v)) throw new InvalidArgumentException('Invalid search selector.');
            if (!in_array($v,$allowed,true)) {
                if ($strict) throw new InvalidArgumentException('Unknown search selector.');
                // Removed providers or fields are not searchable. Their settings
                // have no effect on the installed manifest.
                continue;
            }
            $valid[$v]=true;
        }
        $list=array_keys($valid);sort($list,SORT_STRING);$out[$key]=$list;
    }
    return $out;
}
function cms_search_policy(?array $registry=null): array {
    $catalog=cms_search_policy_catalog($registry);
    $raw=defined('DR')?sps_storage_json_read(sps_data_path('config/search.json'),[]):[];
    return cms_search_policy_normalize($raw,$catalog,false);
}
function cms_search_policy_effective(array $registry,array $policy): array {
    foreach($registry as $id=>&$cap) {
        if (in_array($id,$policy['disabled'],true)) {unset($registry[$id]);continue;}
        if (in_array($id,$policy['files_off'],true)) $cap['files']=false;
        foreach($cap['types'] as $kind=>&$type)
            $type['fields']=array_values(array_filter($type['fields'],static fn($f)=>!in_array($id.'|'.$kind.'|'.$f,$policy['omit'],true)));
        unset($type);
    }
    unset($cap);return $registry;
}
// Compose a provider's existing search policy with the selected structure's
// effective functions. Unbound fields retain their declared discovery role.
// A file-only result remains eligible only when its attachment slot is allowed.
function cms_search_project_types(string $module,array $types,bool $files,array $modes,array $policy): array {
    if (!cms_module_placement_allowed($modes,$module,$policy)) return [];
    $out=[];
    foreach($types as $kind=>$type) {
        $bindings=$type['function_fields']??[];
        $allowed=static fn($field)=>!isset($bindings[$field])||cms_module_functions_available($module,$bindings[$field],$modes,$policy);
        $type['fields']=array_values(array_filter($type['fields'],$allowed));
        $type['files']=$files&&$allowed('files');
        if ($type['fields']||$type['files']) $out[$kind]=$type;
    }
    return $out;
}
function cms_search_registry(bool $publicAddresses=false): array {
    $registry=cms_tool_registry('search');
    return $publicAddresses?$registry:cms_search_policy_effective($registry,cms_search_policy($registry));
}
function cms_search_policy_revision(array $registry,array $policy): string {
    return hash('sha256',json_encode([$registry,$policy],JSON_THROW_ON_ERROR));
}
function cms_search_policy_model(): array {
    $registry=cms_tool_registry('search');$policy=cms_search_policy($registry);
    $rows=[];
    foreach($registry as $id=>$cap) {
        $types=[];
        foreach($cap['types'] as $kind=>$type) {
            $fields=[];
            foreach($type['fields'] as $field) if ($field!=='title') {
                $token=$id.'|'.$kind.'|'.$field;
                $fields[]=['token'=>$token,'label'=>$field,'omit'=>in_array($token,$policy['omit'],true)];
            }
            $types[]=['kind'=>$kind,'label'=>cms_tool_label($id,$type['label'],$kind),'fields'=>$fields];
        }
        $rows[]=['id'=>$id,'title'=>cms_tool_label($id,'title',$id),'types'=>$types,'disabled'=>in_array($id,$policy['disabled'],true),
            'files'=>$cap['files'],'files_off'=>in_array($id,$policy['files_off'],true)];
    }
    return ['rows'=>$rows,'revision'=>cms_search_policy_revision($registry,$policy)];
}
function cms_search_policy_save(array $input,$revision): void {
    $registry=cms_tool_registry('search');
    $next=cms_search_policy_normalize($input,cms_search_policy_catalog($registry));
    $path=sps_data_path('config/search.json');
    require_once dirname(__DIR__).'/storage-atomic.php';
    $lock=sps_storage_lock($path.'.lock',true);
    try {
        if (!is_string($revision)||!hash_equals(cms_search_policy_revision($registry,cms_search_policy($registry)),$revision))
            throw new DomainException('Search settings changed.');
        sps_storage_json_write($path,$next);
    } finally {fclose($lock);}
}
