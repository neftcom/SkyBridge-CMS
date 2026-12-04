<?php
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/presentation-functions.php';
require_once dirname(__DIR__).'/storage/paths.php';
require_once __DIR__.'/discovery-policy.php';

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
        $out[$key]=cms_discovery_selectors($input[$key]??[],$allowed,$strict);
    }
    return $out;
}
function cms_search_policy(?array $registry=null): array {
    $registry??=cms_tool_registry('search');
    return defined('DR')?cms_discovery_policy_read('search',$registry):cms_search_policy_normalize([],cms_search_policy_catalog($registry),false);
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
    return cms_discovery_policy_token('search',$registry,$policy);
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
    cms_discovery_policy_save('search',cms_tool_registry('search'),$input,$revision);
}
