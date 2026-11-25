<?php
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/media-upload.php';

// Resolve a picker URL to an existing file in the public media directory.
function sps_public_media_file($url,$extensions,$checkType=false) {
    if (!is_string($url) || !str_starts_with($url,'/files/')) return '';
    $path=rawurldecode($url);
    if (!sps_media_listable($path) || str_contains($path,'//')) return '';
    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
    if (!in_array($ext,$extensions,true)) return '';
    $file=sps_media_root().substr($path,strlen('/files'));
    if (realpath($file)!==$file || !is_file($file) || ($checkType && !sps_media_type_matches($ext,$file))) return '';
    return implode('/',array_map('rawurlencode',explode('/',$path)));
}
