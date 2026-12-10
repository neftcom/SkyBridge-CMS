<?php
// SPDX-License-Identifier: MIT
// Separate native logins, signed baseline receipt and transactional identity
// recovery. Only a disposable, local qualification database is touched.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/runtime-candidate.php';
define('CMS_PG_LIFECYCLE_TEST',true);
require_once __DIR__.'/postgresql-runtime-admission.php';
require_once dirname(__DIR__).'/system/database/postgresql/recovery.php';
require_once dirname(__DIR__).'/system/core/operation-events.php';
require_once dirname(__DIR__).'/modules/sitemap/state.php';
$n=0;
function lc_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function lc_reject(callable $fn,string $label): void {
    try {$fn();}
    catch(DomainException|InvalidArgumentException|RuntimeException|JsonException $e) {lc_check(true,$label);return;}
    throw new LogicException('Expected rejection: '.$label);
}
function lc_privilege(PDO $db,string $sql): void {
    try {cms_transaction($db,static fn(PDO $db)=>$db->exec($sql));}
    catch(PDOException $e) {
        lc_check(($e->errorInfo[0]??null)==='42501'&&!$db->inTransaction(),'runtime privilege denied');
        return;
    }
    throw new LogicException('Runtime unexpectedly changed protected database state.');
}
function lc_json(array $value): string {return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');
$owner=getenv('CMS_TEST_PG_USER');$runtime=getenv('CMS_TEST_PG_RUNTIME');
if(count($argv)!==1||!is_string($socket)||!str_starts_with($socket,'/')||!is_string($port)||!ctype_digit($port)||
    !is_string($owner)||!is_string($runtime)||$runtime!=='cms_fixture_runtime'||!function_exists('sodium_crypto_sign_keypair'))
    throw new LogicException('Local split-role qualification environment required.');
$config=['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$owner];
$adapter=cms_database_adapter('postgresql');$admin=$adapter->connect($config);
$roles=new CmsPostgresqlRoles($owner,$runtime);
$ids=[];foreach(glob(dirname(__DIR__).'/modules/*/module.json')?:[] as $path) $ids[]=basename(dirname($path));
$plan=CmsPostgresqlSchemaPlan::create($ids);
$dir=sys_get_temp_dir().'/cms-pg-receipt-'.bin2hex(random_bytes(16));
if(!mkdir($dir,0700)) throw new RuntimeException('Cannot initialize private receipt fixture.');
$path=$dir.'/baseline.json';$created=false;$client=null;
try {
    $reference=$plan->reference($admin,$roles);
    lc_check($reference===$plan->reference($admin,$roles),'deterministic split-role reference');
    $applied=cms_transaction($admin,static fn(PDO $db)=>$plan->applyFixtureInside($db,$roles));$created=true;
    lc_check($applied===$reference,'actual split-role schema matches independent reference');
    $context=CmsPostgresqlSignedReceipt::context(bin2hex(random_bytes(16)),'cms_adapter_fixture',$roles);
    $keys=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
    sodium_memzero($keys);
    $payload=lc_json($context+['reference'=>$reference]);
    $wire=lc_json(['payload'=>base64_encode($payload),
        'signature'=>bin2hex(sodium_crypto_sign_detached(CmsPostgresqlSignedReceipt::DOMAIN.$payload,$secret))]);
    sodium_memzero($secret);
    $verified=CmsPostgresqlSignedReceipt::verify($wire,$public,$context,$plan);
    $verified->persist($path);
    lc_check(is_file($path)&&(fileperms($path)&0777)===0600,'private authenticated receipt persisted');
    lc_reject(static fn()=>$verified->persist($path),'existing receipt cannot be replaced');
    lc_check(CmsPostgresqlSignedReceipt::load($path,$public,$context,$plan)->reference===$reference,'exact signed receipt loaded');
    $bad=json_decode($wire,true,32,JSON_THROW_ON_ERROR);$bad['signature']=str_repeat('0',128);
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify(lc_json($bad),$public,$context,$plan),'modified signature rejected');
    $bad=json_decode($wire,true,32,JSON_THROW_ON_ERROR);$bad['payload']=base64_encode(str_replace($reference['schema_sha256'],str_repeat('f',64),$payload));
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify(lc_json($bad),$public,$context,$plan),'modified signed payload rejected');
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify($wire,random_bytes(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES),$context,$plan),'wrong trusted key rejected');
    $wrong=$context;$wrong['site_id']=str_repeat('f',32);
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify($wire,$public,$wrong,$plan),'wrong site identity rejected');
    $wrong=$context;$wrong['database']='other_database';
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify($wire,$public,$wrong,$plan),'wrong database binding rejected');
    $other=CmsPostgresqlSchemaPlan::create([]);
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify($wire,$public,$context,$other),'wrong composition rejected');
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::verify($wire."\n",$public,$context,$plan),'noncanonical envelope rejected');
    chmod($path,0666);clearstatcache(true,$path);
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::load($path,$public,$context,$plan),'writable receipt rejected');
    chmod($path,0600);clearstatcache(true,$path);
    symlink($path,$dir.'/alias.json');
    lc_reject(static fn()=>CmsPostgresqlSignedReceipt::load($dir.'/alias.json',$public,$context,$plan),'symlink receipt rejected');
    unlink($dir.'/alias.json');
    lc_prepare_runtime_fixture($admin,$plan,$verified,$roles,$context);
    // Real distinct login, not SET ROLE on a schema-owner connection.
    $client=$adapter->connect(array_replace($config,['user'=>$runtime]));
    lc_check($client->query('SELECT current_user=session_user')->fetchColumn()===true&&
        $client->query('SELECT current_user')->fetchColumn()===$runtime,'separate runtime login');
    $client->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
    $admin->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
    cms_transaction($client,static fn(PDO $db)=>$verified->verifyInside($db,$plan,$roles,$context));
    lc_check(true,'runtime verifies trusted receipt and effective grants');
    // Same typed vendor configuration handler as SQLite, on the real
    // restricted runtime login. The fixture rolls back all logical changes.
    define('CMS_VENDOR_EDITOR_TEST_LIBRARY',true);
    require_once __DIR__.'/vendor-editor-lifecycle.php';
    editor_lifecycle_db_checks($client);

    cms_transaction($admin,static fn(PDO $db)=>$verified->verifyInside($db,$plan,$roles,$context,false));
    lc_check(true,'migration owner verifies same signed schema');
    lc_reject(static fn()=>cms_transaction($admin,static fn(PDO $db)=>$verified->verifyInside($db,$plan,$roles,$context)),'owner cannot masquerade as runtime');
    lc_reject(static fn()=>cms_transaction($client,static fn(PDO $db)=>$plan->applyFixtureInside($db,$roles)),'runtime cannot build schema');
    foreach([
        'CREATE TABLE cms_site.core_unapproved(id bigint)',
        'CREATE TEMP TABLE unapproved(id bigint)',
        'CREATE TABLE public.unapproved(id bigint)',
        'CREATE SCHEMA unapproved',
        'ALTER TABLE core_accounts ADD COLUMN unapproved bigint',
        'ALTER TABLE core_history_snapshots DISABLE TRIGGER core_history_snapshot_immutable',
        'DROP TABLE mod_sitemap__attempts',
        'TRUNCATE core_accounts CASCADE',
        'UPDATE core_module_schema SET version=version+1',
        'INSERT INTO core_schema_migrations(version,sha256,applied_at) VALUES('.CMS_DB_SCHEMA.',repeat(\'a\',64),1)',
        'DELETE FROM core_operation_events',
        "SELECT setval('cms_site.core_accounts_id_seq',10000)",
        'SET ROLE '.cms_pg_identifier($owner),
        'SET session_replication_role TO replica'
    ] as $sql) lc_privilege($client,$sql);
    lc_runtime_admission_checks($client,$admin,$plan,$verified,$roles,$context);
    $create=static fn(PDO $db,string $login)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',[$login,$login.'@example.test','fixture',time()]);
    $id=CmsPostgresqlRuntimeCandidate::run($client,$plan,$verified,$roles,$context,static function(PDO $db) use($create): int {
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        cms_module_prepare_inside($db,'avatars');
        cms_database_reserve_writer($db);
        $id=$create($db,'runtime-fixture');
        cms_store_record_upsert($db,'core_records',['space'=>'core','key'=>'runtime.json'],'json','{"fixture":true}');
        cms_store_record_upsert($db,'mod_avatars__records',['space'=>'module:avatars','key'=>'runtime.json'],'json','{"fixture":true}');
        cms_core_event_append($db,'public.catalog.changed',null,'catalog',0,time());
        return $id;
    });
    lc_check($id>0&&(int)$client->query('SELECT count(*) FROM core_operation_events')->fetchColumn()===1&&
        $client->query("SELECT payload FROM mod_avatars__records WHERE record_key='runtime.json'")->fetchColumn()==='{"fixture":true}','runtime core/module writers and identity/trigger privileges');
    $scope=str_repeat('a',64);
    CmsPostgresqlRuntimeCandidate::run($client,$plan,$verified,$roles,$context,static function(PDO $db) use($scope): void {
        cms_module_prepare_inside($db,'sitemap');
        $origin='https://example.test';$now=time();
        cms_query($db,'INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,updated_at) VALUES(?,?,?,?,1,1,?)',[$scope,$origin,'bing',$origin.'/',$now]);
        $c=mod_sitemap__connection($db,$scope);
        lc_check(mod_sitemap__insert_attempt($db,$c,'monitor','manual',str_repeat('a',32),$now),'runtime owned SQL module writer');
    });
    cms_transaction($client,static fn(PDO $db)=>$verified->verifyInside($db,$plan,$roles,$context));
    lc_check(true,'ordinary writes do not alter authenticated schema receipt');
    cms_rollback_snapshot($admin,static function(PDO $db) use($runtime,$verified,$plan,$roles,$context): void {
        $db->exec('GRANT UPDATE ON cms_site.core_module_schema TO '.cms_pg_identifier($runtime));
        lc_reject(static fn()=>$verified->verifyInside($db,$plan,$roles,$context,false),'unexpected effective grant rejected');
    });
    require_once __DIR__.'/postgresql-update-state.php';
    $capture=static fn(PDO $db)=>CmsPostgresqlUpdateState::captureInside($db,$plan,$verified,$roles,$context,16*1024*1024,1024*1024);
    lc_reject(static fn()=>cms_rollback_snapshot($admin,$capture),'open admission blocks full update-state evidence');
    lc_reject(static fn()=>cms_transaction($admin,static fn(PDO $db)=>cms_pg_fixture_reseed_inside($db,$plan,$reference)),'open connection admission blocks recovery');
    $admin->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');
    lc_reject(static fn()=>cms_rollback_snapshot($admin,$capture),'connected runtime blocks full update-state evidence');
    lc_reject(static fn()=>cms_transaction($admin,static fn(PDO $db)=>cms_pg_fixture_reseed_inside($db,$plan,$reference)),'live second connection blocks identity recovery');
    // Explicitly terminate only this test login's own backend. The expected
    // transport failure is verified by observing server-side process exit;
    // neither the owner nor the recovery routine kills other sessions.
    $clientPid=(int)$client->query('SELECT pg_catalog.pg_backend_pid()')->fetchColumn();
    try {$client->query('SELECT pg_catalog.pg_terminate_backend(pg_catalog.pg_backend_pid())')->closeCursor();}
    catch(PDOException $closed) {unset($closed);}
    $client=null;gc_collect_cycles();
    $drained=false;
    for($i=0;$i<500;$i++) {
        $admin->query('SELECT pg_catalog.pg_stat_clear_snapshot()')->closeCursor();
        if($admin->query("SELECT 1 FROM pg_catalog.pg_stat_activity WHERE datname=current_database() AND pid<>pg_backend_pid() LIMIT 1")->fetchColumn()===false) {
            $drained=true;break;
        }
        usleep(10000);
    }
    if(!$drained) {
        $other=$admin->query("SELECT pid,usename,backend_type,state FROM pg_catalog.pg_stat_activity
            WHERE datname=current_database() AND pid<>pg_backend_pid() ORDER BY pid")->fetchAll();
        echo 'FIXTURE_BACKEND_DRAIN_FAILURE '.lc_json(['runtime_pid'=>$clientPid,'remaining'=>$other]).PHP_EOL;
    }
    lc_check($drained,'runtime backend drained with admissions closed');
    lc_update_state_checks($admin,$plan,$verified,$roles,$context,$id);
    // Explicit restored identifiers do not advance PostgreSQL sequences.
    // Recovery must keep both the surviving maximum and the current counter.
    cms_transaction($admin,static function(PDO $db): void {
        cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1000,?,?,?,1,?)',['restored-fixture','restored-fixture@example.test','fixture',time()]);
    });
    $state=static fn()=> $admin->query('SELECT last_value,is_called FROM cms_site.core_accounts_id_seq')->fetch();
    $before=$state();
    $preview=cms_rollback_snapshot($admin,static fn(PDO $db)=>cms_pg_fixture_reseed_inside($db,$plan,$reference));
    lc_check(($preview['core_accounts_id_seq']??null)===1001&&$state()===$before,'sequence restart preview rolls back');
    $applied=cms_transaction($admin,static fn(PDO $db)=>cms_pg_fixture_reseed_inside($db,$plan,$reference));
    lc_check(($applied['core_accounts_id_seq']??null)===1001,'identity recovery advances restored high ID');
    $next=cms_transaction($admin,static fn(PDO $db)=>$create($db,'after-restore'));
    lc_check($next===1001,'first generated identity after recovery');
    cms_query($admin,'DELETE FROM core_accounts WHERE id=?',[$next]);
    $applied=cms_transaction($admin,static fn(PDO $db)=>cms_pg_fixture_reseed_inside($db,$plan,$reference));
    lc_check(!isset($applied['core_accounts_id_seq'])&&cms_transaction($admin,static fn(PDO $db)=>$create($db,'after-delete'))===1002,'recovery does not rewind deleted high water mark');
    cms_transaction($admin,static fn(PDO $db)=>$verified->verifyInside($db,$plan,$roles,$context,false));
    lc_check(true,'recovery preserves physical schema fingerprint');
    echo 'POSTGRESQL_LIFECYCLE_CANDIDATE=PASS checks='.$n.' modules='.count($ids).' owned_sequences='.count(cms_transaction($admin,static fn(PDO $db)=>cms_pg_schema_sequences($db))).PHP_EOL;
} finally {
    $client=null;
    if($admin->inTransaction()) $admin->rollBack();
    if($created) {
        $admin->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
        $admin->exec('SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_site CASCADE');
    }
    foreach(glob($dir.'/*')?:[] as $file) unlink($file);
    rmdir($dir);
}
