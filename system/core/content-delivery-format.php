<?php
function cms_delivery_source_id($value): string {
    if (!is_string($value)||($value!=='pages'&&!preg_match('/^block-[1-9][0-9]*$/D',$value)))
        throw new InvalidArgumentException('Invalid distribution source.');
    if ($value!=='pages'&&filter_var(substr($value,6),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)
        throw new InvalidArgumentException('Invalid distribution source.');
    return $value;
}
function cms_delivery_text(string $title,string $summary,string $url): string {
    // Limit only the external message projection; the content record is unchanged.
    if (!preg_match('//u',$title)||!preg_match('//u',$summary)||$url===''||!str_starts_with($url,'https://')||preg_match('/[\x00-\x20\x7f]/',$url))
        throw new InvalidArgumentException('Invalid distribution message.');
    $plain=static fn($s)=>trim(preg_replace('/[\s\x00-\x1f\x7f]+/u',' ',$s)??'');
    preg_match('/^.{0,240}/us',$plain($title),$t);
    preg_match('/^.{0,600}/us',$plain($summary),$s);
    return $t[0].($s[0]!==''?"\n\n".$s[0]:'')."\n\n".$url;
}
