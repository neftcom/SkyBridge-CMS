<?php
require_once __DIR__.'/plain-text.php';

function cms_material_category_key($key): string {
    if (!is_string($key)||!preg_match('/^k-[a-f0-9]{32}$/D',$key))
        throw new InvalidArgumentException('Invalid category key.');
    return $key;
}
function cms_material_field_key($key): string {
    if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$key))
        throw new InvalidArgumentException('Invalid field key.');
    return $key;
}
function cms_material_field_types(): array {return ['text','textarea','number','date','boolean','url','email'];}
function cms_material_value(string $type,$input): string {
    if (!in_array($type,cms_material_field_types(),true)) throw new InvalidArgumentException('Unknown field type.');
    $v=cms_plain_text($input,$type==='textarea'?262144:16384,true);
    if ($v==='') return '';
    switch ($type) {
        case 'text': case 'textarea': return $v;
        case 'number':
            if (!preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/D',$v)) throw new InvalidArgumentException('Invalid decimal number.');
            // Canonical decimal text avoids binary floating-point rounding,
            // including equality filters on large integers.
            if (str_contains($v,'.')) $v=rtrim(rtrim($v,'0'),'.');
            return $v==='-0'?'0':$v;
        case 'date':
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
                throw new InvalidArgumentException('Invalid date.');
            return $v;
        case 'boolean':
            if (!in_array($v,['0','1'],true)) throw new InvalidArgumentException('Invalid boolean.');
            return $v;
        case 'email':
            if (!filter_var($v,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email.');
            return $v;
        case 'url':
            $u=parse_url($v);
            if (!$u||!in_array(strtolower($u['scheme']??''),['http','https'],true)||empty($u['host'])||
                isset($u['user'])||isset($u['pass'])||!filter_var($v,FILTER_VALIDATE_URL))
                throw new InvalidArgumentException('Invalid URL.');
            return $v;
    }
    throw new LogicException('Unreachable field type.');
}
// One canonical selection and sparse value-map validator for material types,
// including independently owned records. The caller supplies its authorized fields.
function cms_material_keys($input,callable $validate,bool $ordered=true): array {
    if (!is_array($input)||!array_is_list($input)) throw new InvalidArgumentException('Invalid material selection.');
    $keys=[];foreach($input as $key) $keys[$validate($key)]=true;
    $keys=array_keys($keys);if ($ordered) sort($keys,SORT_STRING);return $keys;
}
function cms_material_category_keys($input): array {return cms_material_keys($input,'cms_material_category_key');}
function cms_material_value_map(array $fields,$input,bool $required=false,bool $complete=true,?callable $normalize=null): array {
    if (!is_array($input)||array_diff_key($input,$fields)||($complete&&array_diff_key($fields,$input)))
        throw new InvalidArgumentException('Incomplete material fields.');
    $normalize??='cms_material_value';$values=[];
    foreach($fields as $key=>$f) {
        $value=$normalize($f['field_type'],array_key_exists($key,$input)?$input[$key]:'');
        if ($value!=='') $values[$key]=$value;
        elseif ($required&&!empty($f['required'])) throw new InvalidArgumentException('Missing required field: '.$key);
    }
    return $values;
}
function cms_material_metadata_normalize($input): array {
    if (!is_array($input)||array_diff(array_keys($input),['categories','values'])||
        !array_key_exists('categories',$input)||!is_array($input['values']??null))
        throw new InvalidArgumentException('Invalid material metadata.');
    $values=[];
    foreach($input['values'] as $key=>$v) {
        $key=cms_material_field_key($key);$v=cms_plain_text($v,262144,true);
        if ($v!=='') $values[$key]=$v;
    }
    ksort($values,SORT_STRING);
    return ['categories'=>cms_material_category_keys($input['categories']),'values'=>$values];
}
// Pure hierarchy validation. Walk ancestors iteratively, no arbitrary depth.
function cms_material_parent_valid(array $parents,string $key,?string $parent): void {
    $seen=[$key=>true];
    while($parent!==null) {
        if (isset($seen[$parent])||!array_key_exists($parent,$parents))
            throw new InvalidArgumentException('Invalid or cyclic category parent.');
        $seen[$parent]=true;$parent=$parents[$parent];
    }
}
