<?php
require_once dirname(__DIR__).'/storage/paths.php';
// A single deployment-wide policy. Modules cannot enable their own uploads.
function cms_file_policy(?array $saved=null): array {
    $saved ??= sps_storage_json_read(sps_module_data('file_manager').'/config.json',
        sps_storage_json_read(sps_module_data('file_manager').'/defaults.json',[]));
    $enabled=$saved['uploads_enabled'] ?? true;
    $limit=$saved['max_file_bytes'] ?? 268435456;
    if (!is_bool($enabled) || !is_int($limit) || $limit<1)
        throw new RuntimeException('Invalid file policy.');
    return ['uploads_enabled'=>$enabled,'max_file_bytes'=>$limit];
}
function cms_file_upload_allowed(string $actor,?array $policy=null): bool {
    $policy=cms_file_policy($policy);
    if (!$policy['uploads_enabled']) return false;
    if ($actor==='admin') return true;
    if ($actor!=='user') return false;
    require_once __DIR__.'/access.php';
    $user=$GLOBALS['User']??null;
    return cms_user_can($user,'files.private')&&cms_user_can($user,'files.upload')&&cms_access_quota(cms_db(),$user->id)>0;
}
class CmsUploadForbidden extends DomainException {}
function cms_file_require_upload(string $actor): void {
    if (!cms_file_upload_allowed($actor)) throw new CmsUploadForbidden('Загрузка файлов запрещена настройками хранилища.');
}
function cms_file_upload_enabled_for_request(): bool {
    return cms_file_upload_allowed(($GLOBALS['status'] ?? '')==='admin'?'admin':'guest');
}
