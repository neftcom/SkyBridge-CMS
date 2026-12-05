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
    $row=cms_resource_workspace_subject($db,cms_file_id128($workspace),$actor);
    if (!$row) throw new DomainException('File resource unavailable.');
    $valid=(bool)$row['actor_valid'];$private=(bool)$row['actor_allowed'];
    unset($row['actor_valid'],$row['actor_allowed']);
    return cms_workspace_context_row($row,$actor,$valid,$private);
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
        $out[$g['scope_id']]['grants'][]=cms_access_workspace_grant_row($g);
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
        ON CONFLICT(workspace_id,scope_id) DO UPDATE SET public_mask=excluded.public_mask,registered_mask=excluded.registered_mask
        WHERE core_workspace_policies.public_mask<>excluded.public_mask OR core_workspace_policies.registered_mask<>excluded.registered_mask',
        [$workspace,$scope,$policy['public_mask'],$policy['registered_mask']]);
    cms_access_workspace_grants_replace_inside($db,$workspace,$scope,$policy['grants']);
}
