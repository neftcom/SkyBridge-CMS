<?php
require_once __DIR__.'/function-policy.php';
// Deployment-owned metadata; never evaluate examples or dispatch arbitrary PHP.
function cms_presentation_catalog(): array {
    static $catalog=null;
    if ($catalog!==null) return $catalog;
    $path=__DIR__.'/presentation-functions.json';
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Presentation contract unavailable.');
    $data=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    $keys=['schema','collections','fields','output','system_input','material_types','components','module_blocks','examples','presets','type_rules','input_profiles','collection_defaults','order_modes','layout_options'];
    if (!is_array($data)||array_diff($keys,array_keys($data))||array_diff(array_keys($data),$keys)||$data['schema']!=='sps.presentation.functions')
        throw new RuntimeException('Invalid presentation contract.');
    foreach(array_slice($keys,1) as $key) if (!is_array($data[$key])) throw new RuntimeException('Invalid presentation section.');
    foreach($data['fields'] as $spec) if (!is_array($spec)||count($spec)!==4||!in_array($spec[3],['any','image','detail','agenda','forum_discussion','attributes'],true))
        throw new RuntimeException('Invalid presentation field.');
    foreach($data['output'] as $spec) if (!is_array($spec)||count($spec)!==6||!in_array($spec[2],['collection','detail','both'],true)||
        !in_array($spec[5],[null,'feed','submit','comments'],true)||!preg_match('~^blocks/(?:common/)?[a-z0-9-]+\\.php$~D',$spec[3]))
        throw new RuntimeException('Invalid presentation function.');
    cms_presentation_validate_profiles($data);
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
// The interpreter accepts only named capabilities and the current data-only profile contract.
function cms_presentation_validate_profiles(array $data): void {
    $rules=$data['type_rules'];$inputs=$data['input_profiles'];$defaults=$data['collection_defaults'];
    if (array_keys($rules)!==['comments','moderated','allow_create','submit_moderated']||array_keys($inputs)!==['author','reply']||
        array_keys($defaults)!==['size','comment_size','order','sort_field']||!is_int($defaults['size'])||$defaults['size']<1||$defaults['size']>200||
        !is_int($defaults['comment_size'])||$defaults['comment_size']<1||$defaults['comment_size']>200||$defaults['sort_field']!==''||
        !in_array($defaults['order'],['newest','oldest','activity','title','position'],true)) throw new RuntimeException('Invalid profile defaults.');
    foreach($rules as $rule) if (!is_array($rule)||!array_is_list($rule)||count($rule)!==2||!is_string($rule[0])||!in_array($rule[1],[0,1],true))
        throw new RuntimeException('Invalid type rule.');
    foreach($inputs as $profile) if (!is_int($profile)||$profile<0||$profile>26) throw new RuntimeException('Invalid input profile.');
    if (array_diff(array_keys($data['order_modes']),['newest','oldest','activity','title','position','field_asc','field_desc'])||
        !isset($data['order_modes'][$defaults['order']])) throw new RuntimeException('Invalid ordering contract.');
    foreach($data['order_modes'] as $label) if (!is_string($label)) throw new RuntimeException('Invalid order label.');
    $caps=['visual','thumbnail','fields','nested_groups','discussion_stats','discussion_count','event_date','local_detail','ordinal','table_columns','section_instances'];
    foreach($data['collections'] as $spec) {
        if (!is_array($spec)||!array_is_list($spec)||count($spec)!==4||!is_string($spec[0])||!is_string($spec[1])||
            !is_array($spec[2])||!array_is_list($spec[2])||array_diff($spec[2],$caps)||count($spec[2])!==count(array_unique($spec[2]))||
            ($spec[3]!==null&&(!is_string($spec[3])||!isset($data['order_modes'][$spec[3]])||str_starts_with($spec[3],'field_'))))
            throw new RuntimeException('Invalid collection profile.');
        if (in_array('discussion_stats',$spec[2],true)&&in_array('discussion_count',$spec[2],true)) throw new RuntimeException('Conflicting discussion projection.');
    }
    foreach($data['layout_options'] as $spec) if (!is_array($spec)||!array_is_list($spec)||count($spec)!==3||!is_string($spec[0])||
        !is_string($spec[1])||!is_array($spec[2])||!isset($spec[2][$spec[0]])||array_filter($spec[2],static fn($label)=>!is_string($label)))
        throw new RuntimeException('Invalid layout options.');
    foreach($data['presets'] as $key=>$spec) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$key)||!is_array($spec)||array_keys($spec)!==['view','author_profile','rules','fields']||
            !is_string($spec['view'])||!isset($data['collections'][$spec['view']])||!is_int($spec['author_profile'])||$spec['author_profile']<0||$spec['author_profile']>26||
            !is_array($spec['rules'])||array_diff_key($spec['rules'],$rules)||!is_array($spec['fields'])||!array_is_list($spec['fields']))
            throw new RuntimeException('Invalid structure profile.');
        foreach($spec['rules'] as $flag) if (!in_array($flag,[0,1],true)) throw new RuntimeException('Invalid profile rule.');
        $fields=[];
        foreach($spec['fields'] as $field) {
            if (!is_array($field)||array_keys($field)!==['parameter','key','type','label','required','public']||
                !is_string($field['parameter'])||!preg_match('/^p-[a-f0-9]{32}$/D',$field['parameter'])||!is_string($field['key'])||
                !preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$field['key'])||isset($fields[$field['key']])||!is_string($field['type'])||
                !isset($data['material_types'][$field['type']])||!is_string($field['label'])||!in_array($field['required'],[0,1],true)||!in_array($field['public'],[0,1],true))
                throw new RuntimeException('Invalid initial parameter.');
            $fields[$field['key']]=true;
        }
    }
}
function cms_collection_defaults(): array {return cms_presentation_catalog()['collection_defaults'];}
function cms_presentation_has(string $view,string $capability): bool {
    return in_array($capability,cms_presentation_catalog()['collections'][$view][2]??[],true);
}
// Deployment-owned identities only; never interpolate submitted SQL keys.
function cms_presentation_capability_keys(string $capability,bool $profiles=false): array {
    $catalog=cms_presentation_catalog();$keys=[];
    foreach($profiles?$catalog['presets']:$catalog['collections'] as $key=>$spec)
        if (cms_presentation_has($profiles?$spec['view']:$key,$capability)) $keys[]=$key;
    return $keys;
}
function cms_presentation_sql_keys(array $keys): string {
    foreach($keys as $key) if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$key))
        throw new LogicException('Invalid catalog identity.');
    return $keys?implode(',',array_map(static fn($key)=>"'".$key."'",$keys)):'NULL';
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
require_once __DIR__.'/presentation-module-functions.php';
