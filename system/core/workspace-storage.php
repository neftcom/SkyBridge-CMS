<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/access.php';
require_once __DIR__.'/file-policy.php';
require_once __DIR__.'/file-records.php';

// Storage is in the private SQLite snapshot. Internal chunking bounds the
// memory used by a streamed file, not its logical size or number of versions.
const CMS_WORKSPACE_CHUNK=CMS_FILE_BLOCK_BYTES;
function cms_workspace_storage_limits(PDO $db,int $actor,int $owner): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    $policy=cms_file_policy(sps_storage_json_read(sps_data_path('config/file-policy.json'),[],$db));
    if (!$policy['uploads_enabled']||!cms_access_allowed($db,$actor,'files.upload')||
        !cms_access_allowed($db,$actor,'files.private')) throw new DomainException('Workspace content write denied.');
    $quota=cms_access_quota($db,$owner);$used=cms_file_account_usage($db,$owner);
    if ($quota===0||$used>$quota) throw new DomainException('Workspace storage quota unavailable.');
    return ['remaining'=>$quota-$used,'per_file'=>$policy['max_file_bytes']];
}
function cms_workspace_storage_budget(PDO $db,int $actor,int $owner): int {
    $limits=cms_workspace_storage_limits($db,$actor,$owner);
    return min($limits['remaining'],$limits['per_file']);
}
function cms_workspace_write_version_inside(PDO $db,string $workspace,string $node,int $version,int $actor,int $owner,$source,string $mime): array {
    return cms_file_record_write_inside($db,$workspace,$node,$version,$actor,$source,$mime,cms_workspace_storage_budget($db,$actor,$owner));
}
function cms_workspace_verify_storage(PDO $db): void {
    if ($db->query('SELECT 1 FROM core_workspace_nodes n LEFT JOIN core_workspace_policies p ON p.workspace_id=n.workspace_id AND p.scope_id=n.node_id WHERE n.parent_id IS NULL AND p.scope_id IS NULL LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Workspace root policy missing.');
    // One ordered scan verifies all file versions, including archived and
    // deleted objects. No file data is emitted or copied to public storage.
    $sql='SELECT v.workspace_id,v.node_id,v.version,v.bytes,v.sha256,c.ordinal,c.data
        FROM core_workspace_versions v LEFT JOIN core_workspace_chunks c USING(workspace_id,node_id,version)
        ORDER BY v.workspace_id,v.node_id,v.version,c.ordinal';
    $current=null;$sequence=null;
    foreach($db->query($sql) as $row) {
        $key=[$row['workspace_id'],$row['node_id'],(int)$row['version']];
        if ($key!==$current) {
            $sequence?->finish();$current=$key;$sequence=new CmsFileSequence((int)$row['bytes'],$row['sha256']);
        }
        if ($row['ordinal']!==null) $sequence->add((int)$row['ordinal'],$row['data']);
    }
    $sequence?->finish();
}
