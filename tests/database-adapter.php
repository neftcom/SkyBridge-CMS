<?php
// SPDX-License-Identifier: MIT
// Test the common connection/session contract against actual PDO engines.
// PostgreSQL uses only a dedicated disposable database and restricted role.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/db.php';
require_once dirname(__DIR__).'/system/core/access.php';
require_once dirname(__DIR__).'/system/database/postgresql.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {
    try {$fn();} catch(InvalidArgumentException|DomainException|RuntimeException|LogicException|PDOException $e) {ck(true,'refused');return;}
    throw new LogicException('Expected refusal.');
}
// Trusted fixture relation names are fixed by the native test branches.
function ck_common_operations(PDO $db,string $table): void {
    $payload="Exact UTF-8: café, ' ? ;";
    $id=cms_transaction($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO '.$table.'(payload,clock) VALUES(?,?)',[$payload,100]));
    ck($id>0&&cms_query($db,'SELECT payload FROM '.$table.' WHERE id=?',[$id])->fetchColumn()===$payload,'statement-generated ID and bound bytes');
    denied(fn()=>cms_insert_id($db,'INSERT INTO '.$table.'(payload,clock) VALUES(?,?)',['outside',1]));
    $preview=cms_rollback_snapshot($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO '.$table.'(payload,clock) VALUES(?,?)',['preview',1]));
    ck($preview>$id&&!$db->inTransaction()&&cms_query($db,'SELECT 1 FROM '.$table.' WHERE payload=?',['preview'])->fetchColumn()===false,'rollback-only preview');
    $failure=new DomainException('portable rollback fixture');
    try {
        cms_transaction($db,static function(PDO $db) use($table,$failure): void {
            cms_query($db,'INSERT INTO '.$table.'(payload,clock) VALUES(?,?)',['failure',1]);
            throw $failure;
        });
        throw new LogicException('Expected original failure.');
    } catch(DomainException $caught) {ck($caught===$failure,'original failure preserved');}
    ck(!$db->inTransaction()&&cms_query($db,'SELECT 1 FROM '.$table.' WHERE payload=?',['failure'])->fetchColumn()===false,'exception rollback');
    cms_transaction($db,static function(PDO $db) use($table,$payload,$id): void {
        denied(fn()=>cms_transaction($db,static fn()=>null));
        ck($db->inTransaction(),'nested refusal preserves outer transaction');
        denied(fn()=>cms_query($db,'SELECT ?',[[1]]));
        $rows=array_fill(0,401,['not inserted',1]);$rows[]=['invalid width'];
        denied(fn()=>cms_insert_batches($db,'INSERT INTO '.$table.'(payload,clock) VALUES',$rows));
        ck((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()===1,'invalid later batch has no partial write');
        ck(cms_query($db,'INSERT INTO '.$table.'(payload,clock) VALUES(?,?) ON CONFLICT(payload) DO NOTHING',[$payload,1])->rowCount()===0,'duplicate-only conflict');
        foreach([50=>100,150=>150] as $at=>$expect) {
            cms_query($db,'UPDATE '.$table.' SET clock=CASE WHEN clock>=? THEN clock ELSE ? END WHERE id=?',[$at,$at,$id]);
            ck((int)cms_query($db,'SELECT clock FROM '.$table.' WHERE id=?',[$id])->fetchColumn()===$expect,'monotonic portable clock');
        }
        $rows=[];for($i=0;$i<401;++$i) $rows[]=['row-'.$i,$i];
        cms_insert_batches($db,'INSERT INTO '.$table.'(payload,clock) VALUES',$rows);
        ck((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()===402,'bounded batches preserve all rows');
    });
    ck(!$db->inTransaction(),'outer commit');
}
// Use the SAME minimal logical ACL fixture with both native engines. This
// is not the physical site schema and deliberately does not install a CMS.
function ck_acl_portability(PDO $db,bool $pg=false): void {
    if($pg) $db->exec('CREATE SCHEMA cms_acl_fixture; SET search_path TO cms_acl_fixture,pg_catalog,pg_temp');
    try {
        $db->exec(file_get_contents(__DIR__.'/access-principals.sql'));
        $db->exec("CREATE TABLE core_account_individual(account_id bigint PRIMARY KEY);
            CREATE TABLE core_account_individual_permissions(account_id bigint,permission text,PRIMARY KEY(account_id,permission));
            CREATE TABLE core_account_individual_scopes(account_id bigint,type_key text,permissions bigint,PRIMARY KEY(account_id,type_key));
            CREATE TABLE core_content_access(type_key text PRIMARY KEY,visibility text,default_role text);
            CREATE TABLE core_content_roles(type_key text,role_key text,permissions bigint,PRIMARY KEY(type_key,role_key));
            CREATE TABLE core_content_account_roles(type_key text,account_id bigint,role_key text);
            CREATE TABLE core_content_group_roles(type_key text,group_id text,role_key text);
            CREATE TABLE core_placement_access(block_id bigint PRIMARY KEY,mode text,visibility text,default_role text);
            CREATE TABLE core_placement_roles(block_id bigint,role_key text,permissions bigint,PRIMARY KEY(block_id,role_key));
            CREATE TABLE core_placement_account_roles(block_id bigint,account_id bigint,role_key text);
            CREATE TABLE core_placement_group_roles(block_id bigint,group_id text,role_key text);
            CREATE TABLE core_workspaces(workspace_id text PRIMARY KEY,owner_account_id bigint,revision bigint,state text);
            INSERT INTO core_content_access VALUES('1','registered','reader'),('01','registered','reader');
            INSERT INTO core_content_roles VALUES('1','reader',1),('1','editor',7),('1','blocked',0),('01','reader',2),('01','editor',16);
            INSERT INTO core_content_group_roles VALUES('1','members','editor'),('1','staff','blocked'),('01','staff','editor');
            INSERT INTO core_placement_access VALUES(1,'local','registered','reader'),(2,'local','registered','reader');
            INSERT INTO core_placement_roles VALUES(1,'reader',1),(1,'editor',7),(1,'blocked',0),(2,'reader',2),(2,'editor',16);
            INSERT INTO core_placement_group_roles VALUES(1,'members','editor'),(1,'staff','blocked'),(2,'staff','editor');
            INSERT INTO core_workspaces VALUES('w',1,1,'active')");
        $id=$pg?'bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY':'INTEGER PRIMARY KEY';
        $db->exec("CREATE TABLE core_workspace_grants(grant_id $id,workspace_id text NOT NULL,scope_id text NOT NULL,
            principal text NOT NULL,account_id bigint,site_group_id text,project_group_id text,role_id text,mask bigint NOT NULL,
            UNIQUE(workspace_id,scope_id,principal,account_id))");
        ck(cms_database_values(2,['int','string'])==='(CAST(? AS BIGINT),CAST(? AS TEXT)),(CAST(? AS BIGINT),CAST(? AS TEXT))','fixed typed VALUES');
        foreach([[0,['int']],[401,['int','string']],[1,[]],[1,['float']]] as [$count,$types]) denied(fn()=>cms_database_values($count,$types));
        $now=time();
        $allowed=static fn(int $actor,string $p)=>(int)cms_query($db,cms_access_allowed_sql(true),[$actor,$now,$p])->fetchColumn();
        ck($allowed(1,'files.private')===1&&$allowed(2,'files.upload')===1,'live inherited site permission');
        ck(cms_query($db,cms_access_allowed_sql(true),[6,$now,'files.private'])->fetchColumn()===false,'site owner excluded');
        ck(cms_query($db,cms_access_allowed_sql(true),[5,$now,'files.private'])->fetchColumn()===false,'banned principal excluded');
        $mask=static fn(string $kind,int $actor,string|int $scope)=>(int)cms_query($db,cms_scoped_access_query($kind,'?'),[$actor,$now,$scope])->fetchColumn();
        ck($mask('type',1,'1')===7&&$mask('type',2,'1')===0&&$mask('type',2,'01')===16,'typed text scope and blocked precedence');
        ck($mask('placement',1,1)===7&&$mask('placement',2,1)===0&&$mask('placement',2,2)===16,'typed placement scope');
        $m=cms_query($db,cms_scoped_access_query('type',null),[2,$now])->fetchAll();
        $map=array_column($m,'permissions','type_key');
        ck(count($map)===2&&(int)$map['1']===0&&(int)$map['01']===16,'set-wide masks preserve distinct text identities');
        cms_query($db,"INSERT INTO core_content_account_roles VALUES('1',2,'editor')");
        ck($mask('type',2,'1')===7,'personal scope overrides blocked group');
        $group=static fn(int $actor,int $revision=1)=>cms_transaction($db,static fn(PDO $db)=>cms_resource_project_subject($db,'a',$actor,$revision));
        ck($group(1)['grants']===['project.files.edit','project.files.read'],'owner project ceiling exact ordered list');
        ck($group(2)['grants']===['project.files.read']&&$group(3)['grants']===[],'active and invited member distinction');
        ck($group(4)===null&&$group(5)===null&&$group(6)===null&&$group(2,2)===null,'invalid actor and stale revision denied');
        cms_query($db,"DELETE FROM core_named_role_assignments WHERE scope_kind='project' AND scope_key='a' AND account_id=2");
        ck($group(2)['grants']===[],'live grant revocation');
        $labels=cms_access_principal_labels($db,[
            ['principal'=>'account','account_id'=>2,'site_group_id'=>'','project_group_id'=>'','role_id'=>''],
            ['principal'=>'project_role','account_id'=>0,'site_group_id'=>'','project_group_id'=>'a','role_id'=>'reader']
        ]);
        ck($labels===['bob','Alpha / Reader'],'typed principal-label batch');
        ck(array_column(cms_access_group_catalog($db,'project',2),'group_id')===['a','b'],'live membership catalog');
        cms_transaction($db,static function(PDO $db): void {
            cms_access_relation_replace_inside($db,'site.role.permissions',['member'],['files.private','files.upload']);
            ck(cms_access_relation_values($db,'site.role.permissions',['member'])===['files.private','files.upload'],'portable named relation insertion');
            cms_access_relation_replace_inside($db,'site.role.permissions',['member'],['files.private']);
            ck(cms_access_relation_values($db,'site.role.permissions',['member'])===['files.private'],'portable named relation removal');
            cms_site_membership_delta_inside($db,[[2,'staff']],[]);
            ck(cms_access_relation_values($db,'site.account.groups',[2])===['members'],'portable typed membership removal');
        });
        ck($allowed(2,'files.upload')===0,'live site permission revocation');
        cms_query($db,'INSERT INTO core_account_individual VALUES(?)',[2]);
        ck($allowed(2,'files.private')===0&&$mask('type',2,'1')===0,'individual mode replaces grants');
        cms_query($db,"INSERT INTO core_account_individual_permissions VALUES(2,'files.private')");
        cms_query($db,"INSERT INTO core_account_individual_scopes VALUES(2,'1',32)");
        ck($allowed(2,'files.private')===1&&$mask('type',2,'1')===32&&$mask('type',2,'01')===0,'individual grant exact scope');
        $workspace=static fn(?int $actor)=>cms_transaction($db,static fn(PDO $db)=>cms_resource_workspace_subject($db,'w',$actor));
        $w=$workspace(2);
        ck((int)$w['actor_valid']===1&&(int)$w['actor_allowed']===1,'workspace actor and live permission');
        $w=$workspace(null);
        ck((int)$w['actor_valid']===0&&(int)$w['actor_allowed']===0,'nullable actor typed without becoming authorized');
        $grant=static fn(int $id,int $mask)=>['principal'=>'account','account_id'=>$id,'site_group_id'=>'','project_group_id'=>'','role_id'=>'','mask'=>$mask];
        $put=static fn(array $g)=>cms_transaction($db,static fn(PDO $db)=>cms_access_workspace_grants_replace_inside($db,'w','root',$g));
        $put([$grant(1,1),$grant(2,3)]);
        $before=cms_query($db,'SELECT grant_id FROM core_workspace_grants WHERE account_id=?',[2])->fetchColumn();
        $put([$grant(2,7),$grant(3,1)]);
        $after=cms_query($db,'SELECT grant_id,mask FROM core_workspace_grants WHERE account_id=?',[2])->fetch();
        ck($after['grant_id']===$before&&(int)$after['mask']===7,'changed grant preserves identity');
        ck((int)$db->query('SELECT count(*) FROM core_workspace_grants')->fetchColumn()===2&&cms_query($db,'SELECT 1 FROM core_workspace_grants WHERE account_id=?',[1])->fetchColumn()===false,'new grant and revoked grant exact delta');
        $put([$grant(2,7),$grant(3,1)]);
        ck(cms_query($db,'SELECT grant_id FROM core_workspace_grants WHERE account_id=?',[2])->fetchColumn()===$before,'unchanged grant untouched');
    } finally {
        if($db->inTransaction()) $db->rollBack();
        if($pg) $db->exec('SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_acl_fixture CASCADE');
    }
}
// Run actual common expressions and selected module SQL against the same
// disposable schema on both native engines. These are operation fixtures,
// not module schema installation or live external delivery qualification.
function ck_text_dialect(PDO $db,bool $pg=false): void {
    require_once dirname(__DIR__).'/modules/ai-chat/search.php';
    require_once dirname(__DIR__).'/modules/sitemap/state.php';
    if($pg) $db->exec('CREATE SCHEMA cms_dialect_fixture; SET search_path TO cms_dialect_fixture,pg_catalog,pg_temp');
    try {
        ck(CmsDatabaseConnections::adapter($db)===cms_database_adapter($pg?'postgresql':'sqlite'),'native connection retains its own dialect');
        $db->exec('CREATE TABLE text_fixture(id bigint PRIMARY KEY,title text NOT NULL,document text);
            CREATE TABLE core_accounts(id bigint PRIMARY KEY,login text NOT NULL);
            CREATE TABLE mod_ai_chat__messages(id bigint PRIMARY KEY,chat_id text,domain text,sender_id bigint,kind text,body text,locale text,created_at bigint);
            CREATE TABLE mod_sitemap__attempts(attempt_id text PRIMARY KEY,state text,created_at bigint,completed_at bigint,result_json text)');
        $rows=[
            [1,'Zulu','{"state":"accepted","untouched": [1,2]}','accepted'],
            [2,'alpha','{"state":"01"}','01'],
            [3,'Alpha','{"state":"1"}','1'],
            [4,'Äbc','{"state":"first","state":"last"}','first'],
            [5,'äbc','{"state":42}',null],
            [6,'Beta','{"state":null}',null],
            [7,'zulu','{"other":"accepted"}',null],
            [8,'beta','{"state":["accepted"]}',null],
            [9,'gamma','{"state":{"state":"accepted"}}',null],
            [10,'Gamma','["accepted"]',null],
            [11,'delta',null,null],
            [12,'Delta','{"state":"Привет café %_"}','Привет café %_']
        ];
        $expr=cms_database_json_text_sql($db,'t.document','state');
        foreach($rows as [$id,$title,$raw,$expected]) {
            cms_query($db,'INSERT INTO text_fixture VALUES(?,?,?)',[$id,$title,$raw]);
            $result=cms_query($db,"SELECT $expr AS extracted,document FROM text_fixture t WHERE id=?",[$id])->fetch();
            ck($result['extracted']===$expected&&$result['document']===$raw,'typed JSON member and preserved bytes '.$id);
        }
        ck(array_map('intval',cms_query($db,"SELECT id FROM text_fixture t WHERE $expr=?",['accepted'])->fetchAll(PDO::FETCH_COLUMN))===[1],'strict JSON string filter');
        ck(array_map('intval',cms_query($db,"SELECT id FROM text_fixture t WHERE $expr=?",['01'])->fetchAll(PDO::FETCH_COLUMN))===[2],'text identity not numeric');
        $order=cms_database_ascii_order_sql($db,'t.title');
        ck(array_map('intval',$db->query("SELECT id FROM text_fixture t ORDER BY $order,id")->fetchAll(PDO::FETCH_COLUMN))===[2,3,6,8,11,12,9,10,1,7,4,5],'ASCII NOCASE stable tie ordering');
        denied(fn()=>cms_database_contains_sql($db,'title OR 1=1'));
        denied(fn()=>cms_database_json_text_sql($db,'document',"x'"));
        denied(fn()=>cms_database_ascii_order_sql($db,'title DESC'));
        $db->exec("INSERT INTO core_accounts VALUES(1,'alice')");
        foreach([[1,'a','member','Привет hidden'],[2,'a','member','Привет %_'],[3,'b','member','Привет other'],[4,'a','guest','Привет guest'],[5,'a','member','привет'],[6,'a','member',"x' OR 1=1 --"]] as [$id,$chat,$domain,$body])
            cms_query($db,"INSERT INTO mod_ai_chat__messages VALUES(?,?,?,1,'user',?,'en',1)",[$id,$chat,$domain,$body]);
        $sql=cms_chat_search_sql($db);
        foreach([['Привет',2],['%_',2],['привет',5],["x' OR 1=1 --",6]] as [$term,$id]) {
            $args=['a',1,$term];
            $total=(int)cms_query($db,$sql['count'],$args)->fetchColumn();
            $hits=cms_query($db,$sql['items'],[...$args,10,0])->fetchAll();
            ck($total===1&&count($hits)===1&&(int)$hits[0]['id']===$id&&$hits[0]['author']==='alice','real chat query literal and private cutoff');
        }
        ck((int)cms_query($db,$sql['count'],['a',1,'absent'])->fetchColumn()===0,'no search match');
        cms_query($db,"INSERT INTO mod_sitemap__attempts VALUES(?,'queued',100,NULL,NULL)",['attempt']);
        $finish=static fn(PDO $db)=>mod_sitemap__complete_inside($db,'attempt',mod_sitemap__result('accepted',200),80);
        cms_rollback_snapshot($db,$finish);
        ck($db->query("SELECT state FROM mod_sitemap__attempts")->fetchColumn()==='queued','module write rolls back');
        cms_transaction($db,$finish);
        $state=cms_database_json_text_sql($db,'result_json','state');
        $row=$db->query("SELECT state,completed_at,$state AS result_state FROM mod_sitemap__attempts")->fetch();
        ck($row['state']==='done'&&(int)$row['completed_at']===100&&$row['result_state']==='accepted','real module completion and monotonic clock');
        denied(fn()=>cms_transaction($db,$finish));
        if($pg) {
            try {
                cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,['id'=>'sitemap'],false));
                throw new LogicException('Unqualified module installation accepted.');
            } catch(DomainException $e) {ck($e->getMessage()==='Module schema backend is not qualified.','unqualified module DDL rejected');}
        }
    } finally {
        if($db->inTransaction()) $db->rollBack();
        if($pg) $db->exec('SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_dialect_fixture CASCADE');
    }
}
// Driver errors are classified without logging SQL, parameters or driver text.
function ck_failure_classes(CmsDatabaseAdapter $adapter,array $cases): void {
    foreach($cases as [$state,$native,$expected]) {
        $e=new PDOException('private driver text');
        $e->errorInfo=[$state,$native,'private driver text'];
        ck($adapter->failureClass($e)===$expected,'database error class '.$expected);
    }
    ck($adapter->failureClass(new RuntimeException('other'))==='unknown','non-driver exception is not retryable evidence');
}
function ck_postgresql_reservations(CmsPostgresqlAdapter $adapter,PDO $a,PDO $b): void {
    $a->exec("CREATE TABLE cms_site.core_write_scopes(scope_key text PRIMARY KEY,generation bigint NOT NULL CHECK(generation>=0));
        INSERT INTO cms_site.core_write_scopes VALUES('legacy',0),('independent-a',0),('independent-b',0)");
    $generation=static fn(PDO $db,string $key)=>(int)cms_query($db,'SELECT generation FROM cms_site.core_write_scopes WHERE scope_key=?',[$key])->fetchColumn();
    denied(fn()=> $adapter->reserveWriter($a,'records'));
    denied(fn()=>cms_transaction($a,static fn(PDO $db)=>$adapter->reserveWriter($db,'unknown')));
    denied(fn()=>cms_transaction($a,static fn(PDO $db)=>$adapter->reserveScope($db,'not-provisioned')));
    denied(fn()=>cms_transaction($a,static fn(PDO $db)=>$adapter->reserveScope($db,'bad scope')));
    ck(cms_rollback_snapshot($a,static function(PDO $db) use($adapter,$generation): int {
        cms_database_reserve_writer($db,'records');return $generation($db,'legacy');
    })===1&&$generation($a,'legacy')===0,'writer guard rolls back');
    cms_transaction($a,static function(PDO $db) use($adapter): void {
        $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        denied(fn()=> $adapter->reserveWriter($db,'records'));
    });
    $a->beginTransaction();
    try {
        ck($generation($a,'legacy')===0,'existing writer snapshot');
        cms_transaction($b,static fn(PDO $db)=>$adapter->reserveWriter($db,'page'));
        try {
            $adapter->reserveWriter($a,'material');
            throw new LogicException('Stale broad writer was accepted.');
        } catch(PDOException $e) {ck($adapter->failureClass($e)==='serialization','stale guard fails with serialization conflict');}
    } finally {if($a->inTransaction()) $a->rollBack();}
    ck($generation($a,'legacy')===1,'committed guard preserved');
    cms_transaction($a,static fn(PDO $db)=>$adapter->reserveWriter($db,'placement'));
    ck($generation($a,'legacy')===2,'fresh transaction acquires same legacy guard');
    // These are pre-provisioned, independent fixture scopes, not a declaration
    // of independence of any current site ACL or document operation.
    $a->beginTransaction();
    try {
        $adapter->reserveScope($a,'independent-a');
        cms_transaction($b,static fn(PDO $db)=>$adapter->reserveScope($db,'independent-b'));
        ck($a->commit(),'independent guard commit');
    } finally {if($a->inTransaction()) $a->rollBack();}
    ck($generation($a,'independent-a')===1&&$generation($a,'independent-b')===1,'independent rows can progress concurrently');
    ck_failure_classes($adapter,[
        ['40001',7,'serialization'],['40P01',7,'deadlock'],['55P03',7,'locked'],
        ['57014',7,'cancelled'],['23505',7,'constraint'],['25006',7,'read_only'],
        ['08006',7,'connection'],['53100',7,'capacity'],['XX001',7,'corrupt'],['HY000',7,'unknown']
    ]);
}
$catalogue=cms_database_backends();
ck(array_keys($catalogue)===['sqlite','postgresql']&&$catalogue['sqlite']['installable']&&!$catalogue['postgresql']['installable'],'honest backend readiness');
ck(cms_database_install_engine('sqlite')==='sqlite','current installation engine');
foreach(['postgresql','mysql','sqlite:other',null,[]] as $engine) denied(fn()=>cms_database_install_engine($engine));
denied(fn()=>cms_database_adapter('../unknown'));
$pg=['host'=>'db.example.test','database'=>'cms_fixture','user'=>'cms_user','password'=>'secret ;= value'];
$spec=CmsPostgresqlAdapter::connectionSpec($pg);
ck($spec['dsn']==='pgsql:host=db.example.test;port=5432;dbname=cms_fixture;connect_timeout=5;sslmode=verify-full'&&
    $spec['user']===$pg['user']&&$spec['password']===$pg['password']&&!str_contains($spec['dsn'],'secret'),'TLS and separate credential parameters');
foreach([
    ['host'=>'db.example.test;sslmode=disable'],['host'=>"db.example.test\nuser=postgres"],['host'=>'/tmp/../other'],
    ['host'=>'-bad.example'],['port'=>'5432'],['port'=>65536],['database'=>'cms;user=postgres'],['user'=>'a b'],
    ['password'=>"bad\0secret"],['sslmode'=>'disable'],['dsn'=>'pgsql:host=other']
] as $bad) denied(fn()=>CmsPostgresqlAdapter::connectionSpec(array_replace($pg,$bad)));
ck(str_ends_with(CmsPostgresqlAdapter::connectionSpec(array_replace($pg,['host'=>'/var/run/postgresql']))['dsn'],'sslmode=disable'),'explicit local socket');
$adapter=cms_database_adapter('sqlite');
ck($adapter===cms_database_adapter('sqlite')&&$adapter instanceof CmsSqliteAdapter,'fixed stateless adapter');
ck(cms_database_site_adapter()===$adapter,'site adapter is explicitly qualified SQLite');
if(($argv[1]??'')==='--postgresql') {
    $host=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($host)||!str_starts_with($host,'/')||!is_string($port)||!ctype_digit($port)||!is_string($user))
        throw new LogicException('Disposable local PostgreSQL test configuration required.');
    $config=['host'=>$host,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user];
    $adapter=cms_database_adapter('postgresql');
    ck($adapter->available(),'actual PDO_PGSQL driver');
    $a=$adapter->connect($config);$b=$adapter->connect($config);
    ck($a->query('SELECT current_database()')->fetchColumn()==='cms_adapter_fixture','exact isolated test database');
    ck($a->query('SHOW default_transaction_isolation')->fetchColumn()==='serializable'&&
        $a->query('SHOW TimeZone')->fetchColumn()==='UTC','stable snapshot policy');
    ck($a->query('SHOW search_path')->fetchColumn()==='pg_catalog, pg_temp','explicit schema qualification');
    ck((int)$a->query('SHOW server_version_num')->fetchColumn()>=CmsPostgresqlAdapter::MIN_SERVER_VERSION,'actual supported server version');
    $a->exec('CREATE SCHEMA cms_fixture; CREATE SCHEMA cms_site');
    try {
        cms_transaction($a,static function(PDO $db): void {
            $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
            $db->exec(file_get_contents(dirname(__DIR__).'/system/database/postgresql/json.sql'));
        });
        ck_postgresql_reservations($adapter,$a,$b);
        $a->exec('CREATE TABLE cms_fixture.parent(id bigint PRIMARY KEY, revision bigint NOT NULL, payload text NOT NULL);
            CREATE TABLE cms_fixture.child(id bigint PRIMARY KEY, parent_id bigint REFERENCES cms_fixture.parent(id));
            CREATE TABLE cms_fixture.operations(id bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY, payload text NOT NULL UNIQUE, clock bigint NOT NULL)');
        ck_common_operations($a,'cms_fixture.operations');
        ck_acl_portability($a,true);
        ck_text_dialect($a,true);
        cms_transaction($a,static fn(PDO $db)=>cms_query($db,'INSERT INTO cms_fixture.parent VALUES(?,?,?)',[1,1,'original']));
        try {
            cms_transaction($a,static function(PDO $db): void {
                cms_query($db,'UPDATE cms_fixture.parent SET payload=? WHERE id=?',['rollback',1]);
                throw new LogicException('fixture rollback');
            });
            throw new RuntimeException('Expected rollback.');
        } catch(LogicException $e) {ck($e->getMessage()==='fixture rollback','transaction rollback');}
        ck($a->query('SELECT payload FROM cms_fixture.parent WHERE id=1')->fetchColumn()==='original','rollback preserves original bytes');
        denied(fn()=>cms_transaction($a,static fn(PDO $db)=>cms_query($db,'INSERT INTO cms_fixture.child VALUES(?,?)',[1,99])));
        ck(!$a->inTransaction(),'FK rejection rolled back');
        $a->beginTransaction();
        try {
            ck((int)$a->query('SELECT revision FROM cms_fixture.parent WHERE id=1')->fetchColumn()===1,'first transaction snapshot');
            cms_transaction($b,static fn(PDO $db)=>cms_query($db,'UPDATE cms_fixture.parent SET revision=2,payload=? WHERE id=1',['changed']));
            ck((int)$a->query('SELECT revision FROM cms_fixture.parent WHERE id=1')->fetchColumn()===1,'second connection commit cannot change existing snapshot');
            try {
                cms_query($a,'UPDATE cms_fixture.parent SET revision=revision+1 WHERE id=1 AND revision=1');
                throw new LogicException('Concurrent stale writer accepted.');
            } catch(PDOException $e) {ck((string)$e->getCode()==='40001','serialization failure is explicit; no automatic replay');}
        } finally {if($a->inTransaction()) $a->rollBack();}
        ck(cms_transaction($a,static fn(PDO $db)=>cms_query($db,'UPDATE cms_fixture.parent SET revision=revision+1 WHERE id=1 AND revision=1')->rowCount())===0,'stale CAS refused after fresh snapshot');
        $read=$adapter->connect($config,true);
        ck($read->query('SHOW transaction_read_only')->fetchColumn()==='on'&&
            $read->query('SELECT payload FROM cms_fixture.parent WHERE id=1')->fetchColumn()==='changed','readonly observes committed bytes');
        denied(fn()=>cms_transaction($read,static fn(PDO $db)=>cms_query($db,'DELETE FROM cms_fixture.parent WHERE id=?',[1])));
        try {
            cms_transaction($read,static fn(PDO $db)=>$adapter->reserveWriter($db,'records'));
            throw new LogicException('Read-only guard write accepted.');
        } catch(PDOException $e) {ck($adapter->failureClass($e)==='read_only','readonly writer guard refused');}
        ck(!$read->inTransaction(),'readonly refusal rolled back');
        $read=null;
    } finally {if($a->inTransaction()) $a->rollBack();$a->exec('DROP SCHEMA cms_site CASCADE; DROP SCHEMA cms_fixture CASCADE');}
    echo "POSTGRESQL_CONNECTION_CANDIDATE=PASS checks=$n version=".$adapter->version($b).PHP_EOL;
    exit;
}
ck($adapter->available(),'actual PDO_SQLITE driver');
$db=$adapter->connect(['path'=>':memory:']);
ck(cms_sqlite_supported($adapter->version($db)),'target SQLite version');
ck((int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1&&(int)$db->query('PRAGMA trusted_schema')->fetchColumn()===0&&
    (int)$db->query('PRAGMA busy_timeout')->fetchColumn()===5000,'original SQLite connection policy');
$ref=$adapter->reference(false);
ck((int)$ref->query('PRAGMA foreign_keys')->fetchColumn()===0&&(int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1,'isolated module reference only');
$ref=null;
$temporary=cms_db_connect('');
$temporary->exec('CREATE TABLE ranking(id INTEGER PRIMARY KEY); INSERT INTO ranking VALUES(1)');
ck((int)$temporary->query('SELECT count(*) FROM ranking')->fetchColumn()===1,'anonymous transient database remains supported');
$temporary=null;
denied(fn()=>cms_db_connect('',true));
$db->exec('CREATE TABLE core_records(revision INTEGER NOT NULL); CREATE TABLE core_parent(id INTEGER PRIMARY KEY); CREATE TABLE core_child(pid INTEGER REFERENCES core_parent(id));
    CREATE TABLE adapter_operations(id INTEGER PRIMARY KEY, payload TEXT NOT NULL UNIQUE, clock INTEGER NOT NULL) STRICT;');
ck_common_operations($db,'adapter_operations');
ck_acl_portability($adapter->connect(['path'=>':memory:']));
ck_text_dialect($adapter->connect(['path'=>':memory:']));
cms_transaction($db,static function(PDO $db): void {cms_database_reserve_writer($db);cms_query($db,'INSERT INTO core_parent VALUES(?)',[1]);});
denied(fn()=>cms_database_reserve_writer($db));
denied(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_database_reserve_writer($db,'invalid')));
ck_failure_classes($adapter,[
    ['HY000',5,'busy'],['HY000',517,'busy'],['HY000',6,'locked'],['HY000',8,'read_only'],
    ['HY000',9,'cancelled'],['HY000',10,'io'],['HY000',267,'corrupt'],
    ['HY000',26,'corrupt'],['HY000',13,'capacity'],['23000',2067,'constraint'],['HY000',1,'unknown']
]);
denied(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_child VALUES(?)',[99])));
ck(!$db->inTransaction()&&cms_sqlite_integrity_checks($db)===['integrity'=>true,'foreign_keys'=>true],'integrity and rollback');
ck(array_keys(iterator_to_array(cms_sqlite_schema_rows($db,true),false))===[0,1,2],'schema inventory');
$dir=sys_get_temp_dir().'/cms-db-adapter-'.bin2hex(random_bytes(12));mkdir($dir,0700);$path=$dir.'/fixture.sqlite3';
try {
    $file=cms_db_connect($path);$file->exec('CREATE TABLE fixture(id INTEGER PRIMARY KEY); INSERT INTO fixture VALUES(1); CREATE TABLE core_records(revision INTEGER NOT NULL)');
    chmod($path,0600);
    $other=$adapter->connect(['path'=>$path,'busy_timeout'=>0]);
    $file->beginTransaction();
    try {
        cms_database_reserve_writer($file);
        try {
            cms_transaction($other,static fn(PDO $db)=>cms_database_reserve_writer($db));
            throw new LogicException('Concurrent SQLite writer accepted.');
        } catch(PDOException $e) {ck(cms_database_failure_class($e)==='busy','actual competing SQLite writer refused');}
        ck(!$other->inTransaction(),'busy writer transaction rolled back');
    } finally {if($file->inTransaction()) $file->rollBack();}
    cms_transaction($other,static fn(PDO $db)=>cms_database_reserve_writer($db));
    ck(!$other->inTransaction(),'writer released on rollback');
    $file=null;$other=null;
    $digest=hash_file('sha256',$path);
    $read=$adapter->connect(['path'=>$path,'busy_timeout'=>1000],true);
    ck((int)$read->query('PRAGMA query_only')->fetchColumn()===1&&(int)$read->query('PRAGMA busy_timeout')->fetchColumn()===1000,'read-only diagnostic policy');
    denied(fn()=>$read->exec('DELETE FROM fixture'));
    denied(fn()=>cms_transaction($read,static fn(PDO $db)=>cms_database_reserve_writer($db)));
    ck((int)$read->query('SELECT count(*) FROM fixture')->fetchColumn()===1,'readonly data unchanged');
    $read=null;ck(hash_file('sha256',$path)===$digest,'read-only bytes unchanged');
} finally {foreach(glob($dir.'/*')?:[] as $p) unlink($p);rmdir($dir);}
echo "SQLITE_ADAPTER=PASS checks=$n version=".$adapter->version($db).PHP_EOL;
