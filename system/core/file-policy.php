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
    // Only administrators can upload to the public content library at present.
    // Future visitor uploads require an explicit permission, owner and private
    // storage scope; enabling administrator uploads never grants visitor access.
    return $actor==='admin' && $policy['uploads_enabled'];
}
class CmsUploadForbidden extends DomainException {}
function cms_file_require_upload(string $actor): void {
    if (!cms_file_upload_allowed($actor)) throw new CmsUploadForbidden('Загрузка файлов запрещена настройками хранилища.');
}
function cms_file_upload_enabled_for_request(): bool {
    return cms_file_upload_allowed(($GLOBALS['status'] ?? '')==='admin'?'admin':'guest');
}
