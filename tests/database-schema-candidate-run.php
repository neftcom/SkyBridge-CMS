<?php
// Internal fixture companion; loaded by database-schema-candidate.php.
// Independently created receipt, never a self-approved live inventory.
// Alterations remain in a rollback-only transaction, so the tested schema
// is unchanged even on failure. No application or user rows enter a hash.
function sc_pg_schema_tamper_checks(PDO $db,CmsPostgresqlSchemaPlan $plan,array $reference): void {
    $reject=static function(callable $change,string $label) use($db,$plan,$reference): void {
        cms_rollback_snapshot($db,static function(PDO $db) use($change,$label,$plan,$reference): void {
            $change($db);
            try {$plan->verifyInside($db,$reference);}
            catch(RuntimeException $e) {sc_check(true,'schema tamper rejected: '.$label);return;}
            throw new LogicException('Schema tamper accepted: '.$label);
        });
    };
    $cases=[
        'changed column default'=>"ALTER TABLE core_accounts ALTER COLUMN banned_until SET DEFAULT 1",
        'added check'=>"ALTER TABLE core_accounts ADD CONSTRAINT fixture_extra_check CHECK(id>0)",
        'extra table'=>"CREATE TABLE core_fixture_extra(id bigint)",
        'extra module object'=>"CREATE TABLE mod_sitemap__unexpected(id bigint)",
        'changed view'=>"CREATE OR REPLACE VIEW core_groups AS SELECT group_id,title,revision,quota_bytes FROM core_group_records WHERE kind='site' AND false OFFSET 0",
        'disabled trigger'=>"ALTER TABLE core_history_snapshots DISABLE TRIGGER core_history_snapshot_immutable",
        'changed index'=>"DROP INDEX core_pages_order; CREATE INDEX core_pages_order ON core_pages(uid,position)",
        'changed function'=>"CREATE OR REPLACE FUNCTION core_history_snapshot_immutable_fn() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,cms_site,pg_temp AS $$ BEGIN RETURN NEW; END; $$",
        'changed identity sequence'=>"ALTER SEQUENCE core_accounts_id_seq INCREMENT BY 2",
        'unowned sequence'=>"CREATE SEQUENCE core_fixture_unowned",
        'changed table grant'=>"GRANT SELECT ON core_accounts TO PUBLIC",
        'changed schema grant'=>"GRANT USAGE ON SCHEMA cms_site TO PUBLIC",
        'foreign trigger binding'=>"CREATE TRIGGER fixture_cross_owner BEFORE UPDATE ON mod_sitemap__connections FOR EACH ROW EXECUTE FUNCTION core_history_snapshot_immutable_fn()",
        'module cross foreign key'=>"ALTER TABLE mod_sitemap__connections ADD COLUMN fixture_fk bigint REFERENCES mod_text_library__works(id)",
        'unsupported type'=>"CREATE TYPE core_fixture_enum AS ENUM ('x')",
        'external inbound FK'=>"CREATE TABLE public.cms_fixture_inbound(id bigint REFERENCES cms_site.core_accounts(id))",
        'extra policy'=>"CREATE POLICY fixture_open ON core_accounts USING (true)"
    ];
    foreach($cases as $label=>$sql) $reject(static fn(PDO $db)=>sc_exec($db,$sql),$label);
    $bad=$reference;$bad['schema_sha256']=str_repeat('0',64);
    try {cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$bad));throw new LogicException('Forged reference accepted.');}
    catch(RuntimeException $e) {sc_check(true,'forged fingerprint refused');}
    $ids=array_keys($plan->modules);
    // Removing even a no-table package changes composition identity.
    $none=null;foreach($plan->modules as $id=>$m) if($m['storage']==='none') {$none=$id;break;}
    if($none!==null) {
        $other=CmsPostgresqlSchemaPlan::create(array_values(array_diff($ids,[$none])));
        sc_check($other->sha256!==$plan->sha256,'no-table module participates in plan identity');
        try {cms_transaction($db,static fn(PDO $db)=>$other->verifyInside($db,$reference));throw new LogicException('Wrong composition accepted.');}
        catch(RuntimeException $e) {sc_check(true,'wrong module composition refused');}
    }
    cms_transaction($db,static function(PDO $db) use($plan,$reference): void {
        $before=$db->query('SHOW search_path')->fetchColumn();
        $plan->verifyInside($db,$reference);
        sc_check($db->query('SHOW search_path')->fetchColumn()===$before,'catalogue deparser restores caller search path');
    });
    sc_check(true,'all schema tampering rolled back');
}

require_once $root.'/system/database/postgresql/plan.php';
$selected=[];
foreach(glob($root.'/modules/*/module.json')?:[] as $path) $selected[]=basename(dirname($path));
$plan=CmsPostgresqlSchemaPlan::create($selected);
$ddl=$plan->ddl;$expected=array_keys($plan->tables);
// Physical trigger fragments stay consecutive and preserve the reviewed SQL.
// The logical schema version remains unchanged; a new physical plan digest
// requires fresh native PostgreSQL candidate evidence before admission.
$triggerParts=['system/database/postgresql/content-triggers.sql','system/database/postgresql/content-page-triggers.sql'];
$ddlPaths=array_keys($ddl);$first=array_search($triggerParts[0],$ddlPaths,true);
sc_check(is_int($first)&&array_slice($ddlPaths,$first,2)===$triggerParts,'ordered content trigger fragments');
foreach($triggerParts as $path)
    sc_check(strlen($ddl[$path])<=30000,'bounded physical trigger source '.$path);
sc_check(!cms_database_backends()['postgresql']['installable'],'honest candidate status');
sc_check(CmsPostgresqlSchemaPlan::create(array_reverse($selected))->sha256===$plan->sha256,'physical plan independent of module selection order');
try {CmsPostgresqlSchemaPlan::create([...$selected,$selected[0]]);throw new LogicException('Duplicate module accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'duplicate physical composition refused');}
try {CmsPostgresqlSchemaPlan::create(['unknown-physical-package']);throw new LogicException('Unknown module accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'unknown physical module refused');}
foreach([CMS_DB_SCHEMA-1,CMS_DB_SCHEMA+1] as $wrongVersion) {
    try {CmsPostgresqlSchemaPlan::create($selected,$wrongVersion);throw new LogicException('Unsupported migration accepted.');}
    catch(DomainException $e) {sc_check(true,'unsupported physical migration refused');}
}
$recordModules=[];$sqlModules=[];
$oldTemplate=sc_read($root.'/system/core/module-store.sql');
foreach($plan->modules as $id=>$scope) {
    $p=cms_module_package($id);
    if($scope['storage']==='sql') $sqlModules[$id]=['package'=>$p,'logical'=>cms_module_current_sql($p)];
    if($scope['storage']!=='records') continue;
    $prefix=$scope['prefix'];
    $old=str_replace(['core_record_rows','core_records','space TEXT NOT NULL,'],
        [$prefix.'record_rows',$prefix.'records',"space TEXT NOT NULL CHECK(space='module:".$id."'),"],$oldTemplate);
    sc_check(cms_module_migration_sql($p,1)===$old,'unchanged SQLite migration bytes '.$id);
    $recordModules[$id]=['package'=>$p,'prefix'=>$prefix];
}
sc_check(isset($sqlModules['sitemap']),'owned Sitemap physical candidate member');
$bad=$sqlModules['sitemap']['package'];$bad['database_candidates']['postgresql']['tables']=['core_accounts'];
try {cms_module_manifest_validate($bad,'sitemap');throw new LogicException('Foreign candidate table accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'foreign candidate ownership refused');}
$bad=$sqlModules['sitemap']['package'];$bad['database_candidates']['postgresql']['schema_version']++;
try {cms_module_manifest_validate($bad,'sitemap');throw new LogicException('Stale candidate version accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'stale candidate version refused');}
sc_check(count($expected)===count(array_unique($expected)),'no duplicate physical table claims');
sort($expected,SORT_STRING);
$logicalSources=cms_core_base_sql();
foreach($recordModules as $m) $logicalSources[]=cms_module_migration_sql($m['package'],1);
foreach($sqlModules as $m) $logicalSources[]=$m['logical'];
$logical=sc_logical_inventory($logicalSources);
$expectedLogical=array_values(array_diff($expected,['core_write_scopes']));
sc_check($expectedLogical===array_keys($logical['tables']),'all logical baseline and selected module tables covered');
$adapter=cms_database_adapter($pg?'postgresql':'sqlite');
if($pg) {
    $socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($socket)||!str_starts_with($socket,'/')||!is_string($port)||!ctype_digit($port)||!is_string($user))
        throw new LogicException('Disposable local PostgreSQL test configuration required.');
    $db=$adapter->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
    sc_check($db->query('SELECT current_database()')->fetchColumn()==='cms_adapter_fixture','exact isolated database');
    if((int)$db->query("SELECT count(*) FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()!==0)
        throw new LogicException('Candidate schema already exists; refuse replacement.');
} else {
    $db=$adapter->connect(['path'=>':memory:']);
    cms_db_require_version($db);
}
$created=false;
try {
    if($pg) {
        $corePlan=CmsPostgresqlSchemaPlan::create([]);
        $coreReference=$corePlan->reference($db);
        sc_check(array_keys($coreReference['scopes'])===['@core'],'core-only physical schema is independently buildable');
        $subset=CmsPostgresqlSchemaPlan::create(['sitemap','avatars','feeds']);
        $subsetReceipt=$subset->reference($db);
        sc_check(array_keys($subsetReceipt['scopes'])===['@core','avatars','feeds','sitemap']&&
            $subsetReceipt['scopes']['feeds']['objects']===0&&$subsetReceipt['scopes']['avatars']['objects']>0&&
            $subsetReceipt['scopes']['sitemap']['objects']>0,'selected SQL, record and no-table composition');
        $reference=$plan->reference($db);
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()===0,'reference DDL rollback');
        sc_check($reference===$plan->reference($db),'reference fingerprint independent of recreated object OIDs');
        cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));$created=true;
        // Test the actual unqualified shared readers/writers in this private
        // schema. A future site bootstrap must separately secure this choice.
        sc_exec($db,'SET search_path TO cms_site,pg_catalog,pg_temp');
        cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$reference));
        sc_check(true,'independent physical reference matches deployed schema');
        sc_domain_denied($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_install_inside($db));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_migrate_inside($db,CMS_DB_SCHEMA,null));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_verify_schema($db,CMS_DB_SCHEMA));
        $actual=$db->query("SELECT c.relname FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','p') ORDER BY c.relname")->fetchAll(PDO::FETCH_COLUMN);
        sort($actual,SORT_STRING);
        sc_check($actual===$expected,'exact declared candidate table inventory');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_namespace n ON n.oid=c.connamespace
            WHERE n.nspname='cms_site' AND NOT c.convalidated")->fetchColumn()===0,'all physical constraints validated');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_namespace n ON n.oid=c.connamespace
            JOIN pg_catalog.pg_class t ON t.oid=c.confrelid JOIN pg_catalog.pg_namespace target ON target.oid=t.relnamespace
            WHERE n.nspname='cms_site' AND c.contype='f' AND target.nspname<>'cms_site'")->fetchColumn()===0,'no cross-schema foreign keys');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_index i JOIN pg_catalog.pg_class t ON t.oid=i.indrelid
            JOIN pg_catalog.pg_namespace n ON n.oid=t.relnamespace
            WHERE n.nspname='cms_site' AND (NOT i.indisvalid OR NOT i.indisready)")->fetchColumn()===0,'all physical indexes valid');
        try {
            cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,['id'=>'sitemap'],false));
            throw new LogicException('Candidate DDL incorrectly enabled installation.');
        } catch(DomainException $e) {sc_check($e->getMessage()==='Module schema backend is not qualified.','runtime module gate stays closed');}
    } else {
        cms_transaction($db,static function(PDO $db) use($recordModules,$sqlModules): void {
            foreach(cms_core_base_sql() as $sql) sc_exec($db,$sql);
            foreach($recordModules as $m) sc_exec($db,cms_module_migration_sql($m['package'],1));
            foreach($sqlModules as $m) sc_exec($db,$m['logical']);
        });
        foreach($expected as $name) {
            if($name==='core_write_scopes') continue;
            sc_check(cms_query($db,"SELECT 1 FROM sqlite_schema WHERE name=? AND type='table'",[$name])->fetchColumn()!==false,'corresponding SQLite table '.$name);
        }
    }
    sc_physical_objects($db,$logical,$pg);
    if($pg) sc_pg_schema_tamper_checks($db,$plan,$reference);
    $now=4102444800;
    $create=static fn(string $login,string $email)=>cms_transaction($db,static fn(PDO $db)=>
        cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',[$login,$email,'fixture-hash',$now]));
    $alice=$create('Alice','Alice@example.test');$bob=$create('bob','bob@example.test');
    sc_check($alice>0&&$bob>$alice,'statement identity and 64-bit time');
    sc_denied($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['aLiCe','new@example.test','fixture',$now]));
    sc_denied($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['new','ALICE@example.test','fixture',$now]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_accounts SET email_checked=2 WHERE id=?',[$alice]));
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,?)',[$alice]);
    sc_acl_checks($db,$create,$alice);
    sc_content_checks($db,$create);
    sc_file_checks($db,$create);
    $probe=$pg?$adapter->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]):null;
    if($probe!==null) sc_exec($probe,'SET search_path TO cms_site,pg_catalog,pg_temp');
    sc_paid_checks($db,$create,$probe);
    $probe=null;
    // The full Veda fixture may add reviewed module-specific domain checks.
    // Open CMS uses this exact common test without any optional callback.
    if(function_exists('sc_edition_module_checks')) sc_edition_module_checks($db,$create);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$alice]));
    $token=str_repeat('a',64);
    cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[$token,$bob,'https://example.test',$now+100]);
    cms_query($db,"INSERT INTO core_native_device_requests(device_hash,user_hash,client_id,origin,scope,issued_at,expires_at,next_poll_at,poll_interval,state)
        VALUES(?,?,?,?,?,?,?,?,?,'pending')",[$token,str_repeat('b',64),'fixture','https://example.test','account.read',$now,$now+100,$now,5]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_native_device_requests SET state='approved' WHERE device_hash=?",[$token]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_native_device_requests SET device_hash=? WHERE device_hash=?",[str_repeat('z',64),$token]));
    $grant=str_repeat('c',32);
    cms_query($db,'INSERT INTO core_native_grants VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$grant,$bob,str_repeat('d',64),'fixture','https://example.test','account.read',str_repeat('e',64),str_repeat('f',64),$now,$now+100,$now+200]);
    cms_query($db,'INSERT INTO core_native_refresh_spent VALUES(?,?)',[str_repeat('1',64),$grant]);
    // Test the actual common rate bucket and logical record writer.
    cms_transaction($db,static function(PDO $db) use($now): void {
        sc_check(cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'first rate reservation');
        sc_check(cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'second rate reservation');
        sc_check(!cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'rate ceiling');
    });
    $bytes='{"name":"Привет café", "values":[1,2]}';
    cms_transaction($db,static function(PDO $db) use($bytes): void {
        cms_store_record_upsert($db,'core_records',['space'=>'core','key'=>'fixture.json'],'json',$bytes);
        cms_store_record_upsert($db,'core_records',['space'=>'core','key'=>'fixture.json'],'json',$bytes);
    });
    $r=$db->query("SELECT payload,revision FROM core_records WHERE space='core' AND record_key='fixture.json'")->fetch();
    sc_check($r['payload']===$bytes&&(int)$r['revision']===2,'record payload and revision unchanged by dialect');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('history','bad','text','x',1)"));
    foreach($recordModules as $id=>$m) {
        $prefix=$m['prefix'];$space='module:'.$id;
        cms_transaction($db,static function(PDO $db) use($prefix,$space,$bytes): void {
            cms_store_record_upsert($db,$prefix.'records',['space'=>$space,'key'=>'fixture.dat'],'rows',$bytes);
            cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,0,?)",[$space,'fixture.dat','one',$bytes]);
        });
        sc_check(cms_query($db,"SELECT fields_json FROM {$prefix}record_rows WHERE space=? AND record_key=? AND item_id=?",[$space,'fixture.dat','one'])->fetchColumn()===$bytes,'module row bytes '.$id);
        sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,1,?)",['module:other','fixture.dat','two',$bytes]));
        sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,0,?)",[$space,'fixture.dat','two',$bytes]));
        cms_query($db,"DELETE FROM {$prefix}records WHERE space=? AND record_key=?",[$space,'fixture.dat']);
        sc_check((int)$db->query("SELECT count(*) FROM {$prefix}record_rows")->fetchColumn()===0,'module row cascade '.$id);
    }
    cms_query($db,"INSERT INTO core_module_schema VALUES('sitemap','mod_sitemap__','sql',1,?)",[$now]);
    cms_query($db,'INSERT INTO core_module_migrations VALUES(?,?,?,?)',['sitemap',1,str_repeat('2',64),$now]);
    cms_query($db,"INSERT INTO core_module_objects VALUES('mod_sitemap__connections','sitemap','table',?)",[str_repeat('3',64)]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_module_objects VALUES('MOD_SITEMAP__CONNECTIONS','sitemap','table',?)",[str_repeat('3',64)]));
    cms_query($db,"DELETE FROM core_module_schema WHERE module_id='sitemap'");
    sc_check((int)$db->query('SELECT count(*) FROM core_module_migrations')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_module_objects')->fetchColumn()===0,'schema ownership metadata cascade');
    // Real scheduler reservation, claim and completion against actual DDL.
    // The test authorizer is deliberately a fixture, not a site ACL test.
    $key=str_repeat('4',32);$input='{"value":"Привет café"}';
    $reserve=static fn(PDO $db)=>cms_scheduler_reserve_inside($db,$bob,$key,'calculation.batch',$input,$now+1,$now,0,static fn()=>null);
    $createdJob=cms_transaction($db,$reserve);$replay=cms_transaction($db,$reserve);
    $job=$createdJob['row']['job_id'];
    sc_check($createdJob['created']&&!$replay['created']&&$replay['row']['job_id']===$job,'scheduler idempotency and writer barrier');
    cms_query($db,'INSERT INTO core_calculation_items(job_id,position,input_json) VALUES(?,0,?)',[$job,$input]);
    sc_check((int)$db->query('SELECT payload_bytes FROM core_calculation_items')->fetchColumn()===strlen($input),'generated UTF-8 byte budget');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_calculation_items SET result_json='{}' WHERE job_id=?",[$job]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_scheduled_operations SET input_json='[]' WHERE job_id=?",[$job]));
    $claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,$now+1,60));
    sc_check($claim['job_id']===$job&&$claim['state']==='leased','actual scheduler claim');
    sc_check(cms_transaction($db,static fn(PDO $db)=>cms_scheduler_lock_claim($db,$job,str_repeat('5',32),$now+1))===null,'stale lease refused');
    cms_transaction($db,static fn(PDO $db)=>cms_scheduler_finish($db,$claim,'completed',$now+2,['ok'=>true]));
    sc_check(cms_query($db,'SELECT state FROM core_scheduled_operations WHERE job_id=?',[$job])->fetchColumn()==='completed','actual scheduler completion');
    $events=(int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE subject=?',[$job])->fetchColumn();
    sc_check($events===3,'committed scheduler receipts');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_operation_events SET revision=99 WHERE subject=?',[$job]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_operation_events WHERE subject=?',[$job]));
    if($pg) sc_denied($db,static fn(PDO $db)=>sc_exec($db,'TRUNCATE core_operation_events'));
    cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$bob]);
    $jobRow=cms_query($db,'SELECT actor_id,state,input_json,last_result_json FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch();
    sc_check($jobRow===['actor_id'=>null,'state'=>'cancelled','input_json'=>'{}','last_result_json'=>null]&&
        (int)$db->query('SELECT count(*) FROM core_calculation_items')->fetchColumn()===0,'account erasure clears private calculation data');
    sc_check((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_native_grants')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_native_refresh_spent')->fetchColumn()===0,'session and native token cascade');
    sc_check((int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE subject=? AND actor_id=?',[$job,$bob])->fetchColumn()===$events,'historical actor survives erasure');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('scheduler.created',?,?,1,?)",[$bob,$job,$now]));
    // Actual Sitemap queue operates on the complete native module DDL.
    $scope=str_repeat('6',64);$origin='https://example.test';
    cms_query($db,'INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,updated_at) VALUES(?,?,?,?,1,1,?)',[$scope,$origin,'bing',$origin.'/',$now]);
    $connection=mod_sitemap__connection($db,$scope);
    $queue=static fn(string $k)=>cms_transaction($db,static fn(PDO $db)=>mod_sitemap__insert_attempt($db,$connection,'monitor','manual',$k,$now));
    $first=str_repeat('7',32);$second=str_repeat('8',32);
    sc_check($queue($first)&&!$queue($first)&&!$queue($second),'module request and pending uniqueness');
    $a=$db->query('SELECT attempt_id,sequence FROM mod_sitemap__attempts')->fetch();
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE mod_sitemap__attempts SET state='done' WHERE attempt_id=?",[$a['attempt_id']]));
    cms_transaction($db,static fn(PDO $db)=>mod_sitemap__complete_inside($db,$a['attempt_id'],mod_sitemap__result('observed',200),$now+1));
    sc_check(!$queue($first)&&$queue($second),'module replay terminal and next request');
    $seq=(int)$db->query('SELECT max(sequence) FROM mod_sitemap__attempts')->fetchColumn();
    sc_check($seq>(int)$a['sequence'],'module sequence monotonic');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM mod_sitemap__connections WHERE scope=?',[$scope]));
    if($pg) {
        cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$reference));
        sc_check(true,'reference fingerprint unchanged by actual application rows and sequence advances');
        echo 'POSTGRESQL_SCHEMA_PLAN_SHA256='.$reference['plan_sha256'].PHP_EOL;
        echo 'POSTGRESQL_SCHEMA_FINGERPRINT='.json_encode($reference,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    } else sc_check(cms_sqlite_integrity_checks($db,true)===['integrity'=>true,'foreign_keys'=>true],'SQLite reference integrity');
    echo ($pg?'POSTGRESQL_PHYSICAL_CANDIDATE':'SQLITE_PHYSICAL_REFERENCE')."=PASS checks=$n tables=".count($expected)." record_modules=".count($recordModules)." sql_modules=".count($sqlModules)." version=".$adapter->version($db).PHP_EOL;
    if($pg) foreach($ddl as $path=>$sql) echo 'SCHEMA_CANDIDATE_SHA256 '.$path.' '.hash('sha256',$sql).PHP_EOL;
} finally {
    if($db->inTransaction()) $db->rollBack();
    if($pg&&$created) sc_exec($db,'SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_site CASCADE');
}
