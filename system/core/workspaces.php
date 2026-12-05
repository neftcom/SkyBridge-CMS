<?php
require_once __DIR__.'/workspace-policy.php';
require_once __DIR__.'/workspace-storage.php';
require_once __DIR__.'/operation-events.php';
require_once __DIR__.'/workspace-tree.php';

function cms_workspace_name(string $name): string {
    if (!cms_file_name_valid($name)) throw new InvalidArgumentException('Invalid logical file name.');
    return $name;
}
function cms_workspace_row_sql(): string {
    return 'SELECT n.*,v.bytes,v.mime,v.sha256 FROM core_workspace_nodes n
        LEFT JOIN core_workspace_versions v ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version';
}
// Resolve the current first-level scope through parent identities. Neither
// names nor a supplied URL can select the storage path or the ACL.
function cms_workspace_path(PDO $db,array $ctx,string $node,bool $allowDeleted=false): array {
    $id=$ctx['workspace_id'];cms_file_id128($node);
    $trail=cms_workspace_tree_lineage($db,$id,$node,$allowDeleted,true);
    $row=$trail[array_key_last($trail)];
    $scope=$trail[0]['node_id'];
    $row['scope_id']=$scope;
    $row['mask']=cms_workspace_mask($db,$ctx,$scope);
    return $row;
}
function cms_workspace_node_model(array $row,int $mask,string $scope): array {
    return ['node_id'=>$row['node_id'],'parent_id'=>$row['parent_id']??'','name'=>$row['name'],'kind'=>$row['kind'],
        'revision'=>(int)$row['revision'],'head_version'=>(int)($row['head_version']??0),
        'bytes'=>(int)($row['bytes']??0),'mime'=>$row['mime']??'','sha256'=>$row['sha256']??'',
        'scope_id'=>$scope,'mask'=>$mask,'deleted'=>$row['deleted_at']!==null,'workspace_id'=>$row['workspace_id']];
}
function cms_workspace_visible_item(array $row,array $ctx,array $masks,?string $scope,int $wanted): ?array {
    $root=$scope??$row['node_id'];$rights=$masks[$root]??0;
    return ($rights&$wanted)===$wanted?cms_workspace_node_model($row,$rights,$root)+['workspace_revision'=>(int)$ctx['revision']]:null;
}
function cms_workspace_listing_needs_write(array $items,bool $canCreate,bool $trash): bool {
    if ($trash) return false;
    if ($canCreate) return true;
    foreach($items as $item) if ($item['kind']==='file'&&($item['mask']&CMS_WS_EDIT)!==0) return true;
    return false;
}
function cms_workspace_listing_flags(array $items,bool $write,bool $trash,bool $owner): array {
    foreach($items as &$item) {$item['can_write_content']=$write&&($item['mask']&CMS_WS_EDIT)!==0;$item['can_purge']=$trash&&$owner;}
    unset($item);return $items;
}
function cms_workspace_root(PDO $db,int $actor,bool $trash): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_root($db,$actor,$trash));
    $status=cms_access_actor_permission($db,$actor,'files.private');
    if (!$status['valid']) throw new DomainException('Project account unavailable.');
    $canCreate=$status['allowed'];$items=[];$contexts=[];$own=null;
    // Candidate namespaces only; the same scoped mask reader decides every node.
    $sql="SELECT w.workspace_id,w.owner_account_id,w.revision FROM core_workspaces w WHERE w.state='active' AND (
        w.owner_account_id=? OR EXISTS(SELECT 1 FROM core_workspace_policies p WHERE p.workspace_id=w.workspace_id AND ((p.public_mask|p.registered_mask)&1)<>0)
        OR EXISTS(SELECT 1 FROM core_workspace_grants a WHERE a.workspace_id=w.workspace_id AND (a.mask&1)<>0 AND
          ".cms_access_principal_match_sql().")) ORDER BY w.workspace_id";
    foreach(cms_query($db,$sql,[$actor,$actor,$actor,$actor]) as $row) {
        $id=$row['workspace_id'];$contexts[$id]=cms_workspace_context_row($row,$actor,true,$canCreate);
        if ((int)$row['owner_account_id']===$actor) $own=$row;
    }
    $masks=cms_workspace_masks_many($db,$contexts);$byWorkspace=[];$wanted=CMS_WS_READ|($trash?CMS_WS_DELETE:0);
    foreach(array_chunk(array_keys($contexts),400) as $ids) {
        $in=implode(',',array_fill(0,count($ids),'?'));
        $rows=cms_query($db,cms_workspace_row_sql()." WHERE n.workspace_id IN ($in) AND n.parent_id IS NULL AND n.deleted_at IS ".($trash?'NOT NULL':'NULL').' ORDER BY n.workspace_id,n.kind DESC,n.name,n.node_id',$ids);
        foreach($rows as $row) {
            $id=$row['workspace_id'];$item=cms_workspace_visible_item($row,$contexts[$id],$masks[$id],null,$wanted);
            if ($item!==null) $byWorkspace[$id][]=$item;
        }
    }
    $owners=$canCreate&&!$trash?[$actor]:[];$needs=[];
    foreach($byWorkspace as $id=>$group) {
        $ctx=$contexts[$id];
        if ($ctx['private']&&cms_workspace_listing_needs_write($group,$ctx['root_create'],$trash)) {
            $needs[$id]=(int)$ctx['owner_account_id'];$owners[]=$needs[$id];
        }
    }
    $limits=[];if ($owners) {
        try {$limits=cms_workspace_storage_limits_many($db,$actor,$owners);} catch(DomainException $e) {}
    }
    foreach($byWorkspace as $id=>$group) array_push($items,...cms_workspace_listing_flags($group,
        isset($needs[$id])&&isset($limits[$needs[$id]]),$trash,$contexts[$id]['owner']));
    usort($items,static fn($a,$b)=>[$a['kind']==='file',$a['name'],$a['workspace_id'],$a['node_id']]<=>[$b['kind']==='file',$b['name'],$b['workspace_id'],$b['node_id']]);
    return ['workspace_id'=>$own['workspace_id']??'','revision'=>(int)($own['revision']??1),'title'=>'',
        'can_create'=>$canCreate&&!$trash,'can_write_content'=>$canCreate&&!$trash&&isset($limits[$actor]),'items'=>$items,
        'used'=>cms_file_account_usage($db,$actor),'quota'=>cms_access_quota($db,$actor)];
}
function cms_workspace_children(PDO $db,?int $actor,string $workspace,string $parent,bool $trash): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_children($db,$actor,$workspace,$parent,$trash));
    $ctx=cms_workspace_context($db,$workspace,$actor);
    $wanted=CMS_WS_READ|($trash?CMS_WS_DELETE:0);
    $scope=null;$mask=0;
    if ($parent!=='') {
        $p=cms_workspace_path($db,$ctx,$parent);
        if ($p['kind']!=='folder') throw new DomainException('Workspace folder unavailable.');
        cms_workspace_require($p['mask'],$wanted);
        $scope=$p['scope_id'];$mask=$p['mask'];
    }
    $masks=$scope===null?cms_workspace_masks($db,$ctx):[$scope=>$mask];
    $rows=cms_query($db,cms_workspace_row_sql().' WHERE n.workspace_id=? AND n.parent_id IS ?
        AND n.deleted_at IS '.($trash?'NOT NULL':'NULL').' ORDER BY n.kind DESC,n.name,n.node_id',
        [$workspace,$parent===''?null:$parent]);
    $items=[];
    foreach($rows as $r) {
        $item=cms_workspace_visible_item($r,$ctx,$masks,$scope,$wanted);
        if ($item!==null) $items[]=$item;
    }
    if ($parent===''&&!$items&&!$ctx['root_create']) {
        // An empty private root must not reveal that a guessed workspace ID
        // exists. An authorized trash listing or a readable sibling suffices.
        $known=false;
        foreach(cms_query($db,'SELECT node_id,deleted_at FROM core_workspace_nodes WHERE workspace_id=? AND parent_id IS NULL',[$workspace]) as $r) {
            $rights=$masks[$r['node_id']]??0;
            if (($rights&CMS_WS_READ)!==0&&($r['deleted_at']===null||($rights&CMS_WS_DELETE)!==0)) {$known=true;break;}
        }
        if (!$known) throw new DomainException('Workspace unavailable.');
    }
    $canCreate=$scope===null?$ctx['root_create']:($mask&CMS_WS_CREATE)!==0;
    $write=cms_workspace_listing_needs_write($items,$canCreate,$trash)&&cms_workspace_content_available($db,$ctx);
    $items=cms_workspace_listing_flags($items,$write,$trash,$ctx['owner']);
    return ['workspace_id'=>$workspace,'title'=>'','revision'=>(int)$ctx['revision'],
        'can_create'=>$canCreate,'can_write_content'=>$write,'items'=>$items];
}
function cms_workspace_metadata(PDO $db,?int $actor,string $workspace,string $node): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_metadata($db,$actor,$workspace,$node));
    $ctx=cms_workspace_context($db,$workspace,$actor);$row=cms_workspace_path($db,$ctx,$node);
    cms_workspace_require($row['mask'],CMS_WS_READ);
    return cms_workspace_node_model($row,$row['mask'],$row['scope_id'])+['workspace_revision'=>(int)$ctx['revision']];
}
// Internal read/download adapter. It accepts a trusted viewer, checks the
// current policy in the snapshot and returns only a verified private stream.
// There is deliberately no arbitrary historical revision argument.
function cms_workspace_open_current(PDO $db,?int $actor,string $workspace,string $node,int $permission): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_open_current($db,$actor,$workspace,$node,$permission));
    if (!in_array($permission,[CMS_WS_READ,CMS_WS_DOWNLOAD],true)) throw new InvalidArgumentException('Invalid delivery operation.');
    $row=cms_workspace_path($db,cms_workspace_context($db,$workspace,$actor),$node);
    cms_workspace_require($row['mask'],$permission);
    if ($row['kind']!=='file'||$row['sha256']===null) throw new DomainException('Workspace file unavailable.');
    return cms_file_record_open($db,$row+['version'=>(int)$row['head_version']]);
}
function cms_workspace_text(PDO $db,?int $actor,string $workspace,string $node): array {
    $file=cms_workspace_open_current($db,$actor,$workspace,$node,CMS_WS_READ);
    try {
        if ($file['mime']!=='text/plain') throw new DomainException('Workspace file is not declared text.');
        $text=stream_get_contents($file['stream']);
        if (!is_string($text)||!cms_file_utf8_valid($text)) throw new DomainException('Workspace file is not valid UTF-8 text.');
        return ['text'=>$text,'version'=>$file['version'],'sha256'=>$file['sha256']];
    } finally {fclose($file['stream']);}
}
function cms_workspace_text_stream(string $text) {
    if (!cms_file_utf8_valid($text)) throw new InvalidArgumentException('Invalid UTF-8 file content.');
    $stream=cms_file_stream_temp();
    try {
        cms_file_stream_write($stream,$text);
        if (!rewind($stream)) throw new RuntimeException('File stream unavailable.');
        return $stream;
    } catch(Throwable $e) {fclose($stream);throw $e;}
}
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
function cms_workspace_policy_scope(PDO $db,array $ctx,string $scope): array {
    $row=cms_workspace_path($db,$ctx,$scope);
    if ($row['parent_id']!==null) throw new DomainException('Policy belongs to the first level.');
    cms_workspace_require($row['mask'],CMS_WS_SHARE);
    return $row;
}
function cms_workspace_policy_read(PDO $db,int $actor,string $workspace,string $scope): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_policy_read($db,$actor,$workspace,$scope));
    $ctx=cms_workspace_context($db,$workspace,$actor);$row=cms_workspace_policy_scope($db,$ctx,$scope);
    $policy=cms_workspace_policy_data($db,$workspace,$scope);
    return ['scope_id'=>$scope,'revision'=>(int)$ctx['revision'],'mask'=>$row['mask'],'policy'=>$policy,
        'targets'=>cms_workspace_policy_targets($db,$actor,$policy)];
}
// All changes load and authorize the old policy once. UI target catalogs are
// not part of a write; the callback runs only after live scope authorization.
function cms_workspace_policy_change_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,callable $change): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);$row=cms_workspace_policy_scope($db,$ctx,$scope);
    $old=cms_workspace_policy_data($db,$workspace,$scope);$policy=cms_workspace_policy_validate($db,$change($old));
    cms_workspace_require($row['mask'],cms_workspace_policy_union($old)|cms_workspace_policy_union($policy));
    cms_workspace_policy_store_inside($db,$workspace,$scope,$policy);
    return cms_workspace_finish($db,$ctx,'policy.write',['scope_id'=>$scope,'before'=>$old,'after'=>$policy])+['scope_id'=>$scope];
}
function cms_workspace_policy_write_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,array $policy): array {
    return cms_workspace_policy_change_inside($db,$actor,$workspace,$revision,$scope,static fn(array $old)=>$policy);
}


// The account screen exposes only creations authorized by current site and
// project grants. Resource membership and global access remain distinct.

function cms_workspace_content_available(PDO $db,array $ctx): bool {
    if (!$ctx['private']) return false;
    try {cms_workspace_storage_budget($db,$ctx['actor'],(int)$ctx['owner_account_id']);return true;}
    catch(DomainException $e) {return false;}
}
function cms_workspace_destinations(PDO $db,int $actor,string $workspace,string $node): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_destinations($db,$actor,$workspace,$node));
    $ctx=cms_workspace_context($db,$workspace,$actor);
    $row=cms_workspace_path($db,$ctx,$node);
    cms_workspace_require($row['mask'],CMS_WS_READ|CMS_WS_MOVE);
    $oldScope=$row['scope_id'];$oldUnion=cms_workspace_policy_union(cms_workspace_policy_data($db,$workspace,$oldScope));
    $canChange=($row['mask']&(CMS_WS_SHARE|$oldUnion))===(CMS_WS_SHARE|$oldUnion);
    $masks=cms_workspace_masks($db,$ctx);$out=[];
    if ($row['parent_id']===null||($ctx['root_create']&&$canChange)) $out[]=['node_id'=>'','label'=>'','changes_scope'=>$row['parent_id']!==null];
    // Walk only live folder trees; the moved folder and its descendants are
    // excluded before any destination can be returned. Read rights are
    // needed for labels; create/share rights are rechecked on mutation.
    $folders=cms_file_tree_from_rows(cms_workspace_tree_rows($db,$workspace,null,$node,true),null,false,true);
    usort($folders,static fn(array $a,array $b)=>strcmp($a['tree_path'],$b['tree_path'])?:strcmp($a['node_id'],$b['node_id']));
    $unions=null;
    foreach($folders as $p) {
        $scope=$p['tree_scope'];$mask=$masks[$scope]??0;$cross=$scope!==$oldScope;
        if ($p['node_id']===($row['parent_id']??'')) {
            if (($mask&CMS_WS_READ)!==0) $out[]=['node_id'=>$p['node_id'],'label'=>$p['tree_path'],'changes_scope'=>false];
            continue;
        }
        if (($mask&(CMS_WS_READ|CMS_WS_CREATE))!==(CMS_WS_READ|CMS_WS_CREATE)) continue;
        if ($cross) {
            if (!$canChange||($mask&CMS_WS_SHARE)===0) continue;
            $unions??=cms_workspace_policy_unions($db,$workspace);
            $union=$unions[$scope]??throw new RuntimeException('Workspace policy missing.');
            if (($row['mask']&$union)!==$union) continue;
        }
        $out[]=['node_id'=>$p['node_id'],'label'=>$p['tree_path'],'changes_scope'=>$cross];
    }
    return $out;
}
// Audiences and individual grants are edited independently. Both operations
// lower into the same validated policy replacement and workspace CAS.
function cms_workspace_audience_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,int $public,int $registered): array {
    return cms_workspace_policy_change_inside($db,$actor,$workspace,$revision,$scope,static fn(array $old)=>
        ['public_mask'=>$public,'registered_mask'=>$registered,'grants'=>$old['grants']]);
}
function cms_workspace_policy_grant_change(array $policy,array $grant,bool $remove): array {
    $key=cms_access_principal_key($grant);$found=false;$next=[];
    foreach($policy['grants'] as $g) {
        if (cms_access_principal_key($g)===$key) {
            $found=true;if (!$remove) $next[]=$grant;
        } else $next[]=$g;
    }
    if ($remove&&!$found) throw new DomainException('Workspace grant unavailable.');
    if (!$remove&&!$found) $next[]=$grant;
    $policy['grants']=$next;
    return $policy;
}
function cms_workspace_grant_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,array $grant,bool $remove): array {
    return cms_workspace_policy_change_inside($db,$actor,$workspace,$revision,$scope,static fn(array $old)=>cms_workspace_policy_grant_change($old,$grant,$remove));
}
function cms_workspace_grant_login_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,string $login,int $mask): array {
    return cms_workspace_policy_change_inside($db,$actor,$workspace,$revision,$scope,static function(array $old) use($db,$login,$mask): array {
        require_once __DIR__.'/accounts.php';
        $id=cms_account_id_by_login($db,cms_account_login(trim($login)),true);
        if ($id===null) throw new DomainException('Workspace account unavailable.');
        return cms_workspace_policy_grant_change($old,
            ['principal'=>'account','account_id'=>(int)$id,'site_group_id'=>'','project_group_id'=>'','role_id'=>'','mask'=>$mask],false);
    });
}
function cms_workspace_policy_targets(PDO $db,int $actor,array $policy): array {
    // No global account directory is exposed. Known grant targets may be
    // labelled for a share manager. New accounts are resolved by exact login.
    $labels=array_map(static fn($label)=>$label??'',cms_access_principal_labels($db,$policy['grants']));
    return ['labels'=>$labels,'site_groups'=>cms_access_group_catalog($db,'site',$actor),
        'projects'=>cms_access_group_catalog($db,'project',$actor),'roles'=>cms_access_project_role_catalog($db,$actor)];
}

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
