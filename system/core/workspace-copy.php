<?php
// This is an account operation, not a bypass around publication policy.
require_once __DIR__.'/workspaces.php';

// A different explicit audience requires a deliberate delegation. A user's
// private destination needs only the right to download the original.
function cms_workspace_copy_audience(PDO $db,array $sourceCtx,array $source,array $destCtx,?array $dest,?callable $readUnion=null): bool {
    if ($dest!==null&&($dest['mask']&(CMS_WS_READ|CMS_WS_CREATE))!==(CMS_WS_READ|CMS_WS_CREATE))
        throw new DomainException('Copy destination unavailable.');
    if ($dest!==null&&$sourceCtx['workspace_id']===$destCtx['workspace_id']&&$source['scope_id']===$dest['scope_id']) return false;
    $union=$dest===null?0:($readUnion===null?cms_workspace_policy_union(cms_workspace_policy_data($db,$destCtx['workspace_id'],$dest['scope_id'])):$readUnion($dest['scope_id']));
    if ($destCtx['owner']&&$union===0) return false;
    cms_workspace_require($source['mask'],CMS_WS_SHARE|$union);
    if ($dest!==null) cms_workspace_require($dest['mask'],CMS_WS_SHARE);
    return true;
}
function cms_workspace_copy_inside(PDO $db,int $actor,string $workspace,int $revision,string $node,int $nodeRevision,string $destination,int $destinationRevision,string $parent,string $name,bool $confirm): array {
    $sourceCtx=cms_workspace_guard($db,$actor,$workspace,$revision);
    $source=cms_workspace_path($db,$sourceCtx,$node);
    if ((int)$source['revision']!==$nodeRevision) throw new DomainException('Copy source changed.');
    cms_workspace_require($source['mask'],CMS_WS_READ|CMS_WS_DOWNLOAD);
    $name=cms_workspace_name($name);
    // Freeze the source tree before creating anything; hidden descendants of
    // trash never enter the copy, even when their own deleted_at is NULL.
    $tree=cms_file_tree_from_rows(cms_workspace_tree_rows($db,$workspace,$node),$node);
    $destCtx=cms_workspace_create_context_inside($db,$actor,$destination,$destinationRevision,$parent);
    $destination=$destCtx['workspace_id'];
    if ($workspace===$destination&&in_array($parent,array_column($tree,'node_id'),true)) throw new DomainException('Copy destination is inside the source.');
    $dest=cms_workspace_parent_for_create($db,$destCtx,$parent);
    if (cms_workspace_copy_audience($db,$sourceCtx,$source,$destCtx,$dest)&&!$confirm)
        throw new DomainException('Confirm the destination audience.');
    $map=[];$files=[];$count=0;$bytes=0;$newRoot=null;
    foreach($tree as $row) {
        $id=$row['node_id'];$root=$id===$node;
        if ($row['deleted_at']!==null||(!$root&&!isset($map[$row['parent_id']]))) continue;
        $newParent=$root?$parent:$map[$row['parent_id']];
        $new=cms_file_record_insert_inside($db,$destination,$newParent,$root?$name:$row['name'],$row['kind']);
        $map[$id]=$new;++$count;
        if ($root) {
            $newRoot=$new;
            if ($parent==='') cms_workspace_policy_store_inside($db,$destination,$new,['public_mask'=>0,'registered_mask'=>0,'grants'=>[]]);
        }
        if ($row['kind']==='file') $files[$id]=$new;
    }
    if ($files) {
        $budget=cms_workspace_storage_limits($db,$actor,(int)$destCtx['owner_account_id']);
        $receipts=cms_file_record_copy_many_inside($db,$workspace,$destination,$files,$actor,$budget['remaining'],$budget['per_file']);
        foreach($receipts as $receipt) $bytes+=$receipt['bytes'];
    }
    if ($newRoot===null) throw new DomainException('Copy source unavailable.');
    return cms_workspace_finish($db,$destCtx,'node.copy',['node_id'=>$newRoot,'source_workspace'=>$workspace,'source_node'=>$node,'parent_id'=>$parent,'nodes'=>$count,'bytes'=>$bytes])+['node_id'=>$newRoot,'node_revision'=>1];
}
// Return only folders with current create/read authority. Candidate labels
// are derived from the same authorized roots and inherited masks as browsing.
function cms_workspace_copy_destinations(PDO $db,int $actor,string $workspace,string $node): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_copy_destinations($db,$actor,$workspace,$node));
    $sourceCtx=cms_workspace_context($db,$workspace,$actor);
    $source=cms_workspace_path($db,$sourceCtx,$node);
    cms_workspace_require($source['mask'],CMS_WS_READ|CMS_WS_DOWNLOAD);
    $root=cms_workspace_root($db,$actor,false);$out=[];
    $ids=array_values(array_unique(array_filter([$root['workspace_id'],...array_column($root['items'],'workspace_id')],static fn($id)=>$id!=='')));
    if ($root['workspace_id']===''&&$root['can_create']) $out[]=['workspace_id'=>'','revision'=>1,'parent_id'=>'','label'=>'','changes_scope'=>false];
    foreach($ids as $id) {
        $ctx=cms_workspace_context($db,$id,$actor);
        if (!$ctx['private']) continue;
        $rev=(int)$ctx['revision'];
        if ($ctx['root_create']) $out[]=['workspace_id'=>$id,'revision'=>$rev,'parent_id'=>'','label'=>'','changes_scope'=>false];
        $masks=cms_workspace_masks($db,$ctx);
        $folders=cms_file_tree_from_rows(cms_workspace_tree_rows($db,$id,null,$id===$workspace?$node:null,true),null,false,true);
        $unions=null;
        $readUnion=static function(string $scope) use($db,$id,&$unions): int {
            $unions??=cms_workspace_policy_unions($db,$id);
            return $unions[$scope]??throw new RuntimeException('Workspace policy missing.');
        };
        foreach($folders as $folder) {
            $dest=['scope_id'=>$folder['tree_scope'],'mask'=>$masks[$folder['tree_scope']]??0];
            try {$change=cms_workspace_copy_audience($db,$sourceCtx,$source,$ctx,$dest,$readUnion);}
            catch(DomainException $e) {continue;}
            $out[]=['workspace_id'=>$id,'revision'=>$rev,'parent_id'=>$folder['node_id'],'label'=>$folder['tree_path'],'changes_scope'=>$change];
        }
    }
    usort($out,static fn(array $a,array $b)=>strcmp($a['label'],$b['label'])?:strcmp($a['workspace_id'],$b['workspace_id'])?:strcmp($a['parent_id'],$b['parent_id']));
    return $out;
}
