<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/workspaces.php';
trait AclDeltaCounter {
    public int $reads=0,$writes=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$query)) ++$this->writes;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class AclDeltaPDO extends CmsFixturePDO {use AclDeltaCounter;}$db=new AclDeltaPDO();
} else {
    class AclDeltaPDO extends PDO {use AclDeltaCounter;}
    $db=new AclDeltaPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;function ad_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function ad_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|PDOException $e){ad_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function ad_id(int $i): string {return sprintf('%032x',$i);}
function ad_measure(PDO $db,callable $fn): array {
    $before=(int)$db->query('SELECT total_changes()')->fetchColumn();$db->reads=$db->writes=0;
    $fn();$reads=$db->reads;$writes=$db->writes;$changes=(int)$db->query('SELECT total_changes()')->fetchColumn()-$before;
    return [$reads,$writes,$changes];
}
function ad_old_replace(PDO $db,string $kind,array $keys,array $values): void {
    if ($kind!=='site.account.roles') throw new LogicException('Benchmark relation mismatch.');
    cms_query($db,"DELETE FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='account' AND principal_key=?",[(string)$keys[0]]);
    cms_insert_batches($db,'INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES',array_map(static fn($v)=>['site','','account',(string)$keys[0],$v],$values));
}
function ad_grant(string $principal,int $account,string $site,string $project,string $role,int $mask): array {
    return ['principal'=>$principal,'account_id'=>$account,'site_group_id'=>$site,'project_group_id'=>$project,'role_id'=>$role,'mask'=>$mask];
}
function ad_policy(array $grants,int $public=0,int $registered=0): array {return ['public_mask'=>$public,'registered_mask'=>$registered,'grants'=>$grants];}
function ad_old_policy(PDO $db,string $workspace,string $scope,array $policy): void {
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask) VALUES(?,?,?,?) ON CONFLICT(workspace_id,scope_id) DO UPDATE SET public_mask=excluded.public_mask,registered_mask=excluded.registered_mask',[$workspace,$scope,$policy['public_mask'],$policy['registered_mask']]);
    cms_query($db,'DELETE FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$workspace,$scope]);
    $rows=[];foreach($policy['grants'] as $g) $rows[]=[$workspace,$scope,$g['principal'],$g['account_id']?:null,$g['site_group_id']?:null,$g['project_group_id']?:null,$g['role_id']?:null,$g['mask']];
    cms_insert_batches($db,'INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,site_group_id,project_group_id,role_id,mask) VALUES',$rows);
}
cms_access_initialize($db);
cms_transaction($db,static function(PDO $db): void {
    $accounts=[];foreach(range(1,405) as $i) $accounts[]=[$i,'user'.$i,'user'.$i.'@example.test','fixture',1,1];
    cms_insert_batches($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES',$accounts);
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,405)');
    foreach(['r-a','r-b','1','01'] as $id) cms_query($db,'INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(\'site\',\'\',?,?)',[$id,$id]);
    foreach(['g-a','g-b'] as $id) cms_query($db,'INSERT INTO core_group_records(kind,group_id,title) VALUES(\'site\',?,?)',[$id,$id]);
    foreach([1,2] as $i) cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$i]);
    foreach([9001,9002] as $i) {
        $g=ad_id($i);cms_query($db,'INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES(\'project\',?,?,1,1)',[$g,$g]);
        foreach([1,2,3] as $a) cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,?,'active',1)",[$g,$a]);
        foreach(['r-a','r-b'] as $id) cms_query($db,'INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(\'project\',?,?,?)',[$g,$id,$id]);
    }
    foreach(['type-a','type-b'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
    $uid=ad_id(8000);cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'fixture','Fixture','Fixture',1,1,1,0,1,'{}')",[$uid]);
    foreach([1,2] as $i) {
        cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position) VALUES(?,?,'@content',?)",[$i,$uid,$i]);
        cms_query($db,'INSERT INTO core_placement_access(block_id) VALUES(?)',[$i]);
    }
});
// All eleven allowed relation kinds: unchanged rows, set replacement,
// cardinality, isolated sibling and scoped removal.
$cases=[
 ['site.role.permissions',[],['r-a','r-b'],['files.private','files.upload'],['page.restricted','files.upload']],
 ['site.group.roles',[],['g-a','g-b'],['r-a','r-b'],['r-b']],
 ['site.account.groups',[],[1,2],['g-a','g-b'],['g-b']],
 ['site.account.roles',[],[1,2],['r-a','r-b'],['r-b']],
 ['site.account.individual',[],[1,2],['files.private','files.upload'],['files.upload']],
 ['project.role.permissions',[ad_id(9001)],['r-a','r-b'],['project.files.read','project.files.edit'],['project.files.read']],
 ['project.member.roles',[ad_id(9001)],[2,3],['r-a','r-b'],['r-b']],
 ['type.account.roles',['type-a'],[1,2],['reader'],['editor']],
 ['type.group.roles',['type-a'],['g-a','g-b'],['reader'],['editor']],
 ['placement.account.roles',[1],[1,2],['reader'],['editor']],
 ['placement.group.roles',[1],['g-a','g-b'],['reader'],['editor']]
];
cms_transaction($db,static function(PDO $db) use($cases): void {
    foreach($cases as [$kind,$prefix,[$a,$b],$before,$after]) {
        sort($before,SORT_STRING);sort($after,SORT_STRING);
        cms_access_relation_replace_many_inside($db,$kind,$prefix,[[$a,$before],[$b,$before]]);
        ad_check(cms_access_relation_map($db,$kind,$prefix,[$a,$b])===[$a=>$before,$b=>$before],$kind.' initial');
        $m=ad_measure($db,fn()=>cms_access_relation_replace_inside($db,$kind,[...$prefix,$a],array_reverse($before)));
        ad_check($m===[1,0,0],$kind.' unchanged');
        cms_access_relation_replace_inside($db,$kind,[...$prefix,$a],$after);
        ad_check(cms_access_relation_values($db,$kind,[...$prefix,$a])===$after,$kind.' changed');
        ad_check(cms_access_relation_values($db,$kind,[...$prefix,$b])===$before,$kind.' sibling');
        cms_access_relation_replace_many_inside($db,$kind,$prefix,[[$a,[]],[$b,[]]]);
        ad_check(cms_access_relation_map($db,$kind,$prefix,[$a,$b])===[$a=>[],$b=>[]],$kind.' clear');
    }
    cms_access_relation_replace_many_inside($db,'site.role.permissions',[],[['1',['0']],['01',['1']]]);
    ad_check(cms_access_relation_values($db,'site.role.permissions',['1'])===['0']&&cms_access_relation_values($db,'site.role.permissions',['01'])===['1'],'numeric string identities preserved');
    ad_check(ad_measure($db,fn()=>cms_access_relation_replace_many_inside($db,'site.role.permissions',[],[]))===[0,0,0],'empty replacement');
});
$ids=range(1,401);$initial=array_map(static fn($id)=>[$id,['r-a']],$ids);$after=$initial;$after[400]=[401,['r-b']];
$measure=cms_transaction($db,static function(PDO $db) use($initial,$after,$ids): array {
    cms_access_relation_replace_many_inside($db,'site.account.roles',[],$initial);
    $old=ad_measure($db,static function() use($db,$after): void {foreach($after as [$id,$values]) ad_old_replace($db,'site.account.roles',[$id],$values);});
    cms_access_relation_replace_many_inside($db,'site.account.roles',[],$initial);
    $new=ad_measure($db,fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],$after));
    ad_check($old===[0,802,802]&&$new===[2,2,2],'401 relations query/write budget');
    ad_check(cms_access_relation_map($db,'site.account.roles',[],$ids)===array_column($after,1,0),'bulk projection');
    $noop=ad_measure($db,fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],$after));
    ad_check($noop===[2,0,0],'401 unchanged relations');
    $flip=array_map(static fn($r)=>[$r[0],[$r[1][0]==='r-a'?'r-b':'r-a']],$after);
    ad_check(ad_measure($db,fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],$flip))===[2,4,802],'all 401 assignments changed in batches');
    cms_access_relation_replace_many_inside($db,'site.account.roles',[],$after);
    $bad=$after;$bad[400]=[401,['r-a','r-a']];$before=(int)$db->query('SELECT total_changes()')->fetchColumn();
    ad_reject(fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],$bad));
    ad_check((int)$db->query('SELECT total_changes()')->fetchColumn()===$before,'late invalid input before writes');
    ad_reject(fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],[[1,[]],[1,[]]]));
    ad_reject(fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],[['1',[]]]));
    ad_reject(fn()=>cms_access_relation_replace_many_inside($db,'placement.account.roles',[1],[[1,['reader','editor']]]));
    ad_check($db->inTransaction(),'outer transaction retained');
    return [$old,$new,$noop];
});
ad_reject(fn()=>cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],[[1,[]],[401,['missing']]])));
ad_check(cms_access_relation_values($db,'site.account.roles',[1])===['r-a']&&cms_access_relation_values($db,'site.account.roles',[401])===['r-b'],'FK rollback preserves all subjects');
$late=array_map(static fn($id)=>[$id,['r-b']],$ids);$late[400]=[401,['missing']];
ad_reject(fn()=>cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'site.account.roles',[],$late)));
ad_check(cms_access_relation_map($db,'site.account.roles',[],$ids)===array_column($after,1,0),'second insert batch FK rollback');
cms_transaction($db,static function(PDO $db): void {
    cms_access_relation_replace_inside($db,'project.member.roles',[ad_id(9002),2],['r-a']);
    cms_access_relation_replace_many_inside($db,'project.member.roles',[ad_id(9001)],[[2,['r-b']],[3,[]]]);
    ad_check(cms_access_relation_values($db,'project.member.roles',[ad_id(9002),2])===['r-a'],'project prefix isolation');
    cms_access_relation_replace_inside($db,'type.account.roles',['type-b',2],['reader']);
    cms_access_relation_replace_many_inside($db,'type.account.roles',['type-a'],[[2,['editor']],[3,[]]]);
    ad_check(cms_access_relation_values($db,'type.account.roles',['type-b',2])===['reader'],'type prefix isolation');
});
// Actual resource policy writer and account lifecycle.
$w=ad_id(1);$scope=ad_id(1001);$grants=array_map(static fn($id)=>ad_grant('account',$id,'','','',1),$ids);
$policy=ad_policy($grants);$changed=$policy;$changed['grants'][400]['mask']=3;
$wsMeasure=cms_transaction($db,static function(PDO $db) use($w,$scope,$policy,$changed): array {
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,1,1)',[$w]);
    cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,created_at,updated_at) VALUES(?,?,'root','folder',1,1)",[$w,$scope]);
    cms_workspace_policy_store_inside($db,$w,$scope,cms_workspace_policy_validate($db,$policy));
    $old=ad_measure($db,fn()=>ad_old_policy($db,$w,$scope,$changed));
    cms_workspace_policy_store_inside($db,$w,$scope,$policy);
    $keys=static fn()=>array_column(cms_query($db,'SELECT account_id,grant_id FROM core_workspace_grants WHERE workspace_id=? AND scope_id=? ORDER BY account_id',[$w,$scope])->fetchAll(),'grant_id','account_id');
    $before=$keys();$new=ad_measure($db,fn()=>cms_workspace_policy_store_inside($db,$w,$scope,$changed));
    ad_check($old===[0,7,803]&&$new===[1,2,1],'401 workspace grant change budget');
    ad_check($before===$keys()&&cms_workspace_policy_data($db,$w,$scope)===$changed,'stable grant ids and exact policy');
    $noop=ad_measure($db,fn()=>cms_workspace_policy_store_inside($db,$w,$scope,$changed));
    ad_check($noop===[1,1,0],'unchanged audience and grants');
    $mixed=ad_policy([ad_grant('account',2,'','','',9),ad_grant('project_group',0,'',ad_id(9001),'',3),ad_grant('project_role',0,'',ad_id(9001),'r-a',9),ad_grant('site_group',0,'g-a','','',1)]);
    cms_workspace_policy_store_inside($db,$w,$scope,cms_workspace_policy_validate($db,$mixed));
    ad_check(cms_workspace_policy_data($db,$w,$scope)===$mixed,'all four grant principals');
    $bad=$mixed['grants'];$bad[]=$bad[0];ad_reject(fn()=>cms_access_workspace_grants_replace_inside($db,$w,$scope,$bad));
    ad_check(cms_workspace_policy_data($db,$w,$scope)===$mixed,'duplicate principal preserves grant set');
    $bad=$mixed['grants'];$bad[3]['mask']=128;ad_reject(fn()=>cms_access_workspace_grants_replace_inside($db,$w,$scope,$bad));
    ad_check(cms_workspace_policy_data($db,$w,$scope)===$mixed,'invalid mask preserves grant set');
    return [$old,$new,$noop];
});
// Confirm authorization and CAS are still owned by the resource service.
$revision=(int)cms_query($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$w])->fetchColumn();
ad_reject(fn()=>cms_transaction($db,fn()=>cms_workspace_audience_inside($db,2,$w,$revision,$scope,3,0)));
// Owner is eligible only with current site permission. Give it via the usual relation writer.
cms_transaction($db,static function(PDO $db): void {
    cms_query($db,'DELETE FROM core_account_individual WHERE account_id=1');
    cms_access_relation_replace_inside($db,'site.account.groups',[1],['members']);
});
$r=cms_transaction($db,fn()=>cms_workspace_audience_inside($db,1,$w,$revision,$scope,3,0));
ad_check($r['revision']===$revision+1,'authorized CAS after delta');
ad_reject(fn()=>cms_transaction($db,fn()=>cms_workspace_audience_inside($db,1,$w,$revision,$scope,0,0)));
// Bulk account revocation preserves distinct scopes for the lifecycle journal.
$revoked=cms_transaction($db,static function(PDO $db) use($w,$scope): array {
    $out=[];foreach(range(2,401) as $id) {
        $ws=ad_id($id);$node=ad_id(1000+$id);
        cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1)',[$ws,$id]);
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,created_at,updated_at) VALUES(?,?,'root','folder',1,1)",[$ws,$node]);
        cms_workspace_policy_store_inside($db,$ws,$node,ad_policy([ad_grant('account',404,'','','',1),ad_grant('account',2,'','','',1)]));
        $out[$ws]=[$node];
    }
    $policy=cms_workspace_policy_data($db,$w,$scope);$policy['grants'][]=ad_grant('account',404,'','','',1);cms_workspace_policy_store_inside($db,$w,$scope,$policy);
    $out=[$w=>[$scope]]+$out;$actual=[];
    $m=ad_measure($db,static function() use($db,&$actual): void {$actual=cms_access_workspace_account_revoke_inside($db,404);});
    ad_check($actual===$out&&$m===[1,1,401],'401 scope revocations, exact receipts, two SQL');
    ad_check((int)cms_query($db,'SELECT count(*) FROM core_workspace_grants WHERE account_id=2')->fetchColumn()===401,'other account retained');
    return $m;
});
// Real account removal must advance each affected resource revision, retain
// other grants and archive owned data rather than erasing it.
cms_transaction($db,fn()=>cms_workspace_account_delete_inside($db,2,true));
ad_check((int)cms_query($db,'SELECT count(*) FROM core_workspace_grants WHERE account_id=2')->fetchColumn()===0,'account lifecycle revoked all direct grants');
ad_check(cms_query($db,'SELECT state FROM core_workspaces WHERE workspace_id=?',[ad_id(2)])->fetchColumn()==='archived','owned namespace archived');
ad_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE domain='file' AND kind='file.account.removed'")->fetchColumn()===401,'all scope events recorded');
ad_check((int)cms_query($db,"SELECT count(*) FROM core_workspace_grants WHERE principal<>'account'")->fetchColumn()===3,'group and role grants retained');
ad_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' ACL delta and lifecycle checks; relations '.json_encode($measure).'; workspace '.json_encode($wsMeasure).'; revoke '.json_encode($revoked).".\n";
