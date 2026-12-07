<?php
// Shared value validation for catalogue review and runtime dispatch.
function cms_core_api_type(mixed $value,string|array $type): bool {
    if (is_array($type)) {
        if (array_keys($type)===['$list']) {
            if (!is_array($value)||!array_is_list($value)) return false;
            foreach($value as $item) if (!cms_core_api_type($item,$type['$list'])) return false;
            return true;
        }
        if (!is_array($value)||array_diff_key($value,$type)||array_diff_key($type,$value)) return false;
        foreach($type as $key=>$field) if (!cms_core_api_type($value[$key],$field)) return false;
        return true;
    }
    if($type==='record_rows') return cms_core_api_record_rows($value);
    return match($type) {'string'=>is_string($value),'integer'=>is_int($value),'array'=>is_array($value),
        'positive'=>is_int($value)&&$value>0,'boolean'=>is_bool($value),'flag'=>$value===0||$value===1,'nullable_array'=>$value===null||is_array($value),
        'nullable_string'=>$value===null||is_string($value),'nullable_integer'=>$value===null||is_int($value),
        'nullable_boolean'=>$value===null||is_bool($value),default=>false};
}

// A bounded top-level record-list projection. Nested values remain inert
// and are never interpreted as fields or executable expressions.
function cms_core_api_record_rows(mixed $value): bool {
    if(!is_array($value)||!array_is_list($value)||count($value)>2048) return false;
    foreach($value as $row) {
        if(!is_array($row)||array_is_list($row)||count($row)>256) return false;
        foreach(array_keys($row) as $key) if(!is_string($key)) return false;
    }
    return true;
}
function cms_core_api_binding_compatible(string|array $source,string|array $target): bool {
    if($source===$target) return true;
    if(in_array($source,['integer','positive','flag'],true)&&in_array($target,['integer','positive','flag'],true))
        return true;
    // The explicitly declared projection target checks actual rows again.
    // Do not widen unrelated array targets or allow a scalar/nullable list.
    if($target!=='record_rows') return false;
    if($source==='array') return true;
    return is_array($source)&&array_keys($source)===['$list']&&
        is_array($source['$list'])&&!array_is_list($source['$list'])&&
        !array_key_exists('$list',$source['$list']);
}
