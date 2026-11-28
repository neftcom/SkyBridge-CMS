<?php
// The display layout is independent of selection, storage and permission.
function cms_content_layout_modes(): array {
    return ['pages'=>'pages','horizontal'=>'content_scroll_horizontal','vertical'=>'content_scroll_vertical'];
}
function cms_content_layout_widths(): array {
    return ['compact'=>'content_width_compact','normal'=>'content_width_normal','wide'=>'content_width_wide'];
}
function cms_content_layout_order($value,?array $known=null): string {
    if (!is_string($value)||!preg_match('//u',$value)) throw new InvalidArgumentException('Invalid display fields.');
    $value=trim($value);
    if ($value==='*'||$value==='-') return $value;
    if ($value==='') return '-';
    $keys=[];
    foreach(preg_split('/[\s,]+/u',$value,-1,PREG_SPLIT_NO_EMPTY) as $key) {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$key)||isset($keys[$key])||($known!==null&&!isset($known[$key])))
            throw new InvalidArgumentException('Unknown or duplicate display field: '.$key);
        $keys[$key]=true;
    }
    return $keys?implode("\n",array_keys($keys)):'-';
}
// Filter only the already authorized field map; never manufacture a field.
function cms_content_layout_select(array $fields,string $order): array {
    $order=cms_content_layout_order($order);
    if ($order==='*') return $fields;
    if ($order==='-') return [];
    $out=[];
    foreach(explode("\n",$order) as $key) if (isset($fields[$key])) $out[$key]=$fields[$key];
    return $out;
}
function cms_content_layout_config(array $config,?array $known=null): array {
    $navigation=$config['navigation']??'pages';$width=$config['card_width']??'normal';
    if (!is_string($navigation)||!isset(cms_content_layout_modes()[$navigation])||!is_string($width)||!isset(cms_content_layout_widths()[$width]))
        throw new InvalidArgumentException('Invalid navigation or card width.');
    $out=['navigation'=>$navigation,'card_width'=>$width,
        'preview_fields'=>cms_content_layout_order($config['preview_fields']??'*',$known),
        'detail_fields'=>cms_content_layout_order($config['detail_fields']??'*',$known)];
    foreach(['show_summary','show_type','show_date','show_author'] as $key) {
        $v=$config[$key]??'auto';
        if (!in_array($v,['auto','0','1',0,1],true)) throw new InvalidArgumentException('Invalid display setting.');
        $out[$key]=(string)$v;
    }
    return $out;
}
function cms_content_layout_flag(array $config,string $key,bool $default): bool {
    $value=$config[$key]??'auto';
    return $value==='auto'?$default:$value==='1';
}
