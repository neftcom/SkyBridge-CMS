<?php
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/media-upload.php';
require_once __DIR__.'/storage/media-aliases.php';

// Resolve a picker URL to an existing file in the public media directory.
function sps_public_media_file($url,$extensions,$checkType=false) {
    if (!is_string($url) || !str_starts_with($url,'/files/')) return '';
    $path=rawurldecode($url);
    if (!sps_media_listable($path) || str_contains($path,'//')) return '';
    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
    if (!in_array($ext,$extensions,true)) return '';
    try {$relative=sps_media_alias_target(DR,substr($path,7));$file=sps_data_path('media/'.$relative);$path='/files/'.$relative;}
    catch (Throwable $e) {return '';}
    if (realpath($file)!==$file || !is_file($file) || ($checkType && !sps_media_type_matches($ext,$file))) return '';
    return implode('/',array_map('rawurlencode',explode('/',$path)));
}
