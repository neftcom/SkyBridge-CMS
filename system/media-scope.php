<?php
function sps_media_denied() { http_response_code(403); exit('Недопустимый путь или операция.'); }
function sps_media_path($value,$allowRoot=true) {
    $root=realpath(DR.'/files');
    $path=is_string($value) ? realpath($value) : false;
    if (!$root || !$path || ($path!==$root && !str_starts_with($path,$root.DIRECTORY_SEPARATOR))
        || (!$allowRoot && $path===$root) || is_link($value)) sps_media_denied();
    $relative=substr($path,strlen($root));
    if (!sps_media_listable($relative)) sps_media_denied();
    return '../files'.$relative;
}
function sps_media_listable($relative) {
    return !preg_match('~/(?:\.|[^/]*[\x00-\x1f<>"\x27&\\\\?#%])~', $relative);
}
function sps_media_name($name,$folder) {
    $pattern=$folder ? '/^[\pL\pN _()-]+$/uD' : '/^[\pL\pN _()-]+\.(pdf|png|webp|jpe?g|gif|zip|txt)$/iuD';
    if (!is_string($name) || !preg_match($pattern,$name)) sps_media_denied();
}
