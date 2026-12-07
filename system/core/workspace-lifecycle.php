<?php
// Internal companion of workspaces.php; loaded by its existing entry.

// Archived workspace identities, versions and grants are preserved. An
// explicit recovery never merges two independently owned namespaces.
function cms_workspace_recover_owner_inside(PDO $db,int $admin,string $workspace,int $revision,int $target): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    if ($revision<1||$revision===PHP_INT_MAX||!cms_core_event_detail_id($workspace)||!cms_access_owner($db,$admin))
        throw new DomainException('Archive recovery unavailable.');
    if (!cms_access_allowed($db,$target,'files.private')) throw new DomainException('Recipient unavailable.');
    if (cms_query($db,'SELECT 1 FROM core_workspaces WHERE owner_account_id=?',[$target])->fetchColumn()!==false)
        throw new DomainException('Recipient already owns a workspace; resolve that namespace before recovery.');
    $bytes=(int)cms_query($db,'SELECT coalesce(sum(bytes),0) FROM core_workspace_versions WHERE workspace_id=?',[$workspace])->fetchColumn();
    if ($bytes>cms_access_quota($db,$target)) throw new DomainException('Recipient quota is insufficient for retained versions.');
    if (cms_query($db,"UPDATE core_workspaces SET state='active',owner_account_id=? WHERE workspace_id=? AND revision=?
        AND state='archived' AND owner_account_id IS NULL",[$target,$workspace,$revision])->rowCount()!==1)
        throw new DomainException('Workspace archive changed or unavailable.');
    return cms_workspace_finish($db,['workspace_id'=>$workspace,'revision'=>$revision,'actor'=>$admin],
        'owner.recovered',['account_id'=>$target]);
}
function cms_workspace_account_delete_inside(PDO $db,int $account,bool $confirmed): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    $owned=cms_query($db,'SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=?',[$account])->fetch();
    if ($owned&&!$confirmed&&cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? LIMIT 1',[$owned['workspace_id']])->fetchColumn()!==false)
        throw new DomainException(cms_t('confirm_files'));
    $rows=cms_query($db,'SELECT DISTINCT w.workspace_id,w.revision FROM core_workspaces w JOIN core_workspace_grants g USING(workspace_id) WHERE g.account_id=? ORDER BY w.workspace_id',[$account])->fetchAll();
    if (!$rows&&!$owned) return;
    $admin=cms_owner_id($db);
    if ($admin===null||$admin===$account) throw new DomainException('Account removal requires site ownership.');
    $revoked=$rows?cms_access_workspace_account_revoke_inside($db,$account):[];
    foreach($rows as $row) {
        $scopes=$revoked[$row['workspace_id']]??throw new LogicException('Account grant snapshot changed.');
        cms_workspace_finish($db,$row+['actor'=>$admin],'account.removed',['account_id'=>$account,'scopes'=>$scopes]);
    }
    if ($owned) {
        // Ownership loss archives the namespace. Never erase shared bytes or history.
        $owned=cms_query($db,'SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=?',[$account])->fetch();
        cms_query($db,"UPDATE core_workspaces SET state='archived',owner_account_id=NULL WHERE workspace_id=?",[$owned['workspace_id']]);
        cms_workspace_finish($db,$owned+['actor'=>$admin],'owner.archived',['account_id'=>$account]);
    }
}
