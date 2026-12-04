<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-upload.php';
function sps_editor_media_scope($scope): bool {
    return is_string($scope) && $scope==='page';
}
function sps_editor_media_name(string $digest,string $ext): string {
    if (!preg_match('/^[a-f0-9]{64}$/D',$digest) || !in_array($ext,['jpg','png','webp','gif','pdf','txt','zip'],true))
        throw new InvalidArgumentException(cms_mt('site-editor','media_params_invalid'));
    return 'asset_'.$digest.'.'.$ext;
}
// Derive the extension from inspected bytes. Never use a supplied name as a path.
function sps_editor_media_type(string $path,string $kind): ?array {
    if (!in_array($kind,['image','file'],true)) return null;
    $type=sps_media_inspect($path);
    return $type!==null&&($kind==='file'||str_starts_with($type['mime'],'image/'))?$type:null;
}
function sps_editor_media_directory(string $scope): string {
    if (!sps_editor_media_scope($scope)) throw new InvalidArgumentException(cms_mt('site-editor','media_scope_unknown'));
    $root=sps_media_root();
    if (!is_dir($root) || realpath($root)!==$root) throw new RuntimeException(cms_mt('site-editor','media_storage_unavailable'));
    foreach (['editor','editor/'.$scope] as $part) {
        $path=cms_media_location($part,null,'media-admin');
        if (!cms_file_disk_directory($path)) {
            try {cms_file_disk_create_directory($path,0755);}
            catch(RuntimeException $e) {if (!cms_file_disk_directory($path)) throw new RuntimeException(cms_mt('site-editor','media_directory_failed'),0,$e);}
        }
        if (realpath($path)!==$path || !sps_media_upload_directory($path)) throw new RuntimeException(cms_mt('site-editor','media_directory_unavailable'));
    }
    return $path;
}
// Deduplication only inside an editor scope. The original is never overwritten.
function sps_editor_media_existing(string $path,string $digest): bool {
    if (is_link($path)) throw new RuntimeException(cms_mt('site-editor','media_link_invalid'));
    if (!file_exists($path)) return false;
    if (cms_file_regular_stat($path)===null || !hash_equals($digest,cms_file_measure_regular($path)['sha256']))
        throw new RuntimeException(cms_mt('site-editor','media_content_conflict'));
    return true;
}
