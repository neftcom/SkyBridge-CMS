<?php
require_once __DIR__.'/function-policy.php';
// Deployment-owned metadata; never evaluate examples or dispatch arbitrary PHP.
function cms_presentation_catalog(): array {
    static $catalog=null;
    if ($catalog!==null) return $catalog;
    $path=__DIR__.'/presentation-functions.json';
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Presentation contract unavailable.');
    $data=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    $keys=['schema','collections','fields','output','system_input','material_types','components','module_blocks','examples','presets'];
    if (!is_array($data)||array_diff($keys,array_keys($data))||array_diff(array_keys($data),$keys)||$data['schema']!=='sps.presentation.functions')
        throw new RuntimeException('Invalid presentation contract.');
    foreach(array_slice($keys,1) as $key) if (!is_array($data[$key])) throw new RuntimeException('Invalid presentation section.');
    foreach($data['fields'] as $spec) if (!is_array($spec)||count($spec)!==4||!in_array($spec[3],['any','image','detail','agenda','forum_discussion','attributes'],true))
        throw new RuntimeException('Invalid presentation field.');
    foreach($data['output'] as $spec) if (!is_array($spec)||count($spec)!==6||!in_array($spec[2],['collection','detail','both'],true)||
        !in_array($spec[5],[null,'feed','submit','comments'],true)||!preg_match('~^blocks/(?:common/)?[a-z0-9-]+\\.php$~D',$spec[3]))
        throw new RuntimeException('Invalid presentation function.');
    foreach($data['presets'] as $spec) if (!is_array($spec)||!array_is_list($spec)||count($spec)!==2||!is_string($spec[0])||!isset($data['collections'][$spec[0]])||!is_int($spec[1])||$spec[1]<0||$spec[1]>26) throw new RuntimeException('Invalid structure preset.');
    $views=['core-content'=>true,'unavailable'=>true];
    foreach($data['module_blocks'] as $id=>$spec) {
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9._-]*$/D',$id)||!is_array($spec)||!array_is_list($spec)||count($spec)!==3||
            !is_string($spec[0])||!is_array($spec[1])||!is_array($spec[2])) throw new RuntimeException('Invalid module presentation.');
        foreach([$spec[0],...$spec[1]] as $view) {
            if (!is_string($view)||!preg_match('/^[a-z][a-z0-9-]*$/D',$view)||isset($views[$view])) throw new RuntimeException('Invalid module view.');
            $views[$view]=true;
        }
        foreach($spec[2] as $key=>$fn) if (!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||!is_array($fn)||count($fn)!==3||
            !is_string($fn[0])||!in_array($fn[1],['text','links','partial','chat'],true)||!is_string($fn[2])||
            !preg_match('/^[a-z][a-z0-9_-]*$/D',$fn[2])) throw new RuntimeException('Invalid module output.');
    }
    return $catalog=$data;
}
function cms_presentation_default(bool|array $auto,string $mode): bool {
    return is_bool($auto)?$auto:in_array($mode,$auto,true);
}
function cms_presentation_material_types(?string $group=null): array {
    $types=cms_presentation_catalog()['material_types'];
    return $group===null?$types:array_filter($types,static fn($spec)=>$spec[0]===$group);
}
function cms_presentation_material_kind(string $type): ?string {return cms_presentation_material_types()[$type][0]??null;}
function cms_presentation_example(string $kind,string $key): string {
    $args=match($kind){'field'=>'cms_theme_field($m, $view, $item, ','output'=>'cms_theme_feature($m, $view, $block, ',
        default=>throw new InvalidArgumentException('Unknown presentation example.')};
    return '<?= '.$args.var_export($key,true).') ?>';
}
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
    if (!is_array($spec)||array_diff(array_keys($spec),['api','partials','functions'])||($spec['api']??null)!==1||
        !is_array($spec['partials']??null)||!array_is_list($spec['partials'])||!is_array($spec['functions']??null)||
        ($spec['functions']&&array_is_list($spec['functions']))) throw new InvalidArgumentException('Invalid extension presentation.');
    $parts=[];$labels=[];
    foreach($spec['partials'] as $part) {
        if (!is_string($part)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$part)||isset($parts[$part])) throw new InvalidArgumentException('Invalid presentation partial.');
        $parts[$part]=true;
    }
    foreach($spec['functions'] as $key=>$fn) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||!is_array($fn)||!array_is_list($fn)||count($fn)!==3||
            !is_string($fn[0])||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$fn[0])||isset($labels[$fn[0]])||
            !in_array($fn[1],['text','links','partial'],true)||!is_string($fn[2])||!preg_match('/^[a-z][a-z0-9_-]*$/D',$fn[2])||
            ($fn[1]==='partial'&&!isset($parts[$fn[2]]))) throw new InvalidArgumentException('Invalid presentation output.');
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
function cms_presentation_partial(string $view,string $part): string {
    return 'blocks/'.(str_starts_with($view,'ext-')?$view.'/':'').$part.'.php';
}
function cms_presentation_module_files(bool $installed=true): array {
    static $cache=[];
    $installed=$installed&&is_callable(['Module','registry']);
    if (isset($cache[(int)$installed])) return $cache[(int)$installed];
    $files=[];
    foreach(cms_presentation_module_blocks($installed) as $id=>[$view,$parts]) {
        $files['blocks/'.$view.'.php']=$id;
        foreach($parts as $name) $files[cms_presentation_partial($view,$name)]=$id;
    }
    return $cache[(int)$installed]=$files;
}
function cms_presentation_module_view(string $id): ?string {return cms_presentation_module_blocks()[$id][0]??null;}

function cms_presentation_module_label(string $id,string $key): string {
    return isset(cms_presentation_catalog()['module_blocks'][$id])?cms_t($key):cms_mt($id,$key,$key);
}
function cms_content_presets(): array {return array_map(static fn($spec)=>$spec[0],cms_presentation_catalog()['presets']);}
function cms_content_preset_keys(): array {return array_keys(cms_content_presets());}

// Module output slots are scoped to the page's managed structure. Ordinary
// pages inherit the registered output of their enabled providers.
function cms_section_output_modes(PDO $db,string $uid): array {
    $raw=cms_query($db,'SELECT b.config_json FROM core_site_sections s JOIN core_page_blocks b ON b.id=s.block_id WHERE s.page_uid=?',[$uid])->fetchColumn();
    return $raw===false?[]:(json_decode($raw,true,32,JSON_THROW_ON_ERROR)['module_output']??[]);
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
function cms_presentation_provider_readiness(array $ids): array {
    $out=array_fill_keys($ids,false);
    if (!$out||!is_callable(['Module','registry'])||!is_callable(['Module','enabled'])) return $out;
    $registry=Module::registry();
    $eligible=array_values(array_filter(array_keys($out),static fn($id)=>isset($registry[$id]['block'])));
    if (!$eligible) return $out;
    $active=is_callable(['Module','enabledMany'])?Module::enabledMany($eligible):
        array_combine($eligible,array_map(static fn($id)=>Module::enabled($id),$eligible));
    require_once __DIR__.'/theme-contract.php';
    foreach($eligible as $id) $out[$id]=!empty($active[$id])&&cms_theme_module_ready($id);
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
