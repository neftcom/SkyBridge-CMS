<?php
// SPDX-License-Identifier: MIT
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
require_once dirname(__DIR__).'/system/database/portable-lifecycle.php';

function pt_lifecycle_empty(PDO $db,bool $pg): void {
    $prefix=$pg?'cms_site.':'main.';
    foreach(['core_module_schema','core_module_migrations','core_module_objects','core_schema_migrations'] as $name)
        pt_check((int)$db->query('SELECT count(*) FROM '.$prefix.$name)->fetchColumn()===0,'no partial lifecycle rows '.$name);
    if(!$pg) pt_check(cms_sqlite_schema_version($db)===0,'uninitialized SQLite schema version preserved on rollback');
}
function pt_lifecycle_restored(PDO $db,CmsPortableDataFixture $full,?array $reference): array {
    $pg=$reference!==null;
    $receipt=cms_rollback_snapshot($db,fn(PDO $db)=>CmsPortableLifecycleFixture::verifyInside($db,$full->plan,$reference));
    pt_check($receipt['backend']===($pg?'postgresql':'sqlite')&&$receipt['schema']===CMS_DB_SCHEMA&&
        $receipt['modules']===count($full->plan->modules)&&$receipt['objects']>0&&!$receipt['install_authorized'],
        'target-specific lifecycle metadata verified without install authorization');
    $expected=array_keys($full->plan->modules);
    if($pg) pt_check($receipt['runtime_lifecycle_pending']===$expected&&!$receipt['ordinary_sqlite_receipts_verified'],
        'native PostgreSQL metadata is not runtime lifecycle approval');
    else {
        $pending=[];
        pt_check($receipt['runtime_lifecycle_pending']===$pending&&
            $receipt['ordinary_sqlite_receipts_verified']===array_values(array_diff($expected,$pending)),
            'ordinary SQLite receipt verifier covers every selected current module');
        pt_check(cms_sqlite_schema_version($db)===CMS_DB_SCHEMA,'SQLite native schema version rebuilt');
    }
    $prefix=$pg?'cms_site.':'main.';
    pt_reject(fn()=>cms_transaction($db,fn(PDO $db)=>CmsPortableLifecycleFixture::rebuildInside($db,$full->plan,$reference,time())),
        'existing lifecycle metadata cannot be replaced');
    pt_reject(fn()=>cms_transaction($db,function(PDO $db) use($prefix,$full,$reference): void {
        cms_query($db,'UPDATE '.$prefix.'core_module_migrations SET sha256=? WHERE module_id=?',
            [str_repeat('0',64),array_key_first($full->plan->modules)]);
        CmsPortableLifecycleFixture::verifyInside($db,$full->plan,$reference);
    }),'target lifecycle hash tampering rejected and rolled back');
    pt_reject(fn()=>cms_transaction($db,function(PDO $db) use($prefix,$full,$reference): void {
        cms_query($db,'DELETE FROM '.$prefix.'core_module_objects WHERE name=(SELECT min(name) FROM '.$prefix.'core_module_objects)');
        CmsPortableLifecycleFixture::verifyInside($db,$full->plan,$reference);
    }),'missing physical ownership receipt rejected and rolled back');
    pt_check(cms_rollback_snapshot($db,fn(PDO $db)=>CmsPortableLifecycleFixture::verifyInside($db,$full->plan,$reference))===$receipt,
        'failed receipt mutations leave reconstructed metadata intact');
    return $receipt;
}
