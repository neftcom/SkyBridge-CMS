<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-update-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data',0700,true);
require dirname(__DIR__).'/system/core/db-update.php';
require dirname(__DIR__).'/system/content-backup.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Database update scenario '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|LogicException $e){ck(true);return;}throw new LogicException('Invalid update accepted.');}
try {
    ck(CMS_DB_BASE===69&&CMS_DB_SCHEMA===70);
    ck(cms_core_migration_steps(CMS_DB_BASE,CMS_DB_BASE)===[]);
    foreach([0,38,39,40,41,42,43,44,45,46,47,48,49,50,51,52,53,54,55,56,57,58,59,60,61,62,CMS_DB_SCHEMA+1] as $v) reject(fn()=>cms_core_migration_steps($v));
    $legacy=cms_database_adapter('sqlite')->reference();
    foreach(cms_core_base_sql() as $sql) $legacy->exec($sql===cms_core_read_sql('paid-entitlements.sql')?
        file_get_contents(dirname(__DIR__).'/docs/experiments/access-services-03/tests/schema69-fixture.sql'):$sql);
    $legacy->exec('PRAGMA user_version=69');cms_core_verify_schema($legacy,69);
    cms_transaction($legacy,static fn(PDO $db)=>cms_core_migrate_inside($db,69,null));
    cms_core_verify_schema($legacy,70);cms_db_integrity($legacy,true);
    ck(cms_sqlite_schema_version($legacy)===70);
    $legacy=null;
    sps_private_area('core');$db=cms_db_connect(cms_db_path());chmod(cms_db_path(),0600);cms_db_require_version($db);
    cms_transaction($db,static function(PDO $db) {
        cms_core_install_inside($db);
        cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',['fixture','fixture@example.test','fixture-hash',1,1]);
        cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('a',64),1,'https://example.test',2000000000]);
    });
    ck((int)$db->query('PRAGMA user_version')->fetchColumn()===CMS_DB_SCHEMA);
    ck((int)$db->query('SELECT count(*) FROM core_schema_migrations')->fetchColumn()===CMS_DB_SCHEMA-CMS_DB_BASE);
    $plan=cms_db_update_plan($db);
    ck($plan['from']===CMS_DB_SCHEMA&&$plan['target']===CMS_DB_SCHEMA&&!$plan['changed']&&$plan['core']===[]);
    reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db)));
    reject(fn()=>cms_db_apply_update($db,str_repeat('0',64)));
    ck(!glob(sps_private_area('db-updates').'/*/checkpoint.json'));
    $guard=sps_storage_lock(sps_private_area('core').'/schema.lock',true);
    try {reject(fn()=>cms_db_apply_update($db,$plan['id']));} finally {fclose($guard);}
    foreach([38,39,40,41,42,43,44,45,46,47,48,49,50,51,52,53,54,55,56,57,58,59,60,61,62,CMS_DB_SCHEMA+1] as $v) {
        $db->exec('PRAGMA user_version='.$v);
        reject(fn()=>cms_db_update_plan($db));
    }
    $db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
    $db->exec('CREATE INDEX core_unexpected ON core_accounts(created_at)');
    reject(fn()=>cms_db_update_plan($db));$db->exec('DROP INDEX core_unexpected');
    cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,?)',[44,str_repeat('a',64),1,'historical']);
    reject(fn()=>cms_db_update_plan($db));
    cms_query($db,'DELETE FROM core_schema_migrations WHERE version=44');
    $a=cms_db_checkpoint_create($db,$plan);$b=cms_db_checkpoint_create($db,$plan);
    ck($a['id']!==$b['id']&&cms_db_checkpoint_verify($a['id'])===$a);
    require_once dirname(__DIR__).'/system/core/db-rehearsal.php';
    $checkpointFile=cms_db_checkpoint_directory($a['id']).'/site.sqlite3';$checkpointHash=hash_file('sha256',$checkpointFile);
    $drill=cms_db_rehearse('checkpoint',$a['id']);
    ck($drill['status']==='ISOLATED_CHECKS_PASSED'&&!$drill['activated']&&!$drill['site_qualified']&&$drill['checks']['credentials_revoked']);
    ck(hash_file('sha256',$checkpointFile)===$checkpointHash&&!glob(sps_data_path('temp/restore').'/rehearsal-*'));
    ck((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1);
    foreach(['-wal','-shm','-journal'] as $suffix) {
        file_put_contents($checkpointFile.$suffix,'unexpected');reject(fn()=>cms_db_checkpoint_verify($a['id']));unlink($checkpointFile.$suffix);
    }
    $result=cms_db_apply_update($db,$plan['id']);
    ck($result===['status'=>'CURRENT','schema'=>CMS_DB_SCHEMA,'checkpoint'=>null]);
    ck((int)$db->query('SELECT count(*) FROM core_schema_migrations')->fetchColumn()===CMS_DB_SCHEMA-CMS_DB_BASE);
    ck($db->query('SELECT login FROM core_accounts')->fetchColumn()==='fixture');
    ck((int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1);
    ck(str_contains($db->query("SELECT sql FROM sqlite_schema WHERE name='core_content_entries'")->fetchColumn(),'locale NOT GLOB'));
    ck((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1);
    ck($db->query("SELECT sql FROM sqlite_schema WHERE name='core_page_blocks_module'")->fetchColumn()==='CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id)');
    $staged=cms_db_checkpoint_stage($a['id'],'stage-one');$copy=cms_db_connect($staged);
    ck((int)$copy->query('PRAGMA user_version')->fetchColumn()===CMS_DB_SCHEMA);
    ck($copy->query('SELECT login FROM core_accounts')->fetchColumn()==='fixture');
    ck((int)$copy->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0);
    $copy=null;reject(fn()=>cms_db_checkpoint_stage($a['id'],'stage-one'));
    cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,1,NULL)',[CMS_DB_SCHEMA+1,str_repeat('c',64)]);
    reject(fn()=>cms_db_update_plan($db));
    cms_query($db,'DELETE FROM core_schema_migrations WHERE version=?',[CMS_DB_SCHEMA+1]);
    cms_db_integrity($db,true);
    file_put_contents(cms_db_checkpoint_directory($b['id']).'/site.sqlite3','tampered',FILE_APPEND);
    reject(fn()=>cms_db_checkpoint_verify($b['id']));
    ck(cms_db_checkpoint_verify($a['id'])===$a);
    require_once __DIR__.'/database-title-index-repair.php';
    title_repair_scheduler_checks($db);
    echo "PASS: $n core baseline, schema rejection, receipts, checkpoint, lock and recovery scenarios.\n";
} finally {unset($db,$copy);sps_backup_remove_tree(DR);}
