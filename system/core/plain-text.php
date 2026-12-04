<?php
function cms_plain_text($value,int $maxBytes,bool $allowEmpty=false): string {
    if (!is_string($value) || strlen($value)>$maxBytes || !preg_match('//u',$value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))
        throw new InvalidArgumentException('Invalid text.');
    $value=trim($value);
    if (!$allowEmpty && $value==='') throw new InvalidArgumentException('Text is required.');
    return $value;
}

// Format-neutral extraction for feeds, selections and authorized text APIs.
function cms_html_plain_text(string $html): string {
    $html=preg_replace('~<!--.*?-->|<(script|style|template|iframe|object|noscript)\b[^>]*>.*?</\1\s*>~is','',$html);
    if ($html===null) throw new RuntimeException('Invalid HTML body.');
    $html=preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|h[1-6]|tr|table|blockquote|pre|figcaption|section|article|dd|dt))\s*>~i',"\n",$html);
    if ($html===null) throw new RuntimeException('Invalid HTML body.');
    $html=preg_replace('~</(?:td|th)\s*>~i',"\t",$html);
    if ($html===null) throw new RuntimeException('Invalid HTML body.');
    $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $text=str_replace(["\r\n","\r"],"\n",$text);
    $text=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$text);
    if ($text===null) throw new RuntimeException('Invalid UTF-8 in HTML text.');
    return trim(preg_replace('/\n[ \t]*\n(?:[ \t]*\n)*/u',"\n\n",$text)??$text);
}
