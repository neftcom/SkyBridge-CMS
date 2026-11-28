<?php
// Owner preview URL, independent of any content type or theme.
function cms_admin_media_url($value): string {
    if (!is_string($value)) return '';
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($url===''||preg_match('~[\x00-\x20\x7f<>"\\\\]~',$url)||str_starts_with($url,'//')) return '';
    if (str_starts_with($url,'/files/')) return $url; // the protected preview controller checks access
    $u=parse_url($url);
    return is_array($u)&&in_array(strtolower($u['scheme']??''),['http','https'],true)&&!empty($u['host'])&&!isset($u['user'])&&!isset($u['pass'])?$url:'';
}
