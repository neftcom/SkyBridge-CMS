<?php
// Reference reuse must never cache the observed database or its receipts.
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/db.php';
$db=cms_db_connect(':memory:');
cms_db_require_version($db);
cms_transaction($db,static fn(PDO $d)=>cms_core_install_inside($d));
$want=cms_core_expected(CMS_DB_SCHEMA);
if(!$want||cms_core_expected(CMS_DB_SCHEMA)!==$want)throw new LogicException('Unstable reference');
$reject=static function(callable $change)use($db):void {
    cms_rollback_snapshot($db,static function(PDO $db)use($change):void {
        $change($db);
        try {cms_core_verify_schema($db,CMS_DB_SCHEMA);}
        catch(RuntimeException $e){return;}
        throw new LogicException('Changed live schema or receipt accepted');
    });
    cms_core_verify_schema($db,CMS_DB_SCHEMA);
};
$reject(static fn(PDO $db)=>$db->exec('CREATE TABLE core_unexpected(id INTEGER)'));
$reject(static fn(PDO $db)=>cms_query($db,'INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,?,NULL)',[CMS_DB_SCHEMA,str_repeat('a',64),1]));
if(cms_core_objects($db)!==$want)throw new LogicException('Live baseline changed');
echo "CORE_REFERENCE_CACHE=PASS\n";
