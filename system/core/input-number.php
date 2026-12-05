<?php
function cms_input_integer($value,int $min=0,?int $max=null,string $error='Invalid numeric field.'): int {
    $options=['min_range'=>$min];if ($max!==null) $options['max_range']=$max;
    $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>$options]);
    if ($n===false) throw new InvalidArgumentException($error);
    return $n;
}
