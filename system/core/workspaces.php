<?php
require_once __DIR__.'/workspace-policy.php';
require_once __DIR__.'/workspace-storage.php';

function cms_workspace_name(string $name): string {
    if (trim($name)===''||in_array($name,['.','..'],true)||!preg_match('//u',$name)||
        preg_match('~[/\\\\\x00-\x1f\x7f]~',$name)) throw new InvalidArgumentException('Invalid logical file name.');
    return $name;
}
function cms_workspace_row_sql(): string {
    return 'SELECT n.*,v.bytes,v.mime,v.sha256 FROM core_workspace_nodes n
        LEFT JOIN core_workspace_versions v ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version';
}
// Resolve the current first-level scope through parent identities. Neither
// names nor a supplied URL can select the storage path or the ACL.
function cms_workspace_path(PDO $db,array $ctx,string $node,bool $allowDeleted=false): array {
    $id=$ctx['workspace_id'];cms_workspace_id($node);
    $row=cms_query($db,cms_workspace_row_sql().' WHERE n.workspace_id=? AND n.node_id=?',[$id,$node])->fetch();
    if (!$row||(!$allowDeleted&&$row['deleted_at']!==null)) throw new DomainException('Workspace resource unavailable.');
    $sql='WITH RECURSIVE chain(node_id,parent_id,deleted_at,kind) AS (
        SELECT node_id,parent_id,deleted_at,kind FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?
        UNION SELECT n.node_id,n.parent_id,n.deleted_at,n.kind FROM core_workspace_nodes n JOIN chain c ON n.node_id=c.parent_id WHERE n.workspace_id=?
    ) SELECT node_id,parent_id,deleted_at,kind FROM chain';
    $scope=null;
    foreach(cms_query($db,$sql,[$id,$node,$id]) as $ancestor) {
        if ($ancestor['node_id']!==$node&&($ancestor['deleted_at']!==null||$ancestor['kind']!=='folder'))
            throw new DomainException('Workspace resource unavailable.');
        if ($ancestor['parent_id']===null) $scope=$ancestor['node_id'];
    }
    if ($scope===null) throw new RuntimeException('Workspace ancestry invalid.');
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
function cms_workspace_root(PDO $db,int $actor,bool $trash): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_root($db,$actor,$trash));
    cms_project_actor($db,$actor);
    $canCreate=cms_access_allowed($db,$actor,'files.private');$items=[];
    $own=cms_query($db,"SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=? AND state='active'",[$actor])->fetch();
    // Candidate namespaces only; the same children/ACL reader decides every node.
    $sql="SELECT w.workspace_id FROM core_workspaces w WHERE w.state='active' AND (
        w.owner_account_id=? OR EXISTS(SELECT 1 FROM core_workspace_policies p WHERE p.workspace_id=w.workspace_id AND ((p.public_mask|p.registered_mask)&1)<>0)
        OR EXISTS(SELECT 1 FROM core_workspace_grants a WHERE a.workspace_id=w.workspace_id AND (a.mask&1)<>0 AND
          (a.account_id=? OR a.site_group_id IN (SELECT group_id FROM core_account_groups WHERE account_id=?)
           OR a.project_group_id IN (SELECT group_id FROM core_project_members WHERE account_id=? AND state='active')))) ORDER BY w.workspace_id";
    foreach(cms_query($db,$sql,[$actor,$actor,$actor,$actor]) as $row) {
        try {$listing=cms_workspace_children($db,$actor,$row['workspace_id'],'',$trash);}
        catch(DomainException $e) {continue;}
        array_push($items,...$listing['items']);
    }
    usort($items,static fn($a,$b)=>[$a['kind']==='file',$a['name'],$a['workspace_id'],$a['node_id']]<=>[$b['kind']==='file',$b['name'],$b['workspace_id'],$b['node_id']]);
    $canWrite=false;
    if ($canCreate&&!$trash) {
        try {cms_workspace_storage_budget($db,$actor,$actor);$canWrite=true;} catch(DomainException $e) {}
    }
    return ['workspace_id'=>$own['workspace_id']??'','revision'=>(int)($own['revision']??1),'title'=>'',
        'can_create'=>$canCreate&&!$trash,'can_write_content'=>$canWrite,'items'=>$items,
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
        $root=$scope??$r['node_id'];$rights=$masks[$root]??0;
        if (($rights&$wanted)===$wanted) $items[]=cms_workspace_node_model($r,$rights,$root)+['workspace_revision'=>(int)$ctx['revision']];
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
    $canEdit=false;
    foreach($items as $item) if ($item['kind']==='file'&&($item['mask']&CMS_WS_EDIT)!==0) {$canEdit=true;break;}
    $write=!$trash&&($canCreate||$canEdit)&&cms_workspace_content_available($db,$ctx);
    foreach($items as &$item) {$item['can_write_content']=$write&&($item['mask']&CMS_WS_EDIT)!==0;$item['can_purge']=$trash&&$ctx['owner'];}unset($item);
    return ['workspace_id'=>$workspace,'title'=>'','revision'=>(int)$ctx['revision'],
        'can_create'=>$canCreate,'can_write_content'=>$write,'items'=>$items];
}
function cms_workspace_metadata(PDO $db,?int $actor,string $workspace,string $node): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_metadata($db,$actor,$workspace,$node));
    $row=cms_workspace_path($db,cms_workspace_context($db,$workspace,$actor),$node);
    cms_workspace_require($row['mask'],CMS_WS_READ);
    return cms_workspace_node_model($row,$row['mask'],$row['scope_id'])+['workspace_revision'=>(int)cms_query($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$workspace])->fetchColumn()];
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
    $stream=fopen('php://temp/maxmemory:1048576','w+b');
    if (!$stream) throw new RuntimeException('File stream unavailable.');
    try {
        cms_workspace_version_verify($db,$row+['version'=>(int)$row['head_version']],$stream);
        if (!rewind($stream)) throw new RuntimeException('File stream unavailable.');
        return ['stream'=>$stream,'name'=>$row['name'],'mime'=>$row['mime'],'bytes'=>(int)$row['bytes'],
            'sha256'=>$row['sha256'],'version'=>(int)$row['head_version']];
    } catch(Throwable $e) {fclose($stream);throw $e;}
}
function cms_workspace_text(PDO $db,?int $actor,string $workspace,string $node): array {
    $file=cms_workspace_open_current($db,$actor,$workspace,$node,CMS_WS_READ);
    try {
        if ($file['mime']!=='text/plain') throw new DomainException('Workspace file is not declared text.');
        $text=stream_get_contents($file['stream']);
        if (!is_string($text)||!preg_match('//u',$text)) throw new DomainException('Workspace file is not valid UTF-8 text.');
        return ['text'=>$text,'version'=>$file['version'],'sha256'=>$file['sha256']];
    } finally {fclose($file['stream']);}
}
function cms_workspace_text_stream(string $text) {
    if (!preg_match('//u',$text)) throw new InvalidArgumentException('Invalid UTF-8 file content.');
    $stream=fopen('php://temp/maxmemory:1048576','w+b');
    if (!$stream) throw new RuntimeException('File stream unavailable.');
    try {
        if (fwrite($stream,$text)!==strlen($text)||!rewind($stream)) throw new RuntimeException('File stream unavailable.');
        return $stream;
    } catch(Throwable $e) {fclose($stream);throw $e;}
}
function cms_workspace_event_inside(PDO $db,string $workspace,int $actor,int $revision,string $action,array $detail): void {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    cms_query($db,'INSERT INTO core_workspace_events(workspace_id,revision,actor_id,action,detail_json,created_at) VALUES(?,?,?,?,?,?)',
        [$workspace,$revision,$actor,$action,json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),time()]);
}
// A first write creates the owner's internal namespace in the same transaction.
// A stale empty-root request must not silently overwrite a newer revision.
function cms_workspace_create_context_inside(PDO $db,int $actor,string $workspace,int $revision,string $parent): array {
    if ($workspace!=='') return cms_workspace_guard($db,$actor,$workspace,$revision);
    if (!$db->inTransaction()||$parent!==''||$revision!==1) throw new DomainException('File root changed.');
    cms_project_actor($db,$actor);
    if (!cms_access_allowed($db,$actor,'files.private')) throw new DomainException('File creation denied.');
    if (cms_query($db,'SELECT 1 FROM core_workspaces WHERE owner_account_id=?',[$actor])->fetchColumn()!==false)
        throw new DomainException('File root changed.');
    $id=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,?)',[$id,$actor,time()]);
    cms_workspace_event_inside($db,$id,$actor,1,'workspace.create',[]);
    return cms_workspace_guard($db,$actor,$id,1);
}
function cms_workspace_guard(PDO $db,int $actor,string $workspace,int $revision): array {
    $ctx=cms_workspace_context($db,$workspace,$actor);
    if (!$ctx['valid']||!$ctx['private']||(int)$ctx['revision']!==$revision) throw new DomainException('Workspace unavailable or changed.');
    return $ctx;
}
function cms_workspace_finish(PDO $db,array $ctx,string $action,array $detail=[]): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    $id=$ctx['workspace_id'];$rev=(int)$ctx['revision'];
    if (cms_query($db,'UPDATE core_workspaces SET revision=revision+1 WHERE workspace_id=? AND revision=?',[$id,$rev])->rowCount()!==1)
        throw new DomainException('Workspace changed.');
    cms_workspace_event_inside($db,$id,$ctx['actor'],$rev+1,$action,$detail);
    return ['workspace_id'=>$id,'revision'=>$rev+1];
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
    if (!in_array($kind,['folder','file'],true)||($kind==='folder'&&$source!==null)||($kind==='file'&&!is_resource($source)))
        throw new InvalidArgumentException('Invalid workspace node kind.');
    $node=bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at)
        VALUES(?,?,?,?,?,?,?,?)',[$workspace,$node,$parent===''?null:$parent,$name,$kind,$kind==='file'?1:null,$now,$now]);
    if ($parent==='') {
        $policy=['public_mask'=>0,'registered_mask'=>0,'grants'=>[]];
        cms_workspace_policy_store_inside($db,$workspace,$node,$policy);
    }
    $detail=['node_id'=>$node,'parent_id'=>$parent,'kind'=>$kind];
    if ($kind==='file') $detail+=cms_workspace_write_version_inside($db,$workspace,$node,1,$actor,(int)$ctx['owner_account_id'],$source,$mime);
    return cms_workspace_finish($db,$ctx,'node.create',$detail)+['node_id'=>$node,'node_revision'=>1];
}
function cms_workspace_save_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision,$source,string $mime): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);
    $row=cms_workspace_path($db,$ctx,$node);
    if ($row['kind']!=='file'||(int)$row['revision']!==$nodeRevision) throw new DomainException('Workspace file unavailable or changed.');
    cms_workspace_require($row['mask'],CMS_WS_EDIT);
    $v=cms_workspace_write_version_inside($db,$workspace,$node,(int)$row['head_version']+1,$actor,(int)$ctx['owner_account_id'],$source,$mime);
    if (cms_query($db,'UPDATE core_workspace_nodes SET head_version=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=?',
        [$v['version'],time(),$workspace,$node,$nodeRevision])->rowCount()!==1) throw new DomainException('Workspace file changed.');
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
    if (cms_query($db,'UPDATE core_workspace_nodes SET parent_id=?,name=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=?',
        [$parent===''?null:$parent,$name,time(),$workspace,$node,$nodeRevision])->rowCount()!==1) throw new DomainException('Workspace node changed.');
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
    if (cms_query($db,'UPDATE core_workspace_nodes SET deleted_at=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=?',
        [$restore?null:time(),time(),$workspace,$node,$nodeRevision])->rowCount()!==1) throw new DomainException('Workspace node changed.');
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
    $tree=cms_query($db,'WITH RECURSIVE tree(node_id,depth) AS (
        SELECT node_id,0 FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?
        UNION ALL SELECT n.node_id,t.depth+1 FROM core_workspace_nodes n JOIN tree t ON t.node_id=n.parent_id WHERE n.workspace_id=?
        ) SELECT node_id FROM tree ORDER BY depth DESC,node_id',[$workspace,$node,$workspace])->fetchAll(PDO::FETCH_COLUMN);
    // Parent restrictions and immutable versions remain in force. Only the
    // exact deleted subtree is removed; all operations share the transaction.
    foreach($tree as $id) {
        cms_query($db,'DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',[$workspace,$id]);
        cms_query($db,'DELETE FROM core_workspace_chunks WHERE workspace_id=? AND node_id=?',[$workspace,$id]);
        cms_query($db,'DELETE FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$workspace,$id]);
        cms_query($db,'DELETE FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$workspace,$id]);
    }
    return cms_workspace_finish($db,$ctx,'node.purge',['node_id'=>$node,'nodes'=>count($tree)])+['node_id'=>$node];
}
function cms_workspace_policy_read(PDO $db,int $actor,string $workspace,string $scope): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_policy_read($db,$actor,$workspace,$scope));
    $ctx=cms_workspace_context($db,$workspace,$actor);$row=cms_workspace_path($db,$ctx,$scope);
    if ($row['parent_id']!==null) throw new DomainException('Policy belongs to the first level.');
    cms_workspace_require($row['mask'],CMS_WS_SHARE);
    $policy=cms_workspace_policy_data($db,$workspace,$scope);
    return ['scope_id'=>$scope,'revision'=>(int)$ctx['revision'],'mask'=>$row['mask'],'policy'=>$policy,
        'targets'=>cms_workspace_policy_targets($db,$actor,$policy)];
}
function cms_workspace_policy_write_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,array $policy): array {
    $ctx=cms_workspace_guard($db,$actor,$workspace,$revision);$row=cms_workspace_path($db,$ctx,$scope);
    if ($row['parent_id']!==null) throw new DomainException('Policy belongs to the first level.');
    cms_workspace_require($row['mask'],CMS_WS_SHARE);
    $old=cms_workspace_policy_data($db,$workspace,$scope);$policy=cms_workspace_policy_validate($db,$policy);
    cms_workspace_require($row['mask'],cms_workspace_policy_union($old)|cms_workspace_policy_union($policy));
    cms_workspace_policy_store_inside($db,$workspace,$scope,$policy);
    return cms_workspace_finish($db,$ctx,'policy.write',['scope_id'=>$scope,'before'=>$old,'after'=>$policy])+['scope_id'=>$scope];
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
    $sql="WITH RECURSIVE tree(node_id,scope_id,label) AS (
        SELECT node_id,node_id,name FROM core_workspace_nodes WHERE workspace_id=? AND parent_id IS NULL AND kind='folder' AND deleted_at IS NULL AND node_id<>?
        UNION ALL SELECT n.node_id,t.scope_id,t.label||'/'||n.name FROM core_workspace_nodes n JOIN tree t ON t.node_id=n.parent_id
         WHERE n.workspace_id=? AND n.kind='folder' AND n.deleted_at IS NULL AND n.node_id<>?)
        SELECT node_id,scope_id,label FROM tree ORDER BY label,node_id";
    $unions=[];
    foreach(cms_query($db,$sql,[$workspace,$node,$workspace,$node]) as $p) {
        $scope=$p['scope_id'];$mask=$masks[$scope]??0;$cross=$scope!==$oldScope;
        if ($p['node_id']===($row['parent_id']??'')) {
            if (($mask&CMS_WS_READ)!==0) $out[]=['node_id'=>$p['node_id'],'label'=>$p['label'],'changes_scope'=>false];
            continue;
        }
        if (($mask&(CMS_WS_READ|CMS_WS_CREATE))!==(CMS_WS_READ|CMS_WS_CREATE)) continue;
        if ($cross) {
            if (!$canChange||($mask&CMS_WS_SHARE)===0) continue;
            $unions[$scope]??=cms_workspace_policy_union(cms_workspace_policy_data($db,$workspace,$scope));
            if (($row['mask']&$unions[$scope])!==$unions[$scope]) continue;
        }
        $out[]=['node_id'=>$p['node_id'],'label'=>$p['label'],'changes_scope'=>$cross];
    }
    return $out;
}
// Audiences and individual grants are edited independently. Both operations
// lower into the same validated policy replacement and workspace CAS.
function cms_workspace_audience_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,int $public,int $registered): array {
    $old=cms_workspace_policy_read($db,$actor,$workspace,$scope);
    return cms_workspace_policy_write_inside($db,$actor,$workspace,$revision,$scope,
        ['public_mask'=>$public,'registered_mask'=>$registered,'grants'=>$old['policy']['grants']]);
}
function cms_workspace_grant_key(array $grant): string {
    return json_encode([$grant['principal'],$grant['account_id'],$grant['site_group_id'],$grant['project_group_id'],$grant['role_id']],JSON_THROW_ON_ERROR);
}
function cms_workspace_grant_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,array $grant,bool $remove): array {
    $old=cms_workspace_policy_read($db,$actor,$workspace,$scope);
    $policy=$old['policy'];$key=cms_workspace_grant_key($grant);$found=false;
    $next=[];
    foreach($policy['grants'] as $g) {
        if (cms_workspace_grant_key($g)===$key) {
            $found=true;if (!$remove) $next[]=$grant;
        } else $next[]=$g;
    }
    if ($remove&&!$found) throw new DomainException('Workspace grant unavailable.');
    if (!$remove&&!$found) $next[]=$grant;
    $policy['grants']=$next;
    return cms_workspace_policy_write_inside($db,$actor,$workspace,$revision,$scope,$policy);
}
function cms_workspace_grant_login_inside(PDO $db,int $actor,string $workspace,int $revision,string $scope,string $login,int $mask): array {
    cms_workspace_policy_read($db,$actor,$workspace,$scope); // authorize before resolving the login
    require_once __DIR__.'/accounts.php';
    $login=cms_account_login(trim($login));
    $id=cms_query($db,'SELECT a.id FROM core_accounts a WHERE a.login=? AND a.email_checked=1 AND a.banned_until<=? AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)',[$login,time()])->fetchColumn();
    if ($id===false) throw new DomainException('Workspace account unavailable.');
    return cms_workspace_grant_inside($db,$actor,$workspace,$revision,$scope,
        ['principal'=>'account','account_id'=>(int)$id,'site_group_id'=>'','project_group_id'=>'','role_id'=>'','mask'=>$mask],false);
}
function cms_workspace_policy_targets(PDO $db,int $actor,array $policy): array {
    // No global account directory is exposed. Known grant targets may be
    // labelled for a share manager. New accounts are resolved by exact login.
    $labels=[];
    foreach($policy['grants'] as $grant) {
        $label=match($grant['principal']) {
            'account'=>cms_query($db,'SELECT login FROM core_accounts WHERE id=?',[$grant['account_id']])->fetchColumn(),
            'site_group'=>cms_query($db,'SELECT title FROM core_groups WHERE group_id=?',[$grant['site_group_id']])->fetchColumn(),
            'project_group'=>cms_query($db,'SELECT title FROM core_project_groups WHERE group_id=?',[$grant['project_group_id']])->fetchColumn(),
            'project_role'=>cms_query($db,'SELECT g.title||\' / \'||r.title FROM core_project_roles r JOIN core_project_groups g USING(group_id) WHERE r.group_id=? AND r.role_id=?',[$grant['project_group_id'],$grant['role_id']])->fetchColumn(),
        };
        $labels[]=$label===false?'':(string)$label;
    }
    $site=cms_query($db,'SELECT g.group_id,g.title FROM core_groups g JOIN core_account_groups m USING(group_id) WHERE m.account_id=? ORDER BY g.title,g.group_id',[$actor])->fetchAll();
    $projects=cms_query($db,"SELECT g.group_id,g.title FROM core_project_groups g JOIN core_project_members m USING(group_id)
        WHERE m.account_id=? AND m.state='active' AND g.state='active' ORDER BY g.title,g.group_id",[$actor])->fetchAll();
    $roles=cms_query($db,"SELECT r.group_id,r.role_id,g.title||' / '||r.title AS title FROM core_project_roles r JOIN core_project_groups g USING(group_id)
        JOIN core_project_members m USING(group_id) WHERE m.account_id=? AND m.state='active' AND g.state='active' ORDER BY g.title,r.title,r.role_id",[$actor])->fetchAll();
    return ['labels'=>$labels,'site_groups'=>$site,'projects'=>$projects,'roles'=>$roles];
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
    foreach($rows as $row) {
        $scopes=cms_query($db,'SELECT scope_id FROM core_workspace_grants WHERE workspace_id=? AND account_id=? ORDER BY scope_id',[$row['workspace_id'],$account])->fetchAll(PDO::FETCH_COLUMN);
        cms_query($db,'DELETE FROM core_workspace_grants WHERE workspace_id=? AND account_id=?',[$row['workspace_id'],$account]);
        cms_workspace_finish($db,$row+['actor'=>$admin],'account.removed',['account_id'=>$account,'scopes'=>$scopes]);
    }
    if ($owned) {
        // Ownership loss archives the namespace. Never erase shared bytes or history.
        $owned=cms_query($db,'SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=?',[$account])->fetch();
        cms_query($db,"UPDATE core_workspaces SET state='archived',owner_account_id=NULL WHERE workspace_id=?",[$owned['workspace_id']]);
        cms_workspace_finish($db,$owned+['actor'=>$admin],'owner.archived',['account_id'=>$account]);
    }
}
