<?php
// Internal companion of workspaces.php; loaded by its existing entry.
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
