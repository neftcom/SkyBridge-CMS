<?php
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
    foreach($data['presets'] as $mode) if (!is_string($mode)||!isset($data['collections'][$mode])) throw new RuntimeException('Unknown preset view.');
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
function cms_presentation_module_files(): array {
    static $files=null;
    if ($files!==null) return $files;
    $files=[];
    foreach(cms_presentation_catalog()['module_blocks'] as $id=>[$view,$parts])
        foreach([$view,...$parts] as $name) $files['blocks/'.$name.'.php']=$id;
    return $files;
}
function cms_presentation_module_view(string $id): ?string {return cms_presentation_catalog()['module_blocks'][$id][0]??null;}
function cms_content_presets(): array {return cms_presentation_catalog()['presets'];}
function cms_content_preset_keys(): array {return array_keys(cms_content_presets());}
