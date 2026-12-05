<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/content-access.php';
require_once $root.'/system/core/backup-selection.php';
require_once $root.'/system/core/backup-restore-plan.php';
trait ScopedRoleCounter {
    public int $reads=0,$writes=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$query)) ++$this->writes;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class ScopedRolePDO extends CmsFixturePDO {use ScopedRoleCounter;}$db=new ScopedRolePDO();
} else {
    class ScopedRolePDO extends PDO {use ScopedRoleCounter;}
    $db=new ScopedRolePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
$n=0;function sr_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function sr_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|PDOException $e){sr_check(true,'reject');return;}throw new RuntimeException('Unexpected acceptance');}
function sr_assign(PDO $db,string $kind,array $keys,array $values): void {cms_transaction($db,fn()=>cms_access_relation_replace_inside($db,$kind,$keys,$values));}
$uid=str_repeat('a',32);
cms_transaction($db,static function(PDO $db) use($uid): void {
    $accounts=[];foreach(range(1,405) as $i) $accounts[]=[$i,'user'.$i,'user'.$i.'@example.test','fixture',1,1];
    cms_insert_batches($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES',$accounts);
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,405)');
    foreach(['1','01','staff'] as $g) cms_query($db,'INSERT INTO core_group_records(kind,group_id,title) VALUES(\'site\',?,?)',[$g,$g]);
    foreach(['fixture','other','bulk','1'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
    cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'fixture','Fixture','Fixture',1,1,1,0,1,'{}')",[$uid]);
    foreach([1,2,3] as $i) {
        cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(?,?,'@content',?,'{}')",[$i,$uid,$i]);
        cms_query($db,'INSERT INTO core_placement_access(block_id) VALUES(?)',[$i]);
    }
});
$views=['core_content_account_roles','core_content_group_roles','core_placement_account_roles','core_placement_group_roles'];
foreach($views as $view) sr_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$view])->fetchColumn()==='view','read-only projection');
sr_check($db->query("SELECT type FROM sqlite_schema WHERE name='core_scoped_role_assignments'")->fetchColumn()==='table','one physical store');
foreach([['type.account.roles',['fixture',1],['reader']],['type.group.roles',['fixture','1'],['editor']],['placement.account.roles',[1,1],['blocked']],['placement.group.roles',[1,'1'],['member']],['type.account.roles',['1',1],['moderator']],['type.group.roles',['other','01'],['reader']],['placement.group.roles',[2,'01'],['editor']]] as [$kind,$keys,$v]) {
    sr_assign($db,$kind,$keys,$v);sr_check(cms_access_relation_values($db,$kind,$keys)===$v,'typed round trip');
}
sr_check(cms_access_relation_values($db,'type.account.roles',['1',1])===['moderator']&&cms_access_relation_values($db,'placement.account.roles',[1,1])===['blocked'],'numeric scope and principal namespaces isolated');
$insert='INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES(?,?,?,?,?)';
foreach([['type','fixture','account','405','reader'],['placement','1','account','405','reader'],['placement','01','account','1','reader'],['placement','1','account','01','reader'],['placement','1x','group','1','reader'],['type','unknown','group','1','reader'],['placement','99','group','1','reader'],['type','fixture','account','9999','reader'],['type','fixture','group','missing','reader'],['type','fixture','group','staff','unknown'],['other','fixture','group','staff','reader'],['type','fixture','project','staff','reader'],['type','fixture','account','1','editor']] as $bad) sr_reject(fn()=>cms_query($db,$insert,$bad));
sr_reject(fn()=>cms_query($db,"UPDATE core_scoped_role_assignments SET scope_key='other' WHERE scope_kind='type' AND scope_key='fixture'"));
sr_reject(fn()=>cms_query($db,"DELETE FROM core_scoped_roles WHERE scope_kind='type' AND scope_key='fixture' AND role_key='reader'"));
sr_reject(fn()=>cms_query($db,"DELETE FROM core_scoped_roles WHERE scope_kind='placement' AND scope_key='1' AND role_key='member'"));
sr_reject(fn()=>cms_query($db,"INSERT INTO core_content_account_roles VALUES('fixture',2,'reader')"));
// Query-count and row-change regression for one role reassignment in 401 subjects.
$ids=range(1,401);$initial=array_map(static fn($id)=>[$id,['reader']],$ids);$revised=$initial;$revised[400]=[401,['editor']];
cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'type.account.roles',['bulk'],$initial));
$db->reads=$db->writes=0;$changes=(int)$db->query('SELECT total_changes()')->fetchColumn();$db->reads=0;
cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'type.account.roles',['bulk'],$revised));
$budget=[$db->reads,$db->writes];$delta=(int)$db->query('SELECT total_changes()')->fetchColumn()-$changes;
sr_check($budget===[2,1]&&$delta===1,'401 subject reassignment 2 reads + one UPDATE via UPSERT');
sr_check(cms_access_relation_values($db,'type.account.roles',['bulk',401])===['editor'],'updated role');
$db->reads=$db->writes=0;cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'type.account.roles',['bulk'],$revised));
sr_check([$db->reads,$db->writes]===[2,0],'unchanged batch');
$bad=$revised;$bad[0]=[1,['editor']];$bad[400]=[401,['missing']];
sr_reject(fn()=>cms_transaction($db,fn()=>cms_access_relation_replace_many_inside($db,'type.account.roles',['bulk'],$bad)));
sr_check(cms_access_relation_values($db,'type.account.roles',['bulk',1])===['reader']&&cms_access_relation_values($db,'type.account.roles',['bulk',401])===['editor'],'batch rollback');
foreach([['type','fixture','core_content','type_key'],['placement',1,'core_placement','block_id'],['type','bulk','core_content','type_key']] as [$kind,$scope,$prefix,$col]) {
    $db->reads=0;
    $before=[cms_query($db,"SELECT ar.account_id,a.login,ar.role_key FROM {$prefix}_account_roles ar JOIN core_accounts a ON a.id=ar.account_id WHERE ar.$col=? ORDER BY a.login",[$scope])->fetchAll(),array_column(cms_query($db,"SELECT group_id,role_key FROM {$prefix}_group_roles WHERE $col=?",[$scope])->fetchAll(),'role_key','group_id')];
    sr_check($db->reads===2,'prior projection two SELECTs');$db->reads=0;
    $after=cms_access_scoped_assignments_model($db,$kind,$scope);
    sr_check($before===$after&&$db->reads===1,'exact combined admin projection');
}
// One selection stream contains both scoped kinds, but no unrelated grants.
$db->exec('CREATE TEMP TABLE backup_types(type_key TEXT PRIMARY KEY,mask INTEGER)');
$db->exec('CREATE TEMP TABLE backup_blocks(id INTEGER PRIMARY KEY)');
$db->exec("INSERT INTO backup_types VALUES('fixture',32),('bulk',0)");
$db->exec('INSERT INTO backup_blocks VALUES(1)');
$table='core_scoped_role_assignments';$specs=cms_backup_table_specs();$where=$specs[$table];
foreach($views as $view) sr_check(!isset($specs[$view])&&!in_array($view,cms_backup_core_tables(),true),'removed physical backup aliases');
$stream=fopen('php://temp','w+b');
try {
    $spec=cms_backup_emit_table($db,$stream,$table,$where,[],'@content');
    sr_check($spec['count']===4&&$spec['columns']===['scope_kind','scope_key','principal_kind','principal_key','role_key'],'exact selected rows without generated fields');
    $external=cms_backup_external_keys($db,$stream,[$table=>[$where,[],'@content']],[$table=>$spec]);
    sr_check($external===6,'four role dependencies and two external identities');
    $manifest=['version'=>2,'kind'=>'selection','scope'=>['content/fixture/*/access','page/'.$uid.'/placements'],'schema'=>CMS_DB_SCHEMA,'tables'=>[$table=>$spec],'modules'=>[],'external_count'=>$external,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
    rewind($stream);cms_backup_stream_verify($stream,$manifest);sr_check(true,'stream verified');
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);sr_check($preview['identical']===4&&$preview['ready_for_merge_review'],'identical preview and external identity proof');
    $other=(int)$db->query('SELECT count(*) FROM core_scoped_role_assignments')->fetchColumn()-4;
    cms_query($db,'DELETE FROM core_scoped_role_assignments WHERE '.$where);
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);sr_check($preview['absent']===4&&$preview['ready_for_merge_review'],'absent preview');
    sr_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest))===4,'insert-only restore');
    sr_check((int)$db->query('SELECT count(*) FROM core_scoped_role_assignments')->fetchColumn()===$other+4,'unselected rows retained');
    sr_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest))===0,'idempotent restore');
    cms_query($db,"UPDATE core_group_records SET revision=revision+1 WHERE kind='site' AND group_id='1'");
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);sr_check(!$preview['ready_for_merge_review'],'external group identity change blocked');
} finally {fclose($stream);}
// A single role catalog preserves policy namespaces, mandatory masks and
// typed role deletion guards; the previous aliases must not accept writes.
foreach(['core_content_roles','core_placement_roles'] as $view) {
    sr_check(cms_query($db,'SELECT type FROM sqlite_schema WHERE name=?',[$view])->fetchColumn()==='view','catalog projection');
    sr_check(!isset($specs[$view]),'catalog alias absent from backup');
    sr_reject(fn()=>cms_query($db,"DELETE FROM $view"));
}
$save=static fn(string $kind,string|int $scope,string $role,string $title,int $mask)=>cms_transaction($db,fn()=>cms_access_scoped_role_save_inside($db,$kind,$scope,$role,$title,$mask));
$save('type','1','custom','Type role',32);$save('placement',1,'custom','Placement role',33);
sr_check(cms_query($db,"SELECT title FROM core_content_roles WHERE type_key='1' AND role_key='custom'")->fetchColumn()==='Type role','type custom role');
sr_check(cms_query($db,"SELECT title FROM core_placement_roles WHERE block_id=1 AND role_key='custom'")->fetchColumn()==='Placement role','placement custom role');
$save('type','1','custom','Updated',35);
sr_check(cms_query($db,"SELECT permissions FROM core_content_roles WHERE type_key='1' AND role_key='custom'")->fetchColumn()===35,'common role update');
sr_reject(fn()=>$save('type','1','blocked','Blocked',32));
sr_reject(fn()=>$save('placement',1,'reader','Reader',63));
sr_reject(fn()=>$save('type','missing','custom','Missing',32));
try {cms_access_scoped_role_save_inside($db,'type','1','custom','Outside',32);throw new RuntimeException('Unexpected acceptance');} catch(LogicException $e){sr_check(true,'transaction required');}
sr_assign($db,'type.group.roles',['1','staff'],['custom']);
sr_reject(fn()=>cms_query($db,"DELETE FROM core_content_access WHERE type_key='1'"));
sr_reject(fn()=>cms_query($db,"DELETE FROM core_scoped_roles WHERE scope_kind='type' AND scope_key='1' AND role_key='custom'"));
sr_reject(fn()=>cms_query($db,"DELETE FROM core_scoped_roles WHERE scope_kind='placement' AND scope_key='1' AND role_key='blocked'"));
// Selected backup restores a missing custom role without writing generated keys.
$catalog='core_scoped_roles';$whereRole="scope_kind='placement' AND scope_key='1' AND role_key='custom'";
$stream=fopen('php://temp','w+b');
try {
    $spec=cms_backup_emit_table($db,$stream,$catalog,$whereRole,[],'@content');
    sr_check($spec['count']===1&&$spec['columns']===['scope_kind','scope_key','role_key','title','permissions'],'role catalog export');
    $external=cms_backup_external_keys($db,$stream,[$catalog=>[$whereRole,[],'@content']],[$catalog=>$spec]);
    sr_check($external===1,'policy dependency');
    $manifest=['version'=>2,'kind'=>'selection','scope'=>['page/'.$uid.'/placements'],'schema'=>CMS_DB_SCHEMA,'tables'=>[$catalog=>$spec],'modules'=>[],'external_count'=>$external,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
    rewind($stream);cms_backup_stream_verify($stream,$manifest);
    cms_query($db,'DELETE FROM core_scoped_roles WHERE '.$whereRole);
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);
    sr_check($preview['absent']===1&&$preview['ready_for_merge_review'],'catalog preview');
    sr_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest))===1,'catalog insert-only restore');
    sr_check(cms_query($db,"SELECT permissions FROM core_placement_roles WHERE block_id=1 AND role_key='custom'")->fetchColumn()===33,'catalog restore value');
} finally {fclose($stream);}
// The two role kinds have independent deletion and cascade behavior.
cms_query($db,'DELETE FROM core_placement_access WHERE block_id=1');
sr_check(!cms_access_relation_values($db,'placement.account.roles',[1,1])&&!cms_access_relation_values($db,'placement.group.roles',[1,'1'])&&cms_access_relation_values($db,'type.account.roles',['fixture',1])===['reader'],'placement cascade independent');
cms_query($db,"DELETE FROM core_group_records WHERE kind='site' AND group_id='01'");
sr_check(!cms_access_relation_values($db,'placement.group.roles',[2,'01'])&&!cms_access_relation_values($db,'type.group.roles',['other','01'])&&cms_access_relation_values($db,'type.group.roles',['fixture','1'])===['editor'],'group cascade both scopes');
cms_query($db,'DELETE FROM core_accounts WHERE id=1');
sr_check(!cms_access_relation_values($db,'type.account.roles',['fixture',1])&&!cms_access_relation_values($db,'type.account.roles',['bulk',1])&&cms_access_relation_values($db,'type.group.roles',['fixture','1'])===['editor'],'account cascade independent');
sr_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
sr_check($db->query('PRAGMA integrity_check')->fetchColumn()==='ok','integrity');
echo 'PASS: '.$n.' scoped role physical union, constraints, SQL budgets and selected restore checks; changed role 2 reads + 1 write; admin 2 -> 1 SELECT.'."\n";
