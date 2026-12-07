<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/access.php';
require_once __DIR__.'/file-policy.php';
require_once __DIR__.'/file-records.php';

// Storage is in the private database. Internal chunking bounds the
// memory used by a streamed file, not its logical size or number of versions.
const CMS_WORKSPACE_CHUNK=CMS_FILE_BLOCK_BYTES;
function cms_workspace_storage_limits_many(PDO $db,int $actor,array $owners): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    if (!$owners) return [];
    $policy=cms_file_policy(sps_storage_json_read(sps_data_path('config/file-policy.json'),[],$db));
    if (!$policy['uploads_enabled']||in_array(false,cms_access_allowed_many($db,$actor,['files.upload','files.private']),true))
        throw new DomainException('Workspace content write denied.');
    $quotas=cms_access_quotas($db,$owners);$usage=cms_file_account_usages($db,$owners);$out=[];
    foreach($quotas as $owner=>$quota) if ($quota>0&&$usage[$owner]<=$quota)
        $out[$owner]=['remaining'=>$quota-$usage[$owner],'per_file'=>$policy['max_file_bytes']];
    return $out;
}
function cms_workspace_storage_limits(PDO $db,int $actor,int $owner): array {
    return cms_workspace_storage_limits_many($db,$actor,[$owner])[$owner]??throw new DomainException('Workspace storage quota unavailable.');
}
function cms_workspace_storage_budget(PDO $db,int $actor,int $owner): int {
    $limits=cms_workspace_storage_limits($db,$actor,$owner);
    return min($limits['remaining'],$limits['per_file']);
}
function cms_workspace_write_version_inside(PDO $db,string $workspace,string $node,int $version,int $actor,int $owner,$source,string $mime): array {
    $budget=cms_workspace_storage_budget($db,$actor,$owner);
    // A multipart adapter has already staged the bytes. Preserve HTTP 413
    // for a changed quota and recheck the actual size under the write lock.
    if ($source instanceof CmsFilePreparedSource) $source->requireBudget($budget);
    return cms_file_record_write_inside($db,$workspace,$node,$version,$actor,$source,$mime,$budget);
}
function cms_workspace_verify_storage(PDO $db,?int $pageRows=null): void {
    if ($db->query('SELECT 1 FROM core_workspace_nodes n LEFT JOIN core_workspace_policies p ON p.workspace_id=n.workspace_id AND p.scope_id=n.node_id WHERE n.parent_id IS NULL AND p.scope_id IS NULL AND n.workspace_id<>\'00000000000000000000000000000000\' LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Workspace root policy missing.');
    // Validate all logical receipts, then read each physical byte object once,
    // including payloads retained only by archived or deleted versions.
    cms_file_record_verify_all_payloads($db,$pageRows);
}
