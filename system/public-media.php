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

// Resolve authored links through the normal media endpoint; never translate
// a remote host into a local file or grant access from presentation alone.
require_once __DIR__.'/publication-links.php';
function sps_site_file_url($value): string {
    if (!is_string($value)) return '';
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (str_starts_with($value,'files/')) $value='/'.$value;
    if (str_starts_with($value,'/files/')) {
        require_once __DIR__.'/storage/media-access.php';
        $relative=sps_media_ref_path($value);
        if ($relative==='') return '';
        try {
            $relative=sps_media_alias_target(DR,$relative);
            $file=sps_data_path('media/'.$relative);
            if (!is_file($file)||realpath($file)!==$file) return '';
            return cms_media_url($relative);
        } catch(Throwable $e) {return '';}
    }
    return sps_publication_external_url($value);
}
