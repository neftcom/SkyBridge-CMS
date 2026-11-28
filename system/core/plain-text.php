<?php
function cms_plain_text($value,int $maxBytes,bool $allowEmpty=false): string {
    if (!is_string($value) || strlen($value)>$maxBytes || !preg_match('//u',$value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))
        throw new InvalidArgumentException('Invalid text.');
    $value=trim($value);
    if (!$allowEmpty && $value==='') throw new InvalidArgumentException('Text is required.');
    return $value;
}
