<?php
require_once __DIR__.'/presentation-functions.php';
// The display layout is independent of selection, storage and permission.
function cms_content_layout_modes(): array {
    return ['pages'=>'pages','horizontal'=>'content_scroll_horizontal','vertical'=>'content_scroll_vertical'];
}
function cms_content_layout_widths(): array {
    return ['compact'=>'content_width_compact','normal'=>'content_width_normal','wide'=>'content_width_wide'];
}
// The same catalogue supplies layout controls, runtime and template help.
// auto preserves the standard presentation; off never grants new permissions.
function cms_content_output_functions(): array {return cms_presentation_catalog()['output'];}
function cms_content_output_enabled(array $layout,string $mode,string $function,?array $policy=null): bool {
    $spec=cms_content_output_functions()[$function]??throw new InvalidArgumentException('Unknown output function.');
    return $spec[0]===null||cms_content_layout_flag($layout,$spec[0],cms_presentation_default($spec[4],$mode),$policy);
}
// Resolve public author operations from the same layout policy as presentation.
// A trusted selection-only caller uses the ordinary collection defaults.
function cms_content_author_action_available(array $config,string $action,?array $policy=null): bool {
    $mode=$config['view']??'list';
    if (!is_string($mode)||!isset(cms_presentation_catalog()['collections'][$mode])) return false;
    return match($action) {
        'content_submit'=>($config['accept_entries']??0)===1&&empty($config['entry'])&&cms_content_output_enabled($config,$mode,'submission',$policy),
        'content_comment'=>cms_content_output_enabled($config,$mode,'discussion',$policy),
        default=>false
    };
}
function cms_content_output_context(string $function,bool $detail): bool {
    $scope=cms_content_output_functions()[$function][2]??null;
    return $scope==='both'||$scope===($detail?'detail':'collection');
}
function cms_content_field_flags(): array {
    $out=[];
    foreach(cms_presentation_catalog()['fields'] as $spec) if ($spec[1]!==null) $out[$spec[1]]=$spec[0];
    return $out;
}
// All presentation enum values are deployment-owned, never user CSS or HTML.
function cms_content_layout_enums(): array {
    return [
        'navigation'=>['pages','content_navigation',cms_content_layout_modes()],
        'card_width'=>['normal','content_card_width',cms_content_layout_widths()],
        'image_position'=>['top','content_image_position',['top'=>'content_image_top','left'=>'content_image_left','right'=>'content_image_right','none'=>'content_image_inline']],
        'grid_columns'=>['auto','content_grid_columns',['auto'=>'content_auto','1'=>'content_columns_1','2'=>'content_columns_2','3'=>'content_columns_3','4'=>'content_columns_4']],
        'scroll_height'=>['normal','content_scroll_height',['compact'=>'content_width_compact','normal'=>'content_width_normal','wide'=>'content_height_tall']],
        'field_labels'=>['show','content_field_labels',['show'=>'yes','hide'=>'no']],
        ...array_combine(array_column(array_filter(cms_content_output_functions(),static fn($f)=>$f[0]!==null),0),
            array_map(static fn($f)=>['auto',$f[1],['auto'=>'content_auto','0'=>'no','1'=>'yes']],array_values(array_filter(cms_content_output_functions(),static fn($f)=>$f[0]!==null))))
    ];
}
function cms_content_layout_order($value,?array $known=null): string {
    if (!is_string($value)||!preg_match('//u',$value)) throw new InvalidArgumentException('Invalid display fields.');
    $value=trim($value);
    if ($value==='*'||$value==='-') return $value;
    if ($value==='') return '-';
    $keys=[];
    foreach(preg_split('/[\s,]+/u',$value,-1,PREG_SPLIT_NO_EMPTY) as $key) {
        if (!preg_match('/^(?:[a-z][a-z0-9_-]{0,62}|@p-[a-f0-9]{32})$/D',$key)||isset($keys[$key])||($known!==null&&!isset($known[$key])))
            throw new InvalidArgumentException('Unknown or duplicate display field: '.$key);
        $keys[$key]=true;
    }
    return $keys?implode("\n",array_keys($keys)):'-';
}
// An explicit shared selector resolves only within the already authorized map.
function cms_content_layout_index(array $fields): array {
    $out=array_combine(array_keys($fields),array_keys($fields));
    foreach($fields as $id=>$field) {
        if (isset($field['parameter_key'])) $out['@'.$field['parameter_key']]??=$id;
        if (isset($field['field_key'])) $out[$field['field_key']]??=$id;
    }
    return $out;
}
// Filter only the already authorized field map; never manufacture a field.
function cms_content_layout_select(array $fields,string $order): array {
    $order=cms_content_layout_order($order);
    if ($order==='*') return $fields;
    if ($order==='-') return [];
    $out=[];$index=cms_content_layout_index($fields);$used=[];
    foreach(explode("\n",$order) as $key) if (isset($index[$key])) {
        $id=$index[$key];$identity=$fields[$id]['parameter_key']??$id;
        if (isset($used[$identity])) continue;
        $used[$identity]=true;$out[$key]=$fields[$id];
    }
    return $out;
}
function cms_content_layout_groups($value,?array $known=null): array {
    if (!is_string($value)||!preg_match('//u',$value)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))
        throw new InvalidArgumentException('Invalid display groups.');
    $out=[];$used=[];
    foreach(preg_split('/\R/u',$value,-1,PREG_SPLIT_NO_EMPTY) as $line) {
        if (trim($line)==='') continue;
        $parts=explode('|',$line);
        if (count($parts)!==2) throw new InvalidArgumentException('Use group title | field keys.');
        $title=trim($parts[0]);$order=cms_content_layout_order($parts[1],$known);
        if ($title===''||strlen($title)>4096||in_array($order,['*','-'],true)) throw new InvalidArgumentException('Invalid display group.');
        $keys=explode("\n",$order);
        foreach($keys as $key) {
            if (isset($used[$key])) throw new InvalidArgumentException('Field is already grouped.');
            $used[$key]=true;
        }
        $out[]=['title'=>$title,'keys'=>$keys];
    }
    return $out;
}
function cms_content_layout_group_text(array $groups): string {
    return implode("\n",array_map(static fn($g)=>$g['title'].' | '.implode(' ',$g['keys']),$groups));
}
function cms_content_layout_sections(array $fields,string $groups): array {
    $out=[];$index=cms_content_layout_index($fields);
    foreach(cms_content_layout_groups($groups) as $g) {
        $selected=[];
        foreach($g['keys'] as $key) if (isset($index[$key],$fields[$index[$key]])) {
            $id=$index[$key];$selected[$id]=$fields[$id];unset($fields[$id]);
        }
        if ($selected) $out[]=['title'=>$g['title'],'fields'=>$selected];
    }
    if ($fields) array_unshift($out,['title'=>'','fields'=>$fields]);
    return $out;
}
// A thumbnail is selected only from the authorized and projected map.
function cms_content_layout_thumbnail(array &$fields,string $key): string {
    $selected=cms_content_layout_index($fields)[$key]??null;
    foreach($fields as $id=>$field) if (($key==='*'||$id===$selected)&&($field['field_type']??null)==='image'&&is_string($field['href']??null)&&$field['href']!=='') {
        unset($fields[$id]);return $field['href'];
    }
    return '';
}
function cms_content_layout_config(array $config,?array $known=null): array {
    $out=[];
    foreach(cms_content_layout_enums() as $key=>[$default,$label,$choices]) {
        $v=$config[$key]??$default;
        if (!is_string($v)||!isset($choices[$v])) throw new InvalidArgumentException('Invalid layout setting: '.$key);
        $out[$key]=$v;
    }
    foreach(['preview_fields','detail_fields'] as $key) $out[$key]=cms_content_layout_order($config[$key]??'*',$known);
    foreach(['preview_groups','detail_groups'] as $key) $out[$key]=cms_content_layout_group_text(cms_content_layout_groups($config[$key]??'',$known));
    $image=cms_content_layout_order($config['image_field']??'*',$known);
    if (str_contains($image,"\n")||($known!==null&&isset($known[$image]['field_type'])&&$known[$image]['field_type']!=='image'))
        throw new InvalidArgumentException('Choose an image field.');
    $out['image_field']=$image;
    $date=cms_content_layout_order($config['date_field']??'*',$known);
    if (str_contains($date,"\n")||($known!==null&&is_array($known[$date]??null)&&($known[$date]['field_type']??null)!=='date'))
        throw new InvalidArgumentException('Choose a date field.');
    $out['date_field']=$date;
    foreach(array_keys(cms_content_field_flags()) as $key) {
        $v=$config[$key]??'auto';
        if (!in_array($v,['auto','0','1',0,1],true)) throw new InvalidArgumentException('Invalid display setting.');
        $out[$key]=(string)$v;
    }
    return $out;
}
// An agenda date can only come from the already authorized display projection.
// No fallback to a publication timestamp; an absent/hidden field is undated.
function cms_content_layout_date(array $fields,string $key): string {
    $selected=cms_content_layout_index($fields)[$key]??null;
    foreach($fields as $id=>$field) {
        if (($key!=='*'&&$selected!==$id)||($field['field_type']??null)!=='date') continue;
        $value=$field['value']??null;
        if (is_string($value)&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return $value;
    }
    return '';
}
function cms_content_layout_flag(array $config,string $key,bool $default,?array $policy=null): bool {
    $value=$config[$key]??'auto';
    return cms_function_effective($key,(string)$value,$default,$policy);
}

// Creation and restoration share the same deployment-owned defaults.
// A presentation preset must never modify identity, selection, ACL or feed delivery.
function cms_content_typical_output(string $mode): array {
    $views=cms_presentation_catalog()['collections'];
    if (!isset($views[$mode])) throw new InvalidArgumentException('Invalid content view.');
    return ['view'=>$mode,'size'=>20,'order'=>match($mode){'gallery'=>'position','forum'=>'activity',default=>'newest'},'sort_field'=>'',
        'comment_size'=>30,'show_fields'=>in_array('fields',$views[$mode][2],true)?1:0]+cms_content_layout_config([]);
}
function cms_content_typical_forms(bool $output,string $prefix='config',array $fields=[]): array {
    if (!$output) {
        $additional=[];$out=[];
        foreach(cms_content_input_editable_fields($fields) as $key=>$field)
            foreach(cms_content_input_default_field_modes() as $name=>$mode)
                $additional['input_fields['.$key.']['.$name.']']=$mode;
        foreach(['system'=>'content_author_input']+array_combine(cms_content_preset_keys(),array_map(static fn($key)=>'ctype_'.$key,cms_content_preset_keys())) as $preset=>$label) {
            $values=[];foreach(cms_content_input_modes(cms_content_typical_input($preset)) as $key=>$mode) $values['author_profile['.$key.']']=$mode;
            $out[$preset]=['label'=>cms_t($label),'values'=>$values+$additional];
        }
        return $out;
    }
    $out=[];
    foreach(cms_content_presets() as $key=>$mode) {
        $values=[];foreach(cms_content_typical_output($mode) as $name=>$value) $values[$prefix.'['.$name.']']=$value;
        $out[$mode]=['label'=>cms_t('ctype_'.$key),'values'=>$values];
    }
    return $out;
}

