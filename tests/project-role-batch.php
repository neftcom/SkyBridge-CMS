<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/project-groups.php';
require_once $root.'/system/core/access-admin.php';
trait ProjectRoleCounter {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class ProjectRolePDO extends CmsFixturePDO {use ProjectRoleCounter;}$db=new ProjectRolePDO();
} else {
    class ProjectRolePDO extends PDO {use ProjectRoleCounter;}
    $db=new ProjectRolePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;function pr_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function pr_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){pr_check(true,'reject');return;}throw new LogicException('Expected rejection');}
function pr_previous_grants(PDO $db,string $group,array $roles): array {
    $out=[];foreach($roles as $role) {
        if (!is_string($role)||!cms_query($db,'SELECT 1 FROM core_project_roles WHERE group_id=? AND role_id=?',[$group,$role])->fetchColumn()) throw new DomainException('Unknown local role.');
        foreach(cms_query($db,'SELECT permission FROM core_project_role_permissions WHERE group_id=? AND role_id=? ORDER BY permission',[$group,$role]) as $p) $out[$p['permission']]=true;
    }
    $out=array_keys($out);sort($out,SORT_STRING);return $out;
}
function pr_previous_impact(PDO $db,string $group,string $role): array {
    $out=[];
    foreach(cms_query($db,'SELECT account_id FROM core_project_member_roles WHERE group_id=? AND role_id=?',[$group,$role])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $roles=cms_query($db,'SELECT role_id FROM core_project_member_roles WHERE group_id=? AND account_id=? ORDER BY role_id',[$group,$id])->fetchAll(PDO::FETCH_COLUMN);
        $out[(int)$id]=pr_previous_grants($db,$group,$roles);
    }
    ksort($out);return $out;
}
function pr_role(string $prefix,int $n): string {return sprintf('%s-%04d',$prefix,$n);}
$group=str_repeat('a',32);$other=str_repeat('b',32);
cms_access_initialize($db);
pr_check(!$db->inTransaction(),'standalone initialization closes transaction');
pr_check(cms_access_relation_values($db,'site.role.permissions',['member'])===['files.private','page.restricted'],'same default permissions');
pr_check(cms_access_relation_values($db,'site.group.roles',['members'])===['member'],'same default group');
cms_transaction($db,static function(PDO $db) use($group,$other): void {
    foreach(range(1,404) as $id) {
        cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$id,'u'.$id,'u'.$id.'@example.test','fixture']);
        cms_access_relation_replace_inside($db,'site.account.groups',[$id],['members']);
    }
    foreach([$group,$other] as $g) {
        cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES('project',?,'Fixture',1,1)",[$g]);
        CmsMembershipStore::coreProject()->changeInside($db,$g,1,'join',now:1);
        CmsMembershipStore::coreProject()->changeInside($db,$g,2,'join',now:1);
    }
    foreach(['manager','shared','reader','empty','strong','1','01'] as $role) cms_query($db,'INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(\'project\',?,?,?)',[$group,$role,$role]);
    foreach(['manager'=>['project.roles.manage','project.members.manage','project.members.invite','project.files.read'],'shared'=>[],'reader'=>['project.files.read'],'strong'=>['project.files.edit'],'1'=>['project.content.read'],'01'=>['project.content.create']] as $role=>$permissions)
        cms_access_relation_replace_inside($db,'project.role.permissions',[$group,(string)$role],$permissions);
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,2],['manager']);
    cms_query($db,"INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('project',?,'shared','Other scope')",[$other]);
    cms_access_relation_replace_inside($db,'project.role.permissions',[$other,'shared'],['project.content.delete']);
    for($i=1;$i<=401;++$i) {
        $role=pr_role('r',$i);
        cms_query($db,'INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(\'project\',?,?,?)',[$group,$role,$role]);
        cms_access_relation_replace_inside($db,'project.role.permissions',[$group,$role],$i%3?['project.files.read']:[]);
    }
});
$measure=[];foreach([1,20,100,401] as $count) {
    $roles=array_map(static fn($i)=>pr_role('r',$i),range(1,$count));
    $db->reads=0;$before=pr_previous_grants($db,$group,$roles);$old=$db->reads;
    $db->reads=0;$after=cms_project_role_grants($db,$group,$roles);$new=$db->reads;
    pr_check($after===$before,'role union equivalence');
    pr_check($old===2*$count&&$new===(int)ceil($count/400),'role union budget');
    $measure[]="$count:$old->$new";
}
$db->reads=0;pr_check(cms_project_role_grants($db,$group,[])===[]&&$db->reads===0,'empty selection');
pr_check(cms_project_role_grants($db,$group,['empty','shared','empty'])===[],'empty and duplicate roles');
pr_check(cms_project_role_grants($db,$group,['1','01'])===['project.content.create','project.content.read'],'numeric-looking distinct identities');
pr_check(cms_project_role_grants($db,$other,['shared'])===['project.content.delete'],'group isolation');
pr_reject(fn()=>cms_project_role_grants($db,$other,['reader']));
pr_reject(fn()=>cms_project_role_grants($db,$group,[1]));
pr_reject(fn()=>cms_project_role_grants($db,$group,[...array_map(static fn($i)=>pr_role('r',$i),range(1,400)),'missing']));
pr_check(!$db->inTransaction(),'unknown in later batch closes owned snapshot');
// Compare raw role impact, not effective grants: some participants have an
// invitation and some are banned. Their assigned permissions must still count.
$last=0;$impacts=[];
foreach([1,20,100,401] as $count) {
    cms_transaction($db,static function(PDO $db) use($group,$last,$count): void {
        for($i=$last+1;$i<=$count;++$i) {
            $id=$i+2;$pending=$i%2===0;
            if ($pending) CmsMembershipStore::coreProject()->changeInside($db,$group,$id,'invite',1);
            else CmsMembershipStore::coreProject()->changeInside($db,$group,$id,'join',now:1);
            cms_access_relation_replace_inside($db,'project.member.roles',[$group,$id],['shared','reader']);
            if ($i%5===0) cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=?',[time()+3600,$id]);
        }
    });$last=$count;
    $db->reads=0;$before=pr_previous_impact($db,$group,'shared');$old=$db->reads;
    $db->reads=0;$after=cms_access_project_role_impact($db,$group,'shared');$new=$db->reads;
    pr_check($before===$after&&count($after)===$count,'impact equivalence for all assigned states');
    pr_check($old===1+5*$count&&$new===1,'impact budget');
    $impacts[]="$count:$old->$new";
}
$ceiling=cms_project_grants($db,$group,2);
$row=['group_id'=>$group,'owner_account_id'=>1];
cms_transaction($db,static function(PDO $db) use($row,$group,$ceiling): void {
    cms_project_role_change_guard($db,$row,2,'shared',$ceiling);pr_check(true,'delegation within ceiling');
    // Pending member with a stronger assignment: effective grants are empty,
    // yet the editor must not change any shared role affecting that member.
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,4],['shared','strong']);
    pr_check(cms_project_grants($db,$group,4)===[],'pending has no effective grants');
    pr_reject(fn()=>cms_project_role_change_guard($db,$row,2,'shared',$ceiling));
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,4],['shared','reader']);
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,7],['shared','strong']);
    pr_check(cms_project_grants($db,$group,7)===[],'banned active member has no effective grants');
    pr_reject(fn()=>cms_project_role_change_guard($db,$row,2,'shared',$ceiling));
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,7],['shared','reader']);
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,2],['manager','shared']);
    pr_reject(fn()=>cms_project_role_change_guard($db,$row,2,'shared',$ceiling));
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,2],['manager']);
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,1],['empty']);
    pr_check(cms_access_project_role_impact($db,$group,'empty')===[1=>[]],'empty role preserves protected owner identity');
    pr_reject(fn()=>cms_project_role_change_guard($db,$row,2,'empty',$ceiling));
    cms_access_relation_replace_inside($db,'project.member.roles',[$group,1],[]);
    pr_check($db->inTransaction(),'caller snapshot retained');
});
$receipt=cms_transaction($db,fn(PDO $db)=>cms_project_role_save_inside($db,2,$group,1,'shared','Shared updated',['project.files.read']));
pr_check($receipt['revision']===2&&$receipt['role_id']==='shared','real delegated writer CAS');
pr_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE domain='project' AND subject=? AND revision=2",[$group])->fetchColumn()===1,'one audit receipt');
cms_transaction($db,static fn(PDO $db)=>cms_access_relation_replace_inside($db,'project.member.roles',[$group,4],['shared','strong']));
pr_reject(fn()=>cms_transaction($db,fn(PDO $db)=>cms_project_role_save_inside($db,2,$group,2,'shared','Rejected',[])));
pr_check(cms_query($db,'SELECT revision FROM core_project_groups WHERE group_id=?',[$group])->fetchColumn()===2,'denial preserves aggregate revision');
pr_check(cms_project_role_grants($db,$group,['shared'])===['project.files.read'],'denial preserves role');
// One reader for relation values, arbitrary selected keys, and full scope.
$ids=range(3,403);$db->reads=0;$map=cms_access_relation_map($db,'project.member.roles',[$group],$ids);
pr_check($db->reads===2&&count($map)===401,'typed relation batch budget');
foreach($ids as $id) pr_check($map[$id]===cms_access_relation_values($db,'project.member.roles',[$group,$id]),'scalar relation parity');
pr_check(cms_access_relation_map($db,'project.member.roles',[$group],[1,1,9999])===[1=>[],9999=>[]],'missing/duplicate selected identities');
$db->reads=0;pr_check(cms_access_relation_map($db,'project.member.roles',[$group],[])===[]&&$db->reads===0,'empty relation selection');
pr_check(cms_access_relation_map($db,'project.member.roles',[$other])===[],'full scope isolation');
pr_reject(fn()=>cms_access_relation_map($db,'project.member.roles',[],[3]));
pr_reject(fn()=>cms_access_relation_map($db,'project.member.roles',[$group],['3']));
pr_reject(fn()=>cms_access_relation_map($db,'project.member.roles',[$group],[0]));
pr_reject(fn()=>cms_access_relation_map($db,'project.member.roles',[$group],[2=>3]));
pr_reject(fn()=>cms_access_relation_map($db,'untrusted.table',[],[]));
pr_check(cms_access_relation_map($db,'project.role.permissions',[$group],['1','01'])===[1=>['project.content.read'],'01'=>['project.content.create']],'string keys not loosely merged');
$site=cms_access_roles_with_permissions($db);
pr_check($site===[['role_id'=>'member','title'=>'Member','revision'=>1,'permissions'=>['files.private','page.restricted']]],'site role catalog exact shape');
$full=cms_access_roles_with_permissions($db,$group);
$expected=cms_access_role_catalog($db,$group);foreach($expected as &$role) $role['permissions']=cms_access_relation_values($db,'project.role.permissions',[$group,$role['role_id']]);unset($role);
pr_check($full===$expected,'project role catalog exact order and metadata');
$admin=cms_project_admin_model($db,$group,2);
$byRole=array_column($admin['roles'],null,'role_id');$byMember=array_column($admin['members'],null,'account_id');
pr_check(!$byRole['shared']['editable']&&!$byMember[4]['manageable'],'UI reflects raw delegation ceiling');
pr_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' role/catalog/impact checks; role union '.implode(', ',$measure).'; impact '.implode(', ',$impacts).".\n";
