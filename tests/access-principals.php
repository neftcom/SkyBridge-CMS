<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/access-principals.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');$db->exec(file_get_contents(__DIR__.'/access-principals.sql'));}
$n=0;
function ck(bool $b,string $label): void {global $n;if (!$b) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'reject');return;}throw new RuntimeException('Unexpected acceptance');}
function grant(string $kind,int $a=0,string $s='',string $p='',string $r=''): array {return ['principal'=>$kind,'account_id'=>$a,'site_group_id'=>$s,'project_group_id'=>$p,'role_id'=>$r];}
$old="((a.principal='account' AND a.account_id=?) OR (a.principal='site_group' AND EXISTS(SELECT 1 FROM core_account_groups s WHERE s.group_id=a.site_group_id AND s.account_id=?)) OR (a.principal IN ('project_group','project_role') AND EXISTS(SELECT 1 FROM core_project_members m JOIN core_project_groups g USING(group_id) WHERE m.group_id=a.project_group_id AND m.account_id=? AND m.state='active' AND g.state='active' AND (a.principal='project_group' OR EXISTS(SELECT 1 FROM core_project_member_roles r WHERE r.group_id=m.group_id AND r.account_id=m.account_id AND r.role_id=a.role_id)))))";
foreach([1,2,3,4,5,6,99] as $actor) {
    foreach(['w','x'] as $w) {
        $args=[$w,$actor,$actor,$actor];
        $before=cms_query($db,"SELECT id FROM grants a WHERE workspace_id=? AND $old ORDER BY id",$args)->fetchAll();
        $after=cms_query($db,'SELECT id FROM grants a WHERE workspace_id=? AND '.cms_access_principal_match_sql().' ORDER BY id',$args)->fetchAll();
        ck($before===$after,'equivalence grant matching');
    }
    $before=cms_query($db,"SELECT DISTINCT p.permission FROM core_role_permissions p WHERE EXISTS(SELECT 1 FROM core_account_roles ar WHERE ar.account_id=? AND ar.role_id=p.role_id) OR EXISTS(SELECT 1 FROM core_account_groups ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE ag.account_id=? AND gr.role_id=p.role_id) ORDER BY permission",[$actor,$actor])->fetchAll();
    $after=cms_query($db,"SELECT DISTINCT p.permission FROM core_role_permissions p WHERE p.role_id IN (SELECT role_id FROM core_account_roles WHERE account_id=? UNION SELECT gr.role_id FROM (".cms_access_memberships_sql('site','?').") ag JOIN core_group_roles gr ON gr.group_id=ag.group_id) ORDER BY permission",[$actor,$actor])->fetchAll();
    ck($before===$after,'equivalence global role projection');
    $before=cms_query($db,"SELECT g.group_id,g.title FROM core_project_groups g JOIN core_project_members m USING(group_id) WHERE m.account_id=? AND m.state='active' AND g.state='active' ORDER BY g.title,g.group_id",[$actor])->fetchAll();
    ck($before===cms_access_group_catalog($db,'project',$actor),'equivalence project catalog');
    $before=cms_query($db,"SELECT g.group_id,g.title FROM core_groups g JOIN core_account_groups m USING(group_id) WHERE m.account_id=? ORDER BY g.title,g.group_id",[$actor])->fetchAll();
    ck($before===cms_access_group_catalog($db,'site',$actor),'equivalence site catalog');
    $before=cms_query($db,"SELECT r.group_id,r.role_id,g.title||' / '||r.title AS title FROM core_project_roles r JOIN core_project_groups g USING(group_id) JOIN core_project_members m USING(group_id) WHERE m.account_id=? AND m.state='active' AND g.state='active' ORDER BY g.title,r.title,r.role_id",[$actor])->fetchAll();
    ck($before===cms_access_project_role_catalog($db,$actor),'equivalence role catalog');
    $map=cms_access_project_grant_map($db,$actor);
    foreach(['a','b','c','missing'] as $g) {
        $before=array_column(cms_query($db,'SELECT permission FROM core_project_grant_candidates WHERE group_id=? AND account_id=? AND banned_until<=? ORDER BY permission',[$g,$actor,time()])->fetchAll(),'permission');
        ck($before===($map[$g]??[]),'batch ceilings');
        ck(($map[$g]??[])===(cms_access_project_grant_map($db,$actor,$g)[$g]??[]),'single ceiling');
    }
}
foreach([[grant('account',2),'bob'],[grant('account',5),'banned'],[grant('account',6),null],[grant('account',99),null],[grant('site_group',0,'staff'),'Staff'],[grant('site_group',0,'missing'),null],[grant('project_group',0,'','c'),'Archived'],[grant('project_group',0,'','missing'),null],[grant('project_role',0,'','a','reader'),'Alpha / Reader'],[grant('project_role',0,'','b','reader'),'Beta / Reader'],[grant('project_role',0,'','a','missing'),null]] as [$grant,$label]) {
    ck(cms_access_principal_label($db,$grant)===$label,'principal label');
    ck(cms_access_principal_key($grant)===cms_access_principal_key($grant+['mask'=>127]),'identity independent of mask');
}
foreach([grant('account',0),grant('account',2,'staff'),grant('project_role',0,'','a'),grant('project_group',0,'','a','reader'),grant('site_group',0,'staff','a'),grant('unknown')] as $g) reject(fn()=>cms_access_principal_key($g));
reject(fn()=>cms_access_memberships_sql('site','a.id OR 1=1'));
reject(fn()=>cms_access_memberships_sql('unknown','?'));
reject(fn()=>cms_access_group_catalog($db,'project'));
ck(array_column(cms_access_role_catalog($db,'a'),'role_id')===['reader','writer'],'role catalog scope');
ck(array_column(cms_access_role_catalog($db),'role_id')===['editor','member'],'site role catalog');
ck(array_column(cms_access_group_catalog($db,'site'),'group_id')===['members','staff'],'admin catalog');
foreach(['a.id','(SELECT id FROM eligible)'] as $expr) {
    $prefix=$expr==='a.id'?'SELECT a.id,(SELECT count(*) FROM (':'WITH eligible(id) AS (VALUES(2)) SELECT 2 AS id,(SELECT count(*) FROM (';
    $suffix=$expr==='a.id'?')) AS total FROM core_accounts a WHERE a.id=2':')) AS total';
    ck(cms_query($db,$prefix.cms_access_memberships_sql('site',$expr).$suffix)->fetchAll()===[['id'=>2,'total'=>2]],'correlated membership expression');
}
echo "PASS: $n principal projections, matching and catalog checks.\n";
