<?php
// SPDX-License-Identifier: MIT
// Only deployment-declared, non-secret scalar settings. No arbitrary JSON,
// storage address, handler, URL, credential, policy grant or executable code.
function cms_component_settings_value(array $field,$value): mixed {
    $ok=match($field['type']??null) {
        'boolean'=>is_bool($value),
        'integer'=>is_int($value)&&$value>=$field['min']&&$value<=$field['max'],
        'enum'=>is_string($value)&&in_array($value,$field['values'],true),
        default=>false
    };
    if(!$ok) throw new InvalidArgumentException('Invalid typed component setting.');
    return $value;
}
function cms_component_settings_contract($spec): array {
    if(!is_array($spec)||count($spec)!==2||!is_int($spec['version']??null)||$spec['version']<1||
        !is_array($spec['fields']??null)||!$spec['fields']) throw new InvalidArgumentException('Invalid component settings contract.');
    foreach($spec['fields'] as $name=>$field) {
        if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||!is_array($field)||!array_key_exists('default',$field))
            throw new InvalidArgumentException('Invalid component setting field.');
        $type=$field['type']??null;
        $keys=match($type) {'boolean'=>['type','default'],'integer'=>['type','default','min','max'],'enum'=>['type','default','values'],default=>[]};
        if(!$keys||array_diff(array_keys($field),$keys)||array_diff($keys,array_keys($field))) throw new InvalidArgumentException('Invalid component field shape.');
        if($type==='integer'&&(!is_int($field['min'])||!is_int($field['max'])||$field['min']>$field['max']))
            throw new InvalidArgumentException('Invalid component integer range.');
        if($type==='enum') {
            if(!is_array($field['values'])||!array_is_list($field['values'])||!$field['values']) throw new InvalidArgumentException('Invalid component enum.');
            $seen=[];
            foreach($field['values'] as $value) {
                if(!is_string($value)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}$/D',$value)||isset($seen[$value]))
                    throw new InvalidArgumentException('Invalid component enum member.');
                $seen[$value]=true;
            }
        }
        cms_component_settings_value($field,$field['default']);
    }
    ksort($spec['fields'],SORT_STRING);
    return $spec;
}
function cms_component_settings_values(array $contract,$values,bool $complete=false): array {
    if(!is_array($values)||array_diff_key($values,$contract['fields'])||
        ($complete&&array_diff_key($contract['fields'],$values))) throw new InvalidArgumentException('Unknown or incomplete component settings.');
    foreach($values as $name=>$value) cms_component_settings_value($contract['fields'][$name],$value);
    ksort($values,SORT_STRING);return $values;
}
function cms_component_settings_defaults(array $contract): array {
    return array_map(static fn(array $f)=>$f['default'],$contract['fields']);
}
function cms_component_settings_recipe($recipe,array $contracts): array {
    if(!is_array($recipe)) throw new InvalidArgumentException('Invalid component settings recipe.');
    $out=[];
    foreach($recipe as $target=>$entry) {
        $spec=$contracts[$target]??null;
        if(!is_string($target)||!$spec||!is_array($entry)||count($entry)!==2||
            ($entry['version']??null)!==$spec['version']||!is_array($entry['values']??null)||!$entry['values'])
            throw new InvalidArgumentException('Unselected or incompatible component settings: '.(string)$target);
        $out[$target]=['version'=>$spec['version'],'values'=>cms_component_settings_values($spec,$entry['values'])];
    }
    ksort($out,SORT_STRING);return $out;
}
