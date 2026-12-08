<?php
// SPDX-License-Identifier: MIT
// Read the freshly initialized isolated Veda candidate in a NEW PHP process.
// This is a deployment test tool, not a public route or installed site file.
if(PHP_SAPI!=='cli'||$argc!==2)exit(2);
$root=realpath($argv[1]);
if($root===false||$root!==$argv[1]||!is_dir($root)||
    !is_file($root.'/data/private/core/site.sqlite3')||
    is_link($root.'/data/private/core/site.sqlite3'))
    throw new RuntimeException('An initialized canonical test site is required.');
define('DR',$root);
require DR.'/system/install-site.php';
require_once DR.'/system/core/db-update.php';
require_once DR.'/system/classes/Module.dat';
$db=cms_db();
$GLOBALS['Config']=(object)cms_site_config($db);
if(cms_owner_row($db)===null||$GLOBALS['Config']->template!=='veda'||
    (int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==1||
    (int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()!==0||
    cms_core_site_block_selection($db)!==['geometry','position','astronomy','astrology'])
    throw new RuntimeException('Unexpected clean site state.');
foreach(['veda','astro-calculations','astro-calendar','astro-interpretation'] as $id)
    if(!Module::enabled($id))throw new RuntimeException('Unavailable module: '.$id);
cms_db_integrity($db,true);
cms_core_verify_schema($db,CMS_DB_SCHEMA);
echo "FRESH_SITE_DATABASE=PASS\n";
