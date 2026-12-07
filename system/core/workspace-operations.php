<?php
// Internal companion of workspaces.php; loaded by its existing entry.
// A first write creates the owner's internal namespace in the same transaction.
// A stale empty-root request must not silently overwrite a newer revision.
function cms_workspace_create_context_inside(PDO $db,int $actor,string $workspace,int $revision,string $parent): array {
    if ($workspace!=='') return cms_workspace_guard($db,$actor,$workspace,$revision);
    if (!$db->inTransaction()||$parent!==''||$revision!==1) throw new DomainException('File root changed.');
    $status=cms_access_actor_permission($db,$actor,'files.private');
    if (!$status['valid']) throw new DomainException('Project account unavailable.');
    if (!$status['allowed']) throw new DomainException('File creation denied.');
    if (cms_query($db,'SELECT 1 FROM core_workspaces WHERE owner_account_id=?',[$actor])->fetchColumn()!==false)
        throw new DomainException('File root changed.');
    $id=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,?)',[$id,$actor,time()]);
    cms_core_event_append($db,'file.workspace.create',$actor,$id,1,time());
    return cms_workspace_guard($db,$actor,$id,1);
}
function cms_workspace_guard(PDO $db,int $actor,string $workspace,int $revision): array {
    $ctx=cms_workspace_context($db,$workspace,$actor);
    if (!$ctx['valid']||!$ctx['private']||(int)$ctx['revision']!==$revision) throw new DomainException('Workspace unavailable or changed.');
    return $ctx;
}
function cms_workspace_finish(PDO $db,array $ctx,string $action,array $detail=[]): array {
    return cms_core_resource_revision_inside($db,'file',$ctx['workspace_id'],$ctx['actor'],(int)$ctx['revision'],$action,$detail);
}
function cms_workspace_parent_for_create(PDO $db,array $ctx,string $parent): ?array {
    if ($parent==='') {
        if (!$ctx['root_create']) throw new DomainException('Workspace root creation denied.');
        return null;
    }
    $row=cms_workspace_path($db,$ctx,$parent);
    if ($row['kind']!=='folder') throw new DomainException('Workspace parent is not a folder.');
    cms_workspace_require($row['mask'],CMS_WS_CREATE);
    return $row;
}
function cms_workspace_insert_node_inside(PDO $db,int $actor,string $workspace,int $revision,string $parent,string $name,string $kind,$source=null,string $mime='application/octet-stream'): array {
    $ctx=cms_workspace_create_context_inside($db,$actor,$workspace,$revision,$parent);
    $workspace=$ctx['workspace_id'];cms_workspace_parent_for_create($db,$ctx,$parent);
    $name=cms_workspace_name($name);
    if (!in_array($kind,['folder','file'],true)||($kind==='folder'&&$source!==null)||($kind==='file'&&!is_resource($source)&&!($source instanceof CmsFilePreparedSource)))
        throw new InvalidArgumentException('Invalid workspace node kind.');
    $node=cms_file_record_insert_inside($db,$workspace,$parent,$name,$kind);
    if ($parent==='') {
        $policy=['public_mask'=>0,'registered_mask'=>0,'grants'=>[]];
        cms_workspace_policy_store_inside($db,$workspace,$node,$policy);
    }
    $detail=['node_id'=>$node,'parent_id'=>$parent,'kind'=>$kind];
    if ($kind==='file') $detail+=cms_workspace_write_version_inside($db,$workspace,$node,1,$actor,(int)$ctx['owner_account_id'],$source,$mime);
    return cms_workspace_finish($db,$ctx,'node.create',$detail)+['node_id'=>$node,'node_revision'=>1];
}
function cms_workspace_save_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision,$source,string $mime,?string $expectedParent=null): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);
    $row=cms_workspace_path($db,$ctx,$node);
    if ($row['kind']!=='file'||(int)$row['revision']!==$nodeRevision||($expectedParent!==null&&($row['parent_id']??'')!==$expectedParent))
        throw new DomainException('Workspace file unavailable or changed.');
    cms_workspace_require($row['mask'],CMS_WS_EDIT);
    $v=cms_workspace_write_version_inside($db,$workspace,$node,(int)$row['head_version']+1,$actor,(int)$ctx['owner_account_id'],$source,$mime);
    cms_file_record_advance_inside($db,$workspace,$node,$nodeRevision,$v['version']);
    return cms_workspace_finish($db,$ctx,'file.save',['node_id'=>$node]+$v)+['node_id'=>$node,'node_revision'=>$nodeRevision+1];
}
function cms_workspace_move_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision,string $parent,string $name,bool $confirm): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);$row=cms_workspace_path($db,$ctx,$node);
    if ((int)$row['revision']!==$nodeRevision) throw new DomainException('Workspace node changed.');
    cms_workspace_require($row['mask'],CMS_WS_MOVE);$name=cms_workspace_name($name);
    $oldParent=$row['parent_id']??'';
    if ($oldParent===$parent&&$row['name']===$name) return ['workspace_id'=>$workspace,'revision'=>$revision,'node_id'=>$node,'node_revision'=>$nodeRevision];
    $oldScope=$row['scope_id'];$newScope=$oldScope;$oldPolicy=null;$newPolicy=null;
    if ($oldParent!==$parent) {
        $destination=cms_workspace_parent_for_create($db,$ctx,$parent);
        $newScope=$destination===null?$node:$destination['scope_id'];
        if ($newScope!==$oldScope) {
            if (!$confirm) throw new DomainException('Confirm the resource audience change.');
            cms_workspace_require($row['mask'],CMS_WS_SHARE);
            $oldPolicy=cms_workspace_policy_data($db,$workspace,$oldScope);
            cms_workspace_require($row['mask'],cms_workspace_policy_union($oldPolicy));
            if ($destination!==null) {
                cms_workspace_require($destination['mask'],CMS_WS_SHARE);
                $newPolicy=cms_workspace_policy_data($db,$workspace,$newScope);
                cms_workspace_require($row['mask'],cms_workspace_policy_union($newPolicy));
            } else $newPolicy=$oldPolicy;
            if ($oldParent==='') cms_query($db,'DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',[$workspace,$node]);
        }
    }
    cms_file_record_move_inside($db,$workspace,$node,$nodeRevision,$parent,$name);
    // Promotion to the root clones the former inherited policy. Moving a
    // first-level root into another scope removes the former policy only in
    // this transaction; SQL rejects retaining a root policy under a parent.
    if ($oldScope!==$newScope&&$parent==='') cms_workspace_policy_store_inside($db,$workspace,$node,$newPolicy);
    return cms_workspace_finish($db,$ctx,'node.move',['node_id'=>$node,'from_parent'=>$oldParent,'to_parent'=>$parent,
        'from_scope'=>$oldScope,'to_scope'=>$newScope,'old_policy'=>$oldPolicy,'destination_policy'=>$newPolicy])+
        ['node_id'=>$node,'node_revision'=>$nodeRevision+1];
}
function cms_workspace_delete_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision,bool $restore): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);$row=cms_workspace_path($db,$ctx,$node,$restore);
    if ((int)$row['revision']!==$nodeRevision||($row['deleted_at']!==null)!==$restore)
        throw new DomainException('Workspace node unavailable or changed.');
    cms_workspace_require($row['mask'],CMS_WS_DELETE);
    cms_file_record_trash_inside($db,$workspace,$node,$nodeRevision,$restore);
    // Descendants are hidden by the ancestor check, not recursively erased.
    return cms_workspace_finish($db,$ctx,$restore?'node.restore':'node.delete',['node_id'=>$node])+
        ['node_id'=>$node,'node_revision'=>$nodeRevision+1];
}
// Permanent deletion is an explicit owner operation on trash, never a
// side effect of revoking access or removing an account. Versions count
// against quota until their owner chooses this operation.
function cms_workspace_purge_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);
    if (!$ctx['owner']) throw new DomainException('File owner required.');
    $row=cms_workspace_path($db,$ctx,$node,true);
    if ($row['deleted_at']===null||(int)$row['revision']!==$nodeRevision) throw new DomainException('Trash item changed.');
    $tree=array_column(cms_file_tree_from_rows(cms_workspace_tree_rows($db,$workspace,$node),$node,true),'node_id');
    // Parent restrictions and immutable versions remain in force. Only the
    // exact deleted subtree is removed; all operations share the transaction.
    cms_file_record_purge_inside($db,$workspace,$tree);
    return cms_workspace_finish($db,$ctx,'node.purge',['node_id'=>$node,'nodes'=>count($tree)])+['node_id'=>$node];
}
