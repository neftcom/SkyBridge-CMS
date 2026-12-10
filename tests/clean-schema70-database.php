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
require_once DR.'/system/core/db-update.php';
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
if($db->query('SELECT 1 FROM core_schema_migrations WHERE checkpoint_id IS NOT NULL LIMIT 1')->fetchColumn()!==false||
    cms_db_update_plan($db)['changed'])
    throw new LogicException('Clean installation performed or requires a migration.');
echo 'FRESH_SCHEMA70=PASS theme='.$theme.PHP_EOL;
