<?php
// Normalize a stored HTTP(S) URL for rendering without changing its target,
// escaping it exactly once at the HTML boundary. Preserve existing %HH escapes.
function sps_publication_external_url($value): string {
    if (!is_string($value)) return '';
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($url==='' || !preg_match('//u',$url) || preg_match('~[\x00-\x1f\x7f\\\\<>"\x27]~',$url)) return '';
    $parts=parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''),['http','https'],true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || preg_match('/[^\x21-\x7e]/',$parts['host'])) return '';
    $url=preg_replace_callback('/[^\x21-\x7e]+/',static fn($m)=>rawurlencode($m[0]),$url);
    return filter_var($url,FILTER_VALIDATE_URL)?$url:'';
}
