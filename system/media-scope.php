<?php
require_once __DIR__.'/storage/paths.php';
function sps_media_denied() { http_response_code(403); exit('Недопустимый путь или операция.'); }
function sps_media_path($value,$allowRoot=true) {
    $root=sps_media_root();
    if (!is_string($value)) sps_media_denied();
    // Preserve old admin forms without depending on a physical files/ directory.
    if (preg_match('~^\.\./files(?:/(.*))?$~D',$value,$m)) $value=$root.(isset($m[1])?'/'.$m[1]:'');
    elseif (preg_match('~^\.\./data/media(?:/(.*))?$~D',$value,$m)) $value=$root.(isset($m[1])?'/'.$m[1]:'');
    if ($value!==$root && !str_starts_with($value,$root.'/')) sps_media_denied();
    $relative=substr($value,strlen($root));
    if (!$allowRoot && $relative==='') sps_media_denied();
    if (!sps_media_listable($relative) || str_contains($relative,'//')) sps_media_denied();
    $path=realpath($value);
    if (!$path || $path!==$value || !is_dir($root) || is_link($value)) sps_media_denied();
    return '../data/media'.$relative;
}
function sps_media_listable($relative) {
    return !preg_match('~/(?:\.|[^/]*[\x00-\x1f\x7f<>"\x27&\\\\?#%])~',$relative);
}
function sps_media_name($name,$folder) {
    $pattern=$folder ? '/^[\pL\pN _()-]+$/uD' : '/^[\pL\pN _()-]+\.(pdf|png|webp|jpe?g|gif|zip|txt)$/iuD';
    if (!is_string($name) || !preg_match($pattern,$name)) sps_media_denied();
}
