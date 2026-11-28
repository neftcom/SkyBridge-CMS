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
function cms_material_category_keys($input): array {
    if (!is_array($input)||!array_is_list($input)) throw new InvalidArgumentException('Invalid category selection.');
    $keys=[];foreach($input as $key) $keys[cms_material_category_key($key)]=true;
    $keys=array_keys($keys);sort($keys,SORT_STRING);return $keys;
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
