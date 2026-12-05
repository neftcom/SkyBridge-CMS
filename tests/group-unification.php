<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/project-groups.php';
require_once dirname(__DIR__).'/system/core/backup-selection-format.php';
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function gu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function gu_reject(callable $fn): void {try {$fn();}catch(PDOException|DomainException|InvalidArgumentException $e){gu_check(true,'rejected');return;}throw new LogicException('Invalid group mutation accepted.');}
function gu_tx(PDO $db,callable $fn): mixed {return cms_transaction($db,$fn);}
foreach(range(1,5) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'fixture'.$i,'fixture'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,5)');
cms_access_initialize($db);
$id=str_repeat('a',32);
gu_tx($db,static function(PDO $db) use($id) {
    cms_group_record_create_inside($db,'site',$id,'Same id site',500);
    cms_group_record_create_inside($db,'project',$id,'Same id project',owner:1,created:1);
    CmsMembershipStore::coreProject()->changeInside($db,$id,1,'join',now:1);
    cms_access_relation_replace_inside($db,'site.account.groups',[2],[$id]);
    cms_access_relation_replace_inside($db,'site.group.roles',[$id],['member']);
    cms_access_named_role_save_inside($db,$id,'reader','Read',0,['project.files.read']);
    CmsMembershipStore::coreProject()->changeInside($db,$id,3,'invite',1);
    cms_access_relation_replace_inside($db,'project.member.roles',[$id,3],['reader']);
});
foreach(['core_group_records','core_group_memberships'] as $table)
    gu_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$table])->fetchColumn()==='table','physical catalog');
foreach(['core_groups','core_project_groups','core_account_groups','core_project_members'] as $view) {
    gu_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$view])->fetchColumn()==='view','read projection');
    gu_reject(fn()=>cms_query($db,"DELETE FROM $view"));
}
gu_check(cms_access_quota($db,2)===500&&cms_access_quota($db,1)===0,'project not site quota');
gu_check(cms_access_role_grants($db,2)===['files.private','page.restricted']||cms_access_role_grants($db,2)===['page.restricted','files.private'],'site grant retained');
gu_check(cms_project_grants($db,$id,2)===[]&&cms_project_grants($db,$id,3)===[],'site member and invited project member lack project rights');
gu_check(cms_access_relation_values($db,'site.account.groups',[2])===[$id],'site relation scoped');
gu_check(count(cms_access_group_catalog($db,'project',1))===1&&cms_access_group_catalog($db,'site',1)===[],'owner does not inherit site group');
gu_tx($db,fn()=>CmsMembershipStore::coreProject()->changeInside($db,$id,3,'accept',now:2));
gu_check(cms_project_grants($db,$id,3)===['project.files.read']&&cms_access_quota($db,3)===0,'accept only project rights');
$siteKey=['site_group_id'=>$id];$projectKey=['project_group_id'=>$id];
$site=cms_backup_external_identity($db,'core_group_records',$siteKey);$project=cms_backup_external_identity($db,'core_group_records',$projectKey);
gu_check(is_string($site)&&is_string($project)&&$site!==$project,'external typed identity');
gu_check(cms_backup_external_identity($db,'core_group_records',['group_id'=>$id])===null,'untyped identity denied');
gu_tx($db,fn()=>cms_group_record_update_inside($db,'site',$id,['title'=>'Site revised'],1,true));
gu_check(cms_backup_external_identity($db,'core_group_records',$siteKey)!==$site&&cms_backup_external_identity($db,'core_group_records',$projectKey)===$project,'revision only in selected scope');
gu_reject(fn()=>gu_tx($db,fn()=>cms_group_record_update_inside($db,'site',$id,['title'=>'Stale'],1,true)));
gu_reject(fn()=>gu_tx($db,fn()=>cms_group_record_update_inside($db,'site',$id,['owner_account_id'=>3])));
gu_reject(fn()=>cms_query($db,"UPDATE core_group_records SET kind='site' WHERE kind='project' AND group_id=?",[$id]));
gu_reject(fn()=>cms_query($db,"UPDATE core_group_memberships SET state='invited' WHERE kind='site' AND group_id=? AND account_id=2",[$id]));
gu_reject(fn()=>gu_tx($db,fn()=>CmsMembershipStore::coreProject()->changeInside($db,$id,1,'leave')));
gu_check(count(cms_project_grants($db,$id,1))===15,'owner still active after rollback');
gu_tx($db,fn()=>cms_access_relation_replace_inside($db,'site.account.groups',[2],[]));
gu_check(cms_access_quota($db,2)===0&&cms_project_grants($db,$id,3)===['project.files.read'],'revocation scoped');
gu_tx($db,fn()=>cms_group_record_delete_inside($db,'site',$id,2));
gu_check(cms_query($db,'SELECT title FROM core_project_groups WHERE group_id=?',[$id])->fetchColumn()==='Same id project','site deletion does not delete same-id project');
gu_check(cms_backup_external_identity($db,'core_group_records',$siteKey)===null&&cms_backup_external_identity($db,'core_group_records',$projectKey)===$project,'typed backup identity after deletion');
gu_check(cms_query($db,'SELECT count(*) FROM core_group_roles WHERE group_id=?',[$id])->fetchColumn()===0,'site role cascade');
gu_check(cms_project_grants($db,$id,3)===['project.files.read'],'project role unaffected');
// Named roles may reuse the same name in three contexts without cross-grants.
$other=str_repeat('b',32);
gu_tx($db,static function(PDO $db) use($id,$other) {
    cms_group_record_create_inside($db,'project',$other,'Second project',owner:1,created:1);
    CmsMembershipStore::coreProject()->changeInside($db,$other,1,'join',now:1);
    CmsMembershipStore::coreProject()->changeInside($db,$other,3,'join',now:2);
    cms_access_named_role_save_inside($db,null,'reader','Site reader',0,['files.upload']);
    cms_access_named_role_save_inside($db,$other,'reader','Other reader',0,['project.files.edit']);
    cms_access_relation_replace_inside($db,'site.account.roles',[3],['reader']);
    cms_access_relation_replace_inside($db,'project.member.roles',[$other,3],['reader']);
});
foreach(['core_named_roles','core_named_role_permissions','core_named_role_assignments'] as $table)
    gu_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$table])->fetchColumn()==='table','named role physical source');
foreach(['core_roles','core_project_roles','core_role_permissions','core_project_role_permissions','core_account_roles','core_group_roles','core_project_member_roles'] as $view) {
    gu_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$view])->fetchColumn()==='view','named role read projection');
    gu_reject(fn()=>cms_query($db,"DELETE FROM $view"));
}
gu_check(cms_access_role_grants($db,3)===['files.upload'],'site role scope');
gu_check(cms_project_grants($db,$id,3)===['project.files.read']&&cms_project_grants($db,$other,3)===['project.files.edit'],'project role isolation');
gu_check(cms_access_roles_with_permissions($db,$id,['reader'])[0]['permissions']===['project.files.read']&&cms_access_roles_with_permissions($db,null,['reader'])[0]['permissions']===['files.upload'],'typed role reader');
gu_reject(fn()=>gu_tx($db,fn()=>cms_access_named_role_save_inside($db,$id,'reader','Invalid capability',1,['files.upload'])));
gu_reject(fn()=>cms_query($db,"UPDATE core_named_roles SET role_id='new' WHERE scope_kind='project' AND scope_key=? AND role_id='reader'",[$id]));
gu_reject(fn()=>cms_query($db,"INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('project',?,'account','2','reader')",[$other]));
gu_reject(fn()=>cms_query($db,"INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('project',?,'group',?,'reader')",[$other,$id]));
gu_tx($db,fn()=>cms_access_named_role_delete_inside($db,null,'reader',1));
gu_check(cms_access_role_grants($db,3)===[]&&cms_project_grants($db,$id,3)===['project.files.read']&&cms_project_grants($db,$other,3)===['project.files.edit'],'role deletion scoped');
gu_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'no dangling foreign keys');
echo "PASS: $n group and role catalogs, membership, scope isolation, identity, CAS and cascade checks.\n";
