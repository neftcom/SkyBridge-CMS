<?php
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/media-upload.php';

// Resolve a picker URL to an existing file in the public media directory.
function sps_public_media_file($url,$extensions,$checkType=false) {
    try {
        $relative=cms_file_url_relative($url,'/files/','media-public');
        // Picker remains a managed-library operation, not a public ACL.
        // Check the exact same version that was resolved, once.
        $site=defined('DR')?DR:__DIR__.'/..';$site=realpath($site)?:throw new RuntimeException('Site unavailable.');
        return cms_media_snapshot($site,static function(PDO $db) use($site,$relative,$extensions,$checkType): string {
            $file=cms_media_record_by_address($db,$relative);
            $ext=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
            if ($file===null||!in_array($ext,$extensions,true)) return '';
            if ($checkType&&!cms_media_with_projection($db,$file,$site,static fn(string $path)=>sps_media_type_matches($ext,$path))) return '';
            return cms_media_url($relative);
        })??'';
    } catch(Throwable $e) {return '';}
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
            $file=cms_media_public_node($relative);
            if ($file===null) return '';
            return cms_media_url($relative);
        } catch(Throwable $e) {return '';}
    }
    return sps_publication_external_url($value);
}
