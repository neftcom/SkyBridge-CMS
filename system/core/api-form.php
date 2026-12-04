<?php
require_once __DIR__.'/api.php';

// Browser encoding is shared; domain forms supply allowed operations, identities,
// optional unchecked booleans and any semantic field projection. Never use a
// posted operation name to select arbitrary core code.
function cms_api_form_positive($value): int {
    if (!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value)||
        ($value=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)
        throw new InvalidArgumentException('Invalid positive form value.');
    return $value;
}
function cms_api_form_id($value,bool $empty=false): string {
    if (!is_string($value)||(!($empty&&$value==='')&&!preg_match('/^[0-9a-f]{32}$/D',$value)))
        throw new InvalidArgumentException('Invalid resource identity.');
    return $value;
}
function cms_api_form_boolean($value,bool $unchecked=false): bool {
    if ($value===null&&$unchecked) return false;
    if (!in_array($value,['0','1'],true)) throw new InvalidArgumentException('Invalid boolean form value.');
    return $value==='1';
}
function cms_api_form_value($value,string|array $type,bool $unchecked=false): mixed {
    if ($type==='positive') return cms_api_form_positive($value);
    if ($type==='boolean') return cms_api_form_boolean($value,$unchecked);
    if (is_array($type)&&array_keys($type)===['$list']) {
        $value??=[];
        if (!is_array($value)||!array_is_list($value)) throw new InvalidArgumentException('Invalid list form value.');
        return array_map(static fn($v)=>cms_api_form_value($v,$type['$list']),$value);
    }
    if ($type==='string'&&is_string($value)) return $value;
    throw new InvalidArgumentException('Invalid or unsupported form value.');
}
function cms_api_form_contract(array $post,string $action,array $operations): array {
    $op=$post['operation']??null;
    if (($post['act']??null)!==$action||($post['complete']??null)!=='1'||!is_string($op)||!in_array($op,$operations,true))
        throw new InvalidArgumentException('Invalid or incomplete form.');
    $def=cms_core_builtin_api_definitions()[$op]??null;
    if (!$def||$def['access']!=='account'||$def['effect']!=='write'||($def['transport']??null)!=='browser_post')
        throw new LogicException('Invalid form operation contract.');
    return ['operation'=>$op,'fields'=>$def['fields']];
}
function cms_api_form_fields(array $post,array $fields,array $extra=[],bool $confirm=false): void {
    $allowed=array_flip(['act','operation','csrf','complete',...$extra])+$fields;
    if ($confirm) {
        $allowed['confirm']=true;
        if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirmation required.');
    }
    if (array_diff_key($post,$allowed)) throw new InvalidArgumentException('Unexpected form field.');
}
