<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/project-groups.php';
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require $root.'/tests/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
cms_access_initialize($db);
foreach(range(1,6) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',
    [$i,'fixture'.$i,'fixture'.$i.'@example.invalid','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,6)');
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','project.create')");
foreach([1,2,3,4,5] as $i) cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
$n=0;
function pg_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function pg_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){pg_check(true,'rejected');return;}throw new LogicException('Unauthorized operation accepted.');}
function pg_tx(PDO $db,callable $fn): mixed {return cms_transaction($db,$fn);}
function pg_rev(PDO $db,string $group): int {return (int)cms_query($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$group])->fetchColumn();}
$a=pg_tx($db,fn()=>cms_project_create_inside($db,1,'Alpha'))['group_id'];
$b=pg_tx($db,fn()=>cms_project_create_inside($db,3,'Beta'))['group_id'];
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_create_inside($db,6,'Forbidden')));
pg_check(pg_rev($db,$a)===1,'initial revision');
$admin=pg_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,1,'','Координатор',
    ['project.roles.manage','project.members.manage','project.members.invite','project.files.read']))['role_id'];
$read=pg_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,2,'','Читатель',['project.files.read']))['role_id'];
$write=pg_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,3,'','Разработчик',['project.files.edit']))['role_id'];
$fake=pg_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,4,'','Администратор',[]))['role_id'];
$other=pg_tx($db,fn()=>cms_project_role_save_inside($db,3,$b,1,'','Разработчик',['project.content.read']))['role_id'];
pg_tx($db,fn()=>cms_project_invite_inside($db,1,$a,5,2,[$admin]));
pg_check(cms_project_grants($db,$a,2)===[],'invitation has no grants');
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_invite_inside($db,1,$a,6,2,[$admin])));
pg_check(pg_rev($db,$a)===6&&cms_project_grants($db,$a,2)===[],'duplicate invitation cannot change roles or revision');
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_reply_inside($db,2,$a,5,true)));
pg_tx($db,fn()=>cms_project_reply_inside($db,2,$a,6,true));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_role_save_inside($db,2,$a,7,$admin,'Self',['project.roles.manage'])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_role_save_inside($db,2,$a,7,'','Escalation',['project.files.edit'])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,7,'','Global',['files.upload'])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_role_save_inside($db,2,$b,2,'','Cross group',[])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_invite_inside($db,2,$a,7,4,[$other])));
pg_check(pg_rev($db,$a)===7,'failed mutations do not advance revision');
pg_tx($db,fn()=>cms_project_invite_inside($db,2,$a,7,4,[$read,$fake]));
pg_tx($db,fn()=>cms_project_reply_inside($db,4,$a,8,true));
pg_check(cms_project_grants($db,$a,4)===['project.files.read'],'role name does not grant administrator authority');
pg_reject(fn()=>cms_project_admin_model($db,$a,4));
pg_tx($db,fn()=>cms_project_invite_inside($db,3,$b,2,4,[$other]));
pg_tx($db,fn()=>cms_project_reply_inside($db,4,$b,3,true));
pg_check(count(cms_project_my_groups($db,4))===2,'multiple groups');
pg_check(cms_project_grants($db,$b,4)===['project.content.read'],'same role title different group');
$grantMap=cms_access_project_grant_map($db,4);
pg_check(($grantMap[$a]??[])===['project.files.read']&&($grantMap[$b]??[])===['project.content.read'],'one live map retains per-group ceilings');
pg_check(array_column(cms_access_group_catalog($db,'project',4),'group_id')===[$a,$b],'active membership catalog includes both scopes');
pg_tx($db,fn()=>cms_project_member_roles_inside($db,1,$a,9,4,[$read,$write]));
pg_check(cms_project_grants($db,$a,4)===['project.files.edit','project.files.read'],'union of local roles');
$expectedRoles=[$read,$write];sort($expectedRoles,SORT_STRING);
pg_check(cms_access_relation_values($db,'project.member.roles',[$a,4])===$expectedRoles,'shared role relation reader');
pg_reject(fn()=>pg_tx($db,fn()=>cms_access_relation_replace_inside($db,'project.member.roles',[$a,4],[$read,$read])));
pg_check(cms_project_grants($db,$a,4)===['project.files.edit','project.files.read'],'invalid relation replacement preserves grants');
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_member_roles_inside($db,2,$a,10,4,[$read])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_role_delete_inside($db,2,$a,10,$read)));
pg_tx($db,fn()=>cms_project_member_roles_inside($db,1,$a,10,4,[$read]));
pg_check(cms_project_grants($db,$b,4)===['project.content.read'],'revocation isolated');
pg_tx($db,fn()=>cms_project_invite_inside($db,2,$a,11,5,[$read]));
pg_tx($db,fn()=>cms_project_member_remove_inside($db,1,$a,12,2));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_reply_inside($db,5,$a,13,true)));
pg_tx($db,fn()=>cms_project_reply_inside($db,5,$a,13,false));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_member_remove_inside($db,1,$a,14,1)));
pg_tx($db,fn()=>cms_project_owner_offer_inside($db,1,$a,14,4));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_owner_reply_inside($db,3,$a,15,true)));
pg_tx($db,fn()=>cms_project_metadata_inside($db,1,$a,15,'Alpha revised','private'));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_owner_reply_inside($db,4,$a,16,true)));
pg_tx($db,fn()=>cms_project_owner_offer_inside($db,1,$a,16,4));
pg_tx($db,fn()=>cms_project_owner_reply_inside($db,4,$a,17,true));
pg_check(count(cms_project_grants($db,$a,4))===15&&cms_project_grants($db,$a,1)===[],'consented ownership transfer');
pg_check(cms_project_grants($db,$b,4)===['project.content.read'],'transfer isolated');
pg_tx($db,fn()=>cms_project_archive_inside($db,4,$a,18));
pg_check(cms_project_grants($db,$a,4)===[]&&count(cms_project_my_groups($db,4))===2,'archive revokes without deleting');
pg_check((int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE domain=\'project\' AND subject=?',[$a])->fetchColumn()===19,'atomic revision audit');
pg_check((int)$db->query('SELECT count(*) FROM core_account_groups')->fetchColumn()===5,'global memberships unchanged');
pg_check(pg_tx($db,fn()=>cms_project_account_delete_inside($db,4))===false,'owning account cannot be deleted');
pg_tx($db,fn()=>cms_project_restore_inside($db,4,$a,19));
pg_check(count(cms_project_grants($db,$a,4))===15,'recorded owner can restore archive');
pg_tx($db,fn()=>cms_project_archive_inside($db,4,$a,20));
pg_tx($db,fn()=>cms_project_archive_detach_inside($db,4,$a,21));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_restore_inside($db,4,$a,22)));
pg_tx($db,function() use($db) {
    pg_check(cms_project_account_delete_inside($db,4),'explicit detachment permits account removal');
    cms_query($db,'DELETE FROM core_accounts WHERE id=4');
});
pg_check(cms_query($db,'SELECT state FROM core_project_groups WHERE group_id=?',[$a])->fetchColumn()==='archived','ownerless archive retained');
pg_check((int)cms_query($db,'SELECT count(*) FROM core_project_members WHERE account_id=4')->fetchColumn()===0,'ordinary membership removed');
pg_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='project.account.removed' AND actor_id=6")->fetchColumn()===2,'administrative lifecycle audited in both groups');
// Independent new group: exact login, current ownership offer, archived exit.
$c=pg_tx($db,fn()=>cms_project_create_inside($db,1,'Gamma'))['group_id'];
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_invite_login_inside($db,5,$c,1,'fixture2',[])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_invite_login_inside($db,1,$c,1,'fixture6',[])));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_invite_login_inside($db,1,$c,1,'nonexistent',[])));
pg_tx($db,fn()=>cms_project_invite_login_inside($db,1,$c,1,'FIXTURE5',[]));
pg_check(cms_project_grants($db,$c,5)===[],'login invitation does not grant access');
pg_tx($db,fn()=>cms_project_reply_inside($db,5,$c,2,true));
pg_tx($db,fn()=>cms_project_owner_offer_inside($db,1,$c,3,5));
pg_check(cms_project_admin_model($db,$c,1)['owner_offer']['login']==='fixture5','owner sees pending recipient');
pg_check(cms_project_my_groups($db,5)[0]['owner_offer']!==null,'recipient sees pending offer');
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_owner_cancel_inside($db,5,$c,4)));
pg_tx($db,fn()=>cms_project_owner_cancel_inside($db,1,$c,4));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_owner_reply_inside($db,5,$c,5,true)));
pg_tx($db,fn()=>cms_project_archive_inside($db,1,$c,5));
pg_tx($db,fn()=>cms_project_leave_inside($db,5,$c,6));
pg_check(cms_project_my_groups($db,5)===[],'non-owner may leave archived group');
pg_check(cms_query($db,'SELECT state FROM core_project_groups WHERE group_id=?',[$c])->fetchColumn()==='archived','archive retained');
if (!$bridge) cms_db_integrity($db,true);else pg_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'full FK check');
// Independent ownerless archive recovery fixture.
$recovery=pg_tx($db,fn()=>cms_project_create_inside($db,1,'Recovery fixture'))['group_id'];
pg_tx($db,fn()=>cms_project_invite_inside($db,1,$recovery,1,2,[]));
pg_tx($db,fn()=>cms_project_reply_inside($db,2,$recovery,2,true));
pg_tx($db,fn()=>cms_project_archive_inside($db,1,$recovery,3));
pg_tx($db,fn()=>cms_project_archive_detach_inside($db,1,$recovery,4));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_recover_owner_inside($db,2,$recovery,5,2)));
pg_reject(fn()=>pg_tx($db,fn()=>cms_project_recover_owner_inside($db,6,$recovery,5,3)));
pg_tx($db,fn()=>cms_project_recover_owner_inside($db,6,$recovery,5,2));
pg_check(cms_query($db,'SELECT owner_account_id FROM core_project_groups WHERE group_id=?',[$recovery])->fetchColumn()===2,'recovered project owner');
pg_check(cms_query($db,'SELECT state FROM core_project_groups WHERE group_id=?',[$recovery])->fetchColumn()==='archived','recovery does not publish');
pg_tx($db,fn()=>cms_project_restore_inside($db,2,$recovery,6));
// The resolver's aggregate metadata and live local grant ceiling are
// one SQL snapshot, including after a revocation.
$rev=(int)cms_query($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$recovery])->fetchColumn();
pg_tx($db,static function() use($db,$recovery,$rev): void {
    $context=cms_resource_project_subject($db,$recovery,2,$rev);
    pg_check($context!==null&&$context['grants']===cms_project_grants($db,$recovery,2),'one resolver grant projection');
    pg_check(cms_resource_project_subject($db,$recovery,2,$rev+1)===null,'stale aggregate denied');
    cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=2',[time()+3600]);
    pg_check(cms_resource_project_subject($db,$recovery,2,$rev)===null,'live actor revoke');
    cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=2');
});
echo "PASS: $n project service authorization, lifecycle and audit checks.\n";
