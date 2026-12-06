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
    return match($type) {'string'=>is_string($value),'integer'=>is_int($value),'array'=>is_array($value),
        'positive'=>is_int($value)&&$value>0,'boolean'=>is_bool($value),'flag'=>$value===0||$value===1,'nullable_array'=>$value===null||is_array($value),
        'nullable_string'=>$value===null||is_string($value),'nullable_integer'=>$value===null||is_int($value),
        'nullable_boolean'=>$value===null||is_bool($value),default=>false};
}
