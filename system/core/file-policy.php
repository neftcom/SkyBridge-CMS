<?php
require_once __DIR__.'/locale.php';
require_once dirname(__DIR__).'/storage/paths.php';
// A single deployment-wide policy. Modules cannot enable their own uploads.
function cms_file_policy(?array $saved=null): array {
    $saved ??= sps_storage_json_read(sps_data_path('config/file-policy.json'));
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
    if (!cms_file_upload_allowed($actor)) throw new CmsUploadForbidden(cms_t('upload_disabled'));
}
function cms_file_upload_enabled_for_request(): bool {
    return cms_file_upload_allowed(($GLOBALS['status'] ?? '')==='admin'?'admin':'guest');
}


// Every retained file version contributes to the same owner quota.
function cms_file_account_usages(PDO $db,array $accounts): array {
    $out=array_fill_keys($accounts,0);
    foreach(array_chunk(array_keys($out),400) as $ids) {
        $in=implode(',',array_fill(0,count($ids),'?'));
        foreach(cms_query($db,"SELECT w.owner_account_id,sum(v.bytes) AS used FROM core_workspace_versions v JOIN core_workspaces w USING(workspace_id) WHERE w.owner_account_id IN ($in) GROUP BY w.owner_account_id",$ids) as $row)
            $out[(int)$row['owner_account_id']]=(int)$row['used'];
    }
    return $out;
}
function cms_file_account_usage(PDO $db,int $account): int {
    return cms_file_account_usages($db,[$account])[$account];
}
