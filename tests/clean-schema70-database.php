<?php
// SPDX-License-Identifier: MIT
// Verify the actual clean ZIP installation in a separate process.
if(PHP_SAPI!=='cli'||$argc!==3) exit(2);
$root=realpath($argv[1]);$theme=$argv[2];
if($root===false||$root!==$argv[1]||!in_array($theme,['base-minimal','veda'],true)||
    !str_starts_with($root,sys_get_temp_dir().'/cms-clean70-smoke-')||
    !is_file($root.'/data/private/core/site.sqlite3')||
    is_link($root.'/data/private/core/site.sqlite3')||
    file_exists($root.'/update')||file_exists($root.'/install/update'))
    throw new DomainException('Private freshly initialized test installation required.');
define('DR',$root);
require DR.'/system/install-site.php';
$db=cms_db_open_existing();
if(CMS_DB_SCHEMA!==70||cms_sqlite_schema_version($db)!==70||
    cms_site_config($db)['template']!==$theme||cms_owner_row($db)===null||
    (int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==1)
    throw new LogicException('Fresh schema, template or owner differs.');
cms_core_verify_schema($db,70);
cms_db_integrity($db,true);
foreach(['core_database_updates','core_service_trials','core_paid_entitlements','core_paid_uses'] as $table)
    if((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()!==0)
        throw new LogicException('Unexpected old database content: '.$table);
// The DDL is complete on the first open. Its integrity receipt has no update checkpoint.
$receipt=$db->query('SELECT version,sha256,checkpoint_id FROM core_schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC);
$expected=[['version'=>70,'sha256'=>cms_core_schema_contract()['steps'][70],'checkpoint_id'=>null]];
if($receipt!==$expected)
    throw new LogicException('Fresh schema 70 baseline receipt differs.');
cms_db_initialize($db);
if(cms_sqlite_schema_version($db)!==70||
    (int)$db->query('SELECT count(*) FROM core_database_updates')->fetchColumn()!==0||
    $db->query('SELECT version,sha256,checkpoint_id FROM core_schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC)!==$receipt)
    throw new LogicException('Opening a fresh site changed its schema history.');
echo 'FRESH_SCHEMA70=PASS theme='.$theme.' schema=70 executed_updates=0'.PHP_EOL;
