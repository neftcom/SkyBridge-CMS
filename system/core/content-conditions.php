<?php
require_once __DIR__.'/material-value.php';
require_once __DIR__.'/content-choices.php';

// Numeric keys sort by sign, integer length, integer digits and fraction.
// The negative branch reverses magnitude and uses a high terminator so
// prefixes (e.g. -1 and -1.01) order correctly, without float conversion.
function cms_content_order_key(string $kind,string $value): ?string {
    if ($kind==='date') return cms_material_value('date',$value);
    if ($kind!=='number') return null;
    $value=cms_material_value('number',$value);
    if ($value==='') throw new InvalidArgumentException('Empty ordered value.');
    $negative=str_starts_with($value,'-');
    [$whole,$fraction]=array_pad(explode('.',ltrim($value,'-'),2),2,'');
    $m=str_pad((string)strlen($whole),5,'0',STR_PAD_LEFT).$whole.'.'.$fraction;
    return $negative?'0'.strtr($m,'0123456789','9876543210').':':'1'.$m;
}
function cms_content_conditions(string $raw): array {
    $raw=cms_plain_text($raw,262144,true);$out=[];
    foreach(preg_split('/\R/u',$raw,-1,PREG_SPLIT_NO_EMPTY) as $line) {
        if (trim($line)==='') continue;
        if (!preg_match('/^\s*(@p-[a-f0-9]{32}|[a-z][a-z0-9_-]{0,62})\s*(>=|<=|=|>|<|~)\s*(.*?)\s*$/uD',$line,$m))
            throw new InvalidArgumentException('Invalid field condition.');
        $value=cms_plain_text($m[3],16384);
        $condition=['field'=>$m[1],'op'=>$m[2],'value'=>$value];
        $out[json_encode($condition,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]=$condition;
    }
    ksort($out,SORT_STRING);
    return array_values($out);
}
function cms_content_condition_text(array $conditions): string {
    return implode("\n",array_map(static fn($c)=>$c['field'].$c['op'].$c['value'],$conditions));
}
// Creation forms always bind a concrete type. A shared selector can be
// resolved to its local field without copying values or permissions.
function cms_content_condition_local(array $c,array $fields): array {
    if (!str_starts_with($c['field'],'@')) return $c;
    foreach($fields as $key=>$f) if ('@'.($f['parameter_key']??'')===$c['field']) {
        $c['field']=$key;return $c;
    }
    throw new InvalidArgumentException('Parameter not assigned to this type.');
}
function cms_content_condition_normalize(array $c,array $fields,bool $public=true): array {
    $f=$fields[$c['field']]??null;
    if (!$f||(int)$f['archived']||($public&&(!(int)$f['public']||!(int)$f['searchable'])))
        throw new InvalidArgumentException('Filter field unavailable.');
    $kind=$f['field_type'];$op=$c['op'];
    if (!in_array($op,['=','>','>=','<','<=','~'],true)||
        ($op==='~'&&!in_array($kind,['text','textarea'],true))||
        (!in_array($op,['=','~'],true)&&!in_array($kind,['date','number'],true))||
        in_array($kind,['file','image','reference','references'],true))
        throw new InvalidArgumentException('Operator unavailable for field type.');
    if (cms_content_choice_type($kind)) {
        if ($op!=='='||!isset($f['options'][cms_material_field_key($c['value'])])) throw new InvalidArgumentException('Unknown choice option.');
    } else $c['value']=cms_material_value($kind,$c['value']);
    if ($c['value']===''||preg_match('/\R/u',$c['value'])) throw new InvalidArgumentException('Empty or multiline filter.');
    return $c;
}
function cms_content_condition_match(array $c,string $kind,string $value): bool {
    if ($value==='') return false;
    if ($c['op']==='=') return cms_content_choice_type($kind)?in_array($c['value'],cms_content_choice_ids($kind,$value),true):$value===$c['value'];
    if ($c['op']==='~') return str_contains($value,$c['value']);
    $cmp=strcmp(cms_content_order_key($kind,$value),cms_content_order_key($kind,$c['value']));
    return match($c['op']) {'>'=>$cmp>0,'>='=>$cmp>=0,'<'=>$cmp<0,'<='=>$cmp<=0,default=>false};
}
