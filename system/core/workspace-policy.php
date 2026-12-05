<?php
require_once __DIR__.'/project-groups.php';
require_once dirname(__DIR__).'/storage/file-identity.php';

// Local capabilities are ceilings, resource grants select the actual audience.
// The numeric mask is internal and has no relationship to site content ACLs.
const CMS_WS_READ=1;
const CMS_WS_DOWNLOAD=2;
const CMS_WS_CREATE=4;
const CMS_WS_EDIT=8;
const CMS_WS_MOVE=16;
const CMS_WS_DELETE=32;
const CMS_WS_SHARE=64;
const CMS_WS_ALL=127;
function cms_workspace_bits(array $permissions): int {
    $map=['project.files.read'=>CMS_WS_READ,'project.files.download'=>CMS_WS_DOWNLOAD,
        'project.files.create'=>CMS_WS_CREATE,'project.files.edit'=>CMS_WS_EDIT,
        'project.files.rename'=>CMS_WS_MOVE,'project.files.delete'=>CMS_WS_DELETE,'project.files.share'=>CMS_WS_SHARE];
    $mask=0;foreach($permissions as $permission) $mask|=$map[$permission]??0;
    return $mask;
}
function cms_workspace_require(int $mask,int $wanted): void {
    if (($mask&$wanted)!==$wanted) throw new DomainException('Workspace resource access denied.');
}
function cms_workspace_context_row(array $row,?int $actor,bool $valid,bool $private): array {
    $owner=$private&&(int)$row['owner_account_id']===$actor;
    return $row+['actor'=>$actor,'valid'=>$valid,'private'=>$private,'owner'=>$owner,'root_create'=>$owner];
}
function cms_workspace_context(PDO $db,string $workspace,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('File snapshot required.');
    $row=cms_query($db,"SELECT workspace_id,owner_account_id,revision FROM core_workspaces WHERE workspace_id=? AND state='active'",[cms_file_id128($workspace)])->fetch();
    if (!$row) throw new DomainException('File resource unavailable.');
    $valid=$actor!==null&&cms_access_public_actor($db,$actor);
    $private=$valid&&cms_access_allowed($db,$actor,'files.private');
    return cms_workspace_context_row($row,$actor,$valid,$private);
}
// All contexts belong to one actor in the same live transaction. A candidate
// namespace is never an authorization; apply exactly the scalar policy.
function cms_workspace_masks_many(PDO $db,array $contexts,?string $scope=null): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    if (!$contexts) return [];
    $first=reset($contexts);$actor=$first['actor'];$valid=$first['valid'];$private=$first['private'];
    $out=[];$ceilings=null;$bits=[];
    foreach($contexts as $id=>$ctx) {
        if ($ctx['workspace_id']!==$id||$ctx['actor']!==$actor||$ctx['valid']!==$valid||$ctx['private']!==$private)
            throw new LogicException('Mixed workspace actor contexts.');
        $out[$id]=[];
    }
    foreach(array_chunk(array_keys($contexts),400) as $ids) {
        $args=$ids;$where='workspace_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
        if ($scope!==null) {$where.=' AND scope_id=?';$args[]=cms_file_id128($scope);}
        $public=[];
        foreach(cms_query($db,'SELECT workspace_id,scope_id,public_mask,registered_mask FROM core_workspace_policies WHERE '.$where,$args) as $p) {
            $w=$p['workspace_id'];$id=$p['scope_id'];
            $public[$w][$id]=$actor===null||$valid?(int)$p['public_mask']:0;
            $out[$w][$id]=$private?((int)$p['registered_mask']|($contexts[$w]['owner']?CMS_WS_ALL:0)):0;
        }
        if ($private) {
            $sql='SELECT workspace_id,scope_id,project_group_id,mask FROM core_workspace_grants a WHERE '.$where.' AND '.cms_access_principal_match_sql();
            foreach(cms_query($db,$sql,[...$args,$actor,$actor,$actor]) as $grant) {
                $mask=(int)$grant['mask'];
                if ($grant['project_group_id']!==null) {
                    $g=$grant['project_group_id'];
                    $ceilings??=cms_access_project_grant_map($db,$actor);
                    $bits[$g]??=cms_workspace_bits($ceilings[$g]??[]);
                    $mask&=$bits[$g];
                }
                $out[$grant['workspace_id']][$grant['scope_id']]|=$mask;
            }
        }
        // Public access is independent; group ceilings narrow only their grants.
        foreach($public as $w=>$scopes) foreach($scopes as $id=>$mask) $out[$w][$id]|=$mask;
    }
    return $out;
}
function cms_workspace_masks(PDO $db,array $ctx,?string $scope=null): array {
    return cms_workspace_masks_many($db,[$ctx['workspace_id']=>$ctx],$scope)[$ctx['workspace_id']];
}
function cms_workspace_mask(PDO $db,array $ctx,string $scope): int {
    $masks=cms_workspace_masks($db,$ctx,$scope);
    if (!array_key_exists($scope,$masks)) throw new RuntimeException('Workspace policy missing.');
    return $masks[$scope];
}
function cms_workspace_policy_catalog(PDO $db,string $workspace,?string $scope=null): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    $where='workspace_id=?';$args=[$workspace];
    if ($scope!==null) {$where.=' AND scope_id=?';$args[]=$scope;}
    $out=[];
    foreach(cms_query($db,'SELECT scope_id,public_mask,registered_mask FROM core_workspace_policies WHERE '.$where,$args) as $row)
        $out[$row['scope_id']]=['public_mask'=>(int)$row['public_mask'],'registered_mask'=>(int)$row['registered_mask'],'grants'=>[]];
    if (!$out) return $out;
    foreach(cms_query($db,'SELECT scope_id,principal,account_id,site_group_id,project_group_id,role_id,mask
        FROM core_workspace_grants WHERE '.$where.' ORDER BY scope_id,principal,account_id,site_group_id,project_group_id,role_id',$args) as $g)
        $out[$g['scope_id']]['grants'][]=['principal'=>$g['principal'],'account_id'=>(int)($g['account_id']??0),
            'site_group_id'=>$g['site_group_id']??'','project_group_id'=>$g['project_group_id']??'','role_id'=>$g['role_id']??'','mask'=>(int)$g['mask']];
    return $out;
}
function cms_workspace_policy_data(PDO $db,string $workspace,string $scope): array {
    return cms_workspace_policy_catalog($db,$workspace,$scope)[$scope]??throw new RuntimeException('Workspace policy missing.');
}
function cms_workspace_policy_unions(PDO $db,string $workspace): array {
    return array_map('cms_workspace_policy_union',cms_workspace_policy_catalog($db,$workspace));
}
function cms_workspace_policy_union(array $policy): int {
    $mask=$policy['public_mask']|$policy['registered_mask'];
    foreach($policy['grants'] as $g) $mask|=$g['mask'];
    return $mask;
}
function cms_workspace_policy_validate(PDO $db,array $policy): array {
    if (array_diff_key($policy,array_flip(['public_mask','registered_mask','grants']))||count($policy)!==3)
        throw new InvalidArgumentException('Invalid workspace policy.');
    foreach(['public_mask'=>3,'registered_mask'=>63] as $key=>$max)
        if (!is_int($policy[$key])||$policy[$key]<0||$policy[$key]>$max) throw new InvalidArgumentException('Invalid workspace audience mask.');
    if (!is_array($policy['grants'])||!array_is_list($policy['grants'])) throw new InvalidArgumentException('Invalid workspace grant list.');
    $seen=[];
    foreach($policy['grants'] as $grant) {
        if (!is_array($grant)||count($grant)!==6||array_diff_key($grant,array_flip(['principal','account_id','site_group_id','project_group_id','role_id','mask']))||
            !is_string($grant['principal'])||!is_int($grant['account_id'])||!is_string($grant['site_group_id'])||
            !is_string($grant['project_group_id'])||!is_string($grant['role_id'])||!is_int($grant['mask'])||$grant['mask']<1||$grant['mask']>CMS_WS_ALL)
            throw new InvalidArgumentException('Invalid workspace grant.');
        $key=cms_access_principal_key($grant);
        if (isset($seen[$key])) throw new InvalidArgumentException('Duplicate workspace grant.');
        $seen[$key]=true;
    }
    if (in_array(null,cms_access_principal_labels($db,$policy['grants']),true))
        throw new DomainException('Workspace grant principal unavailable.');
    return $policy;
}
// Trusted callers already checked the live source policy and delegation
// ceiling. Replacing rows is atomic; the surrounding workspace CAS is shared.
function cms_workspace_policy_store_inside(PDO $db,string $workspace,string $scope,array $policy): void {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask) VALUES(?,?,?,?)
        ON CONFLICT(workspace_id,scope_id) DO UPDATE SET public_mask=excluded.public_mask,registered_mask=excluded.registered_mask',
        [$workspace,$scope,$policy['public_mask'],$policy['registered_mask']]);
    cms_query($db,'DELETE FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$workspace,$scope]);
    $rows=[];
    foreach($policy['grants'] as $g) $rows[]=[$workspace,$scope,$g['principal'],$g['account_id']?:null,$g['site_group_id']?:null,$g['project_group_id']?:null,$g['role_id']?:null,$g['mask']];
    cms_insert_batches($db,'INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,site_group_id,project_group_id,role_id,mask) VALUES',$rows);
}
