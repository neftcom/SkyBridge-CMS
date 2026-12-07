<?php
require_once __DIR__.'/workspace-operations.php';
require_once __DIR__.'/workspace-policy-operations.php';
require_once __DIR__.'/workspace-lifecycle.php';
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
