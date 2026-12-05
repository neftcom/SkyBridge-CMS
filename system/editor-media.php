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
    cms_media_admin_write(static function(PDO $db)use($scope){
        foreach([['','editor'],['editor',$scope]] as [$parent,$name]) {
            $relative=$parent===''?$name:$parent.'/'.$name;
            $row=cms_media_record_by_path($db,$relative);
            if (!$row) cms_media_record_folder_inside($db,$parent,$name);
            elseif ($row['kind']!=='folder') throw new DomainException('Media folder unavailable.');
        }
    });
    return $root.'/editor/'.$scope;
}
// Deduplication only inside an editor scope. The original is never overwritten.
function sps_editor_media_existing(string $path,string $digest): bool {
    $row=cms_media_admin_node($path);if (!$row) return false;
    if ($row['kind']!=='file'||!hash_equals($digest,(string)$row['sha256'])) throw new RuntimeException(cms_mt('site-editor','media_content_conflict'));
    return true;
}
