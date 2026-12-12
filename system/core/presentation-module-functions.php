<?php
// Module presentation contract; loaded by presentation-functions.php.
// A binding belongs to the provider that declares the referenced slots.
function cms_presentation_dependency_list($required,array $slots): array {
    if (!is_array($required)||!array_is_list($required)||!$required) throw new InvalidArgumentException('Invalid function dependencies.');
    $seen=[];
    foreach($required as $slot) {
        if (!is_string($slot)||!isset($slots[$slot])||isset($seen[$slot])) throw new InvalidArgumentException('Unknown or duplicate function dependency.');
        $seen[$slot]=true;
    }
    return $required;
}
// External modules declare data-only output slots in their own deployment manifest.
function cms_presentation_extension_validate($spec): array {
    if (!is_array($spec)||array_diff(array_keys($spec),['api','partials','functions','bundled','variants','account_tab'])||($spec['api']??null)!==1||
        !is_array($spec['partials']??null)||!array_is_list($spec['partials'])||!is_array($spec['functions']??null)||
        ($spec['functions']&&array_is_list($spec['functions']))) throw new InvalidArgumentException('Invalid extension presentation.');
    if (!is_bool($spec['bundled']??false)||!is_array($spec['variants']??[])) throw new InvalidArgumentException('Invalid extension presentation options.');
    foreach($spec['variants']??[] as $key=>$label) if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$key)||!is_string($label)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$label)) throw new InvalidArgumentException('Invalid extension display variant.');
    if(array_key_exists('account_tab',$spec)) {
        $tab=$spec['account_tab'];
        if(!is_array($tab)||count($tab)!==2||!is_string($tab['function']??null)||!isset($spec['functions'][$tab['function']])
            ||!is_string($tab['permission']??null)||!preg_match('/^[a-z][a-z0-9_]*$/D',$tab['permission']))
            throw new InvalidArgumentException('Invalid account tab.');
    }
    $parts=[];$labels=[];
    foreach($spec['partials'] as $part) {
        if (!is_string($part)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$part)||in_array($part,['block','pagination'],true)||isset($parts[$part])) throw new InvalidArgumentException('Invalid presentation partial.');
        $parts[$part]=true;
    }
    foreach($spec['functions'] as $key=>$fn) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||!is_array($fn)||!array_is_list($fn)||count($fn)!==3||
            !is_string($fn[0])||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$fn[0])||isset($labels[$fn[0]])||
            !in_array($fn[1],['text','links','partial'],true)||!is_string($fn[2])||!preg_match('/^[a-z][a-z0-9_-]*$/D',$fn[2])||
            ($fn[1]==='partial'&&$fn[2]!=='pagination'&&!isset($parts[$fn[2]]))) throw new InvalidArgumentException('Invalid presentation output.');
        $labels[$fn[0]]=true;
    }
    return $spec;
}
function cms_presentation_module_blocks(bool $installed=true): array {
    static $cache=null;
    $out=cms_presentation_catalog()['module_blocks'];
    if (!$installed||!is_callable(['Module','registry'])) return $out;
    if ($cache!==null) return $cache;
    foreach(Module::registry() as $id=>$def) {
        $view=$def['block']['view']??null;
        if (!isset($out[$id])&&is_string($view)&&preg_match('/^ext-[a-z0-9]+(?:-[a-z0-9]+)*$/D',$view)) {
            $spec=$def['block']['presentation']??['partials'=>[],'functions'=>[]];
            $out[$id]=[$view,$spec['partials'],$spec['functions']];
        }
    }
    return $cache=$out;
}
function cms_presentation_module_id(string $view): ?string {
    foreach(cms_presentation_module_blocks() as $id=>$spec) if ($spec[0]===$view) return $id;
    return null;
}
function cms_presentation_module_path(string $id,string $view,string $part='block'): string {
    return str_starts_with($view,'ext-')?'modules/'.$id.'/'.$part.'.php':'blocks/'.($part==='block'?$view:$part).'.php';
}
function cms_presentation_partial(string $view,string $part): string {
    $id=cms_presentation_module_id($view);
    if ($id===null) throw new InvalidArgumentException('Unknown module view.');
    return cms_presentation_module_path($id,$view,$part);
}
function cms_presentation_module_files(bool $installed=true): array {
    static $cache=[];
    $installed=$installed&&is_callable(['Module','registry']);
    if (isset($cache[(int)$installed])) return $cache[(int)$installed];
    $files=[];
    foreach(cms_presentation_module_blocks($installed) as $id=>[$view,$parts]) {
        $files[cms_presentation_module_path($id,$view)]=$id;
        foreach($parts as $name) $files[cms_presentation_module_path($id,$view,$name)]=$id;
    }
    return $cache[(int)$installed]=$files;
}
function cms_presentation_module_view(string $id): ?string {return cms_presentation_module_blocks()[$id][0]??null;}

function cms_presentation_module_label(string $id,string $key): string {
    return isset(cms_presentation_catalog()['module_blocks'][$id])?cms_t($key):cms_mt($id,$key,$key);
}
function cms_content_presets(): array {return array_map(static fn($spec)=>$spec['view'],cms_presentation_catalog()['presets']);}
function cms_content_preset_keys(): array {return array_keys(cms_content_presets());}

// Module output slots are scoped to the page's managed structure. Ordinary
// pages inherit the registered output of their enabled providers.
function cms_section_output_modes_from_config(string $raw): array {
    // Decode the stored JSON object in PHP on both database backends.
    // Malformed persisted policy must never become an unrestricted default.
    $config=json_decode($raw,false,32,JSON_THROW_ON_ERROR);
    if(!$config instanceof stdClass) throw new RuntimeException('Invalid structure configuration.');
    if(!property_exists($config,'module_output')) return [];
    $modes=$config->module_output;
    if($modes===[]) return []; // Canonical empty PHP map may be encoded as [].
    if(!$modes instanceof stdClass) throw new RuntimeException('Invalid structure output policy.');
    $out=(array)$modes;
    foreach($out as $key=>$value) {
        if(!is_string($key)||!preg_match('/^(?:provider:[a-z][a-z0-9_.-]*|output:[a-z][a-z0-9_.-]*:[a-z][a-z0-9_]*)$/D',$key)||
            !in_array($value,['auto','0','1'],true)) throw new RuntimeException('Invalid structure output mode.');
    }
    return $out;
}
function cms_section_output_modes(PDO $db,string $uid): array {
    $raw=cms_query($db,'SELECT b.config_json FROM core_site_sections s JOIN core_page_blocks b ON b.id=s.block_id WHERE s.page_uid=?',[$uid])->fetchColumn();
    return $raw===false?[]:cms_section_output_modes_from_config($raw);
}
function cms_module_placement_allowed(array $modes,string $module,?array $policy=null): bool {
    if (str_starts_with($module,'@')) return true;
    $key='provider:'.$module;
    return cms_function_effective($key,$modes[$key]??'auto',true,$policy);
}
// The same deployed provider must be usable in the matrix, constructor,
// editor and server-side placement/action checks. A selected flag is not
// evidence of an installed or complete provider.
function cms_presentation_provider_ready(string $id): bool {
    if (!is_callable(['Module','registry'])||!isset(Module::registry()[$id]['block'])||
        !is_callable(['Module','enabled'])||!Module::enabled($id)) return false;
    require_once __DIR__.'/theme-contract.php';
    return cms_theme_module_ready($id);
}
// Read-only catalog projection. The single-provider predicate above remains
// the independent check used by direct actions and writes.
function cms_presentation_provider_readiness(array $ids,?array $activity=null): array {
    $out=array_fill_keys($ids,false);
    if (!$out||!is_callable(['Module','registry'])||!is_callable(['Module','enabled'])) return $out;
    $registry=Module::registry();
    $eligible=array_values(array_filter(array_keys($out),static fn($id)=>isset($registry[$id]['block'])));
    if (!$eligible) return $out;
    $activity??=is_callable(['Module','enabledMany'])?Module::enabledMany($eligible):
        array_combine($eligible,array_map(static fn($id)=>Module::enabled($id),$eligible));
    require_once __DIR__.'/theme-contract.php';
    foreach($eligible as $id) $out[$id]=!empty($activity[$id])&&cms_theme_module_ready($id);
    return $out;
}
function cms_module_placement_current(PDO $db,string $uid,string $module,?string $action=null): bool {
    if (str_starts_with($module,'@')) return true;
    if (!cms_presentation_provider_ready($module)) return false;
    $modes=cms_section_output_modes($db,$uid);
    $policy=cms_function_policy($db,$db->inTransaction());
    $slot=$action===null?null:(Module::registry()[$module]['function_actions'][$action]??null);
    return $slot===null?cms_module_placement_allowed($modes,$module,$policy):cms_module_output_allowed($modes,$module,$slot,$policy);
}
// A setting is editable if at least one of its declared functions is available.
// This is metadata owned by the deployed module, never a request-supplied key.
function cms_module_setting_bindings(string $module): array {
    return is_callable(['Module','registry'])?(Module::registry()[$module]['function_settings']??[]):[];
}
function cms_module_functions_available(string $module,array $slots,array $modes,?array $policy=null): bool {
    foreach($slots as $slot) if (cms_module_output_allowed($modes,$module,$slot,$policy)) return true;
    return false;
}
function cms_module_locked_settings(string $module,array $modes,?array $policy=null): array {
    $locked=[];
    foreach(cms_module_setting_bindings($module) as $field=>$slots)
        if (!cms_module_functions_available($module,$slots,$modes,$policy)) $locked[$field]=true;
    return $locked;
}
function cms_module_discovery_fields(string $module,string $slot): array {
    $types=is_callable(['Module','registry'])?(Module::registry()[$module]['capabilities']['search']['types']??[]):[];
    $out=[];
    foreach($types as $kind=>$type) foreach($type['function_fields']??[] as $field=>$slots)
        if (in_array($slot,$slots,true)) $out[]=$kind.'|'.$field;
    return $out;
}
function cms_module_output_key(string $module,string $slot): string {return 'output:'.$module.':'.$slot;}
function cms_module_output_allowed(array $modes,string $module,string $slot,?array $policy=null): bool {
    $key=cms_module_output_key($module,$slot);
    return cms_module_placement_allowed($modes,$module,$policy)&&cms_function_effective($key,$modes[$key]??'auto',true,$policy);
}
