<?php
require_once __DIR__.'/project-groups.php';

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
function cms_workspace_id(string $id): string {
    if (!preg_match('/^[0-9a-f]{32}$/D',$id)) throw new InvalidArgumentException('Invalid workspace identity.');
    return $id;
}
function cms_workspace_require(int $mask,int $wanted): void {
    if (($mask&$wanted)!==$wanted) throw new DomainException('Workspace resource access denied.');
}
function cms_workspace_context(PDO $db,string $workspace,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    $row=cms_query($db,"SELECT w.workspace_id,w.title,w.group_id,w.revision,g.owner_account_id,g.visibility AS group_visibility
        FROM core_workspaces w JOIN core_project_groups g USING(group_id)
        WHERE w.workspace_id=? AND g.state='active'",[cms_workspace_id($workspace)])->fetch();
    if (!$row) throw new DomainException('Workspace unavailable.');
    $valid=$actor!==null&&cms_access_current($db,$actor)&&!cms_access_owner($db,$actor);
    $private=$valid&&cms_access_allowed($db,$actor,'files.private');
    $member=$private?cms_query($db,'SELECT state FROM core_project_members WHERE group_id=? AND account_id=?',[$row['group_id'],$actor])->fetchColumn():false;
    $local=$member==='active'?cms_workspace_bits(cms_project_grants($db,$row['group_id'],$actor)):0;
    return $row+['actor'=>$actor,'valid'=>$valid,'private'=>$private,'member'=>$member,'local'=>$local,
        'owner'=>$private&&$member==='active'&&(int)$row['owner_account_id']===$actor,
        'root_create'=>$private&&$member==='active'&&($local&CMS_WS_CREATE)!==0,
        'show_metadata'=>$member==='active'||$row['group_visibility']==='public'];
}
// Read policy rows and matching principal grants once per workspace/selection.
// The local group's own role ceiling cannot be bypassed via a site group or
// a grant to another project. External project grants have their own ceiling.
function cms_workspace_masks(PDO $db,array $ctx,?string $scope=null): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    $where='workspace_id=?';$args=[$ctx['workspace_id']];
    if ($scope!==null) {$where.=' AND scope_id=?';$args[]=cms_workspace_id($scope);}
    $masks=[];$public=[];
    foreach(cms_query($db,'SELECT scope_id,public_mask,registered_mask,member_mask FROM core_workspace_policies WHERE '.$where,$args) as $p) {
        $id=$p['scope_id'];
        // A supplied but ineligible account never gains a private grant.
        $public[$id]=$ctx['actor']===null||$ctx['valid']?(int)$p['public_mask']:0;
        $masks[$id]=$ctx['private']?((int)$p['registered_mask']|($ctx['member']==='active'?(int)$p['member_mask']:0)|($ctx['owner']?CMS_WS_ALL:0)):0;
    }
    if ($ctx['private']) {
        $actor=$ctx['actor'];
        $sql="SELECT scope_id,principal,project_group_id,mask FROM core_workspace_grants a WHERE ".$where."
            AND ((a.principal='account' AND a.account_id=?)
             OR (a.principal='site_group' AND EXISTS(SELECT 1 FROM core_account_groups s WHERE s.group_id=a.site_group_id AND s.account_id=?))
             OR (a.principal IN ('project_group','project_role') AND EXISTS(
                 SELECT 1 FROM core_project_members m JOIN core_project_groups g USING(group_id)
                 WHERE m.group_id=a.project_group_id AND m.account_id=? AND m.state='active' AND g.state='active'
                 AND (a.principal='project_group' OR EXISTS(SELECT 1 FROM core_project_member_roles r
                    WHERE r.group_id=m.group_id AND r.account_id=m.account_id AND r.role_id=a.role_id)))))";
        $ceilings=[$ctx['group_id']=>$ctx['local']];
        foreach(cms_query($db,$sql,[...$args,$actor,$actor,$actor]) as $grant) {
            $mask=(int)$grant['mask'];
            if ($grant['project_group_id']!==null) {
                $g=$grant['project_group_id'];
                $ceilings[$g]??=cms_workspace_bits(cms_project_grants($db,$g,$actor));
                $mask&=$ceilings[$g];
            }
            $masks[$grant['scope_id']]|=$mask;
        }
    }
    // A pending invitation is not a membership grant. Public read/download
    // remains independently available to any eligible viewer.
    $ceiling=$ctx['member']===false?CMS_WS_ALL:$ctx['local'];
    foreach($masks as $id=>&$mask) $mask=$public[$id]|($mask&$ceiling);
    unset($mask);return $masks;
}
function cms_workspace_mask(PDO $db,array $ctx,string $scope): int {
    $masks=cms_workspace_masks($db,$ctx,$scope);
    if (!array_key_exists($scope,$masks)) throw new RuntimeException('Workspace policy missing.');
    return $masks[$scope];
}
function cms_workspace_policy_data(PDO $db,string $workspace,string $scope): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    $row=cms_query($db,'SELECT public_mask,registered_mask,member_mask FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',[$workspace,$scope])->fetch();
    if (!$row) throw new RuntimeException('Workspace policy missing.');
    $row=array_map('intval',$row);$row['grants']=[];
    foreach(cms_query($db,'SELECT principal,account_id,site_group_id,project_group_id,role_id,mask
        FROM core_workspace_grants WHERE workspace_id=? AND scope_id=? ORDER BY principal,account_id,site_group_id,project_group_id,role_id',[$workspace,$scope]) as $g)
        $row['grants'][]=['principal'=>$g['principal'],'account_id'=>(int)($g['account_id']??0),
            'site_group_id'=>$g['site_group_id']??'','project_group_id'=>$g['project_group_id']??'','role_id'=>$g['role_id']??'','mask'=>(int)$g['mask']];
    return $row;
}
function cms_workspace_policy_union(array $policy): int {
    $mask=$policy['public_mask']|$policy['registered_mask']|$policy['member_mask'];
    foreach($policy['grants'] as $g) $mask|=$g['mask'];
    return $mask;
}
function cms_workspace_policy_validate(PDO $db,array $policy): array {
    if (array_diff_key($policy,array_flip(['public_mask','registered_mask','member_mask','grants']))||count($policy)!==4)
        throw new InvalidArgumentException('Invalid workspace policy.');
    foreach(['public_mask'=>3,'registered_mask'=>63,'member_mask'=>127] as $key=>$max)
        if (!is_int($policy[$key])||$policy[$key]<0||$policy[$key]>$max) throw new InvalidArgumentException('Invalid workspace audience mask.');
    if (!is_array($policy['grants'])||!array_is_list($policy['grants'])) throw new InvalidArgumentException('Invalid workspace grant list.');
    $seen=[];
    foreach($policy['grants'] as $grant) {
        if (!is_array($grant)||count($grant)!==6||array_diff_key($grant,array_flip(['principal','account_id','site_group_id','project_group_id','role_id','mask']))||
            !is_string($grant['principal'])||!is_int($grant['account_id'])||!is_string($grant['site_group_id'])||
            !is_string($grant['project_group_id'])||!is_string($grant['role_id'])||!is_int($grant['mask'])||$grant['mask']<1||$grant['mask']>CMS_WS_ALL)
            throw new InvalidArgumentException('Invalid workspace grant.');
        $a=$grant['account_id'];$s=$grant['site_group_id'];$p=$grant['project_group_id'];$r=$grant['role_id'];
        $valid=match($grant['principal']) {
            'account'=>$a>0&&$s===''&&$p===''&&$r===''&&cms_query($db,'SELECT 1 FROM core_accounts WHERE id=? AND NOT EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=?)',[$a,$a])->fetchColumn()!==false,
            'site_group'=>$a===0&&$s!==''&&$p===''&&$r===''&&cms_query($db,'SELECT 1 FROM core_groups WHERE group_id=?',[$s])->fetchColumn()!==false,
            'project_group'=>$a===0&&$s===''&&$p!==''&&$r===''&&cms_query($db,"SELECT 1 FROM core_project_groups WHERE group_id=? AND state='active'",[$p])->fetchColumn()!==false,
            'project_role'=>$a===0&&$s===''&&$p!==''&&$r!==''&&cms_query($db,"SELECT 1 FROM core_project_roles r JOIN core_project_groups g USING(group_id) WHERE r.group_id=? AND r.role_id=? AND g.state='active'",[$p,$r])->fetchColumn()!==false,
            default=>false
        };
        if (!$valid) throw new DomainException('Workspace grant principal unavailable.');
        $key=json_encode([$grant['principal'],$a,$s,$p,$r],JSON_THROW_ON_ERROR);
        if (isset($seen[$key])) throw new InvalidArgumentException('Duplicate workspace grant.');
        $seen[$key]=true;
    }
    return $policy;
}
// Trusted callers already checked the live source policy and delegation
// ceiling. Replacing rows is atomic; the surrounding workspace CAS is shared.
function cms_workspace_policy_store_inside(PDO $db,string $workspace,string $scope,array $policy): void {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask,member_mask) VALUES(?,?,?,?,?)
        ON CONFLICT(workspace_id,scope_id) DO UPDATE SET public_mask=excluded.public_mask,registered_mask=excluded.registered_mask,member_mask=excluded.member_mask',
        [$workspace,$scope,$policy['public_mask'],$policy['registered_mask'],$policy['member_mask']]);
    cms_query($db,'DELETE FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$workspace,$scope]);
    $rows=[];
    foreach($policy['grants'] as $g) $rows[]=[$workspace,$scope,$g['principal'],$g['account_id']?:null,$g['site_group_id']?:null,$g['project_group_id']?:null,$g['role_id']?:null,$g['mask']];
    cms_insert_batches($db,'INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,site_group_id,project_group_id,role_id,mask) VALUES',$rows);
}
