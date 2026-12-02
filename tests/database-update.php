<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-update-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data',0700,true);
require dirname(__DIR__).'/system/core/db-update.php';
require dirname(__DIR__).'/system/content-backup.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Database update scenario '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|DomainException $e){ck(true);return;}throw new LogicException('Invalid update accepted.');}
try {
    sps_private_area('core');$db=cms_db_connect(cms_db_path());chmod(cms_db_path(),0600);cms_db_require_version($db);
    cms_transaction($db,static function(PDO $db) {
        foreach(cms_core_base_sql() as $sql) $db->exec($sql);
        $db->exec('PRAGMA user_version=38');
        cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',['fixture','fixture@example.test','fixture-hash',1,1]);
        cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('a',64),1,'https://example.test',2000000000]);
    });
    $plan=cms_db_update_plan($db);
    ck($plan['from']===38&&$plan['target']===CMS_DB_SCHEMA&&$plan['changed']);
    ck((int)$db->query('PRAGMA user_version')->fetchColumn()===38);
    reject(fn()=>cms_db_apply_update($db,str_repeat('0',64)));
    ck(!glob(sps_private_area('db-updates').'/*/checkpoint.json'));
    $guard=sps_storage_lock(sps_private_area('core').'/schema.lock',true);
    try {reject(fn()=>cms_db_apply_update($db,$plan['id']));} finally {fclose($guard);}
    $db->exec('PRAGMA user_version=25');
    reject(fn()=>cms_db_update_plan($db));
    $db->exec('PRAGMA user_version=38');
    $db->exec('CREATE INDEX core_unexpected ON core_accounts(created_at)');
    reject(fn()=>cms_db_update_plan($db));
    $db->exec('DROP INDEX core_unexpected');
    $a=cms_db_checkpoint_create($db,$plan);$b=cms_db_checkpoint_create($db,$plan);
    ck($a['id']!==$b['id']&&cms_db_checkpoint_verify($a['id'])===$a);
    $result=cms_db_apply_update($db,$plan['id']);
    ck($result['status']==='UPDATED'&&$result['schema']===CMS_DB_SCHEMA&&is_string($result['checkpoint']));
    ck(cms_db_checkpoint_verify($result['checkpoint'])['database']['schema']===38);
    ck((int)$db->query('PRAGMA user_version')->fetchColumn()===CMS_DB_SCHEMA);
    ck($db->query('SELECT login FROM core_accounts')->fetchColumn()==='fixture');
    ck((int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1);
    ck(str_contains($db->query("SELECT sql FROM sqlite_schema WHERE name='core_content_entries'")->fetchColumn(),'locale NOT GLOB'));
    ck((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1);
    ck((int)$db->query('SELECT count(*) FROM core_schema_migrations')->fetchColumn()===CMS_DB_SCHEMA-CMS_DB_BASE);
    ck($db->query('SELECT sha256 FROM core_schema_migrations WHERE version=39')->fetchColumn()===hash_file('sha256',dirname(__DIR__).'/system/core/migrations/000039.sql'));
    ck($db->query('SELECT sha256 FROM core_schema_migrations WHERE version=40')->fetchColumn()===hash_file('sha256',dirname(__DIR__).'/system/core/migrations/000040.sql'));
    ck($db->query("SELECT sql FROM sqlite_schema WHERE name='core_page_blocks_module'")->fetchColumn()==='CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id)');
    $from39=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $from39->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');
    foreach(cms_core_base_sql() as $sql) $from39->exec($sql);
    $step39=cms_core_migration_steps(38,39)[39];$from39->exec($step39['sql']);
    cms_query($from39,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(39,?,1,NULL)',[$step39['sha256']]);
    $from39->exec('PRAGMA user_version=39');
    cms_core_verify_schema($from39,39);
    $from39->beginTransaction();cms_core_migrate_inside($from39,39,null);$from39->rollBack();
    cms_core_verify_schema($from39,39);
    cms_transaction($from39,static fn(PDO $db)=>cms_core_migrate_inside($db,39,null));
    cms_core_verify_schema($from39,CMS_DB_SCHEMA);
    ck(cms_core_objects($db)===cms_core_objects($from39));
    ck($from39->query('SELECT sha256 FROM core_schema_migrations WHERE version=39')->fetchColumn()===$step39['sha256']);
    unset($from39);
    $staged=cms_db_checkpoint_stage($a['id'],'stage-one');
    $copy=cms_db_connect($staged);
    ck((int)$copy->query('PRAGMA user_version')->fetchColumn()===38);
    ck($copy->query('SELECT login FROM core_accounts')->fetchColumn()==='fixture');
    ck((int)$copy->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0);
    $copy=null;reject(fn()=>cms_db_checkpoint_stage($a['id'],'stage-one'));
    $now=cms_db_update_plan($db);
    ck(!$now['changed']&&cms_db_apply_update($db,$now['id'])['status']==='CURRENT');
    $digest=$db->query('SELECT sha256 FROM core_schema_migrations WHERE version=39')->fetchColumn();
    cms_query($db,'UPDATE core_schema_migrations SET sha256=? WHERE version=39',[str_repeat('0',64)]);
    reject(fn()=>cms_db_update_plan($db));
    cms_query($db,'UPDATE core_schema_migrations SET sha256=? WHERE version=39',[$digest]);
    cms_db_integrity($db,true);
    file_put_contents(cms_db_checkpoint_directory($b['id']).'/site.sqlite3','tampered',FILE_APPEND);
    reject(fn()=>cms_db_checkpoint_verify($b['id']));
    ck(cms_db_checkpoint_verify($a['id'])===$a);
    echo "PASS: $n core upgrade, receipts, checkpoint, lock and recovery scenarios.\n";
} finally {unset($db,$copy);sps_backup_remove_tree(DR);}
