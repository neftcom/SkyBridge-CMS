<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/db.php';
function core_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function core_reject(PDO $db,string $sql,array $args,string $label): void {
    try {cms_query($db,$sql,$args);}
    catch (PDOException $expected) {return;}
    throw new LogicException('Constraint did not reject: '.$label);
}
$db=cms_db_connect(':memory:');
cms_db_require_version($db);
cms_db_initialize($db);
cms_db_initialize($db);
core_check((int)$db->query('PRAGMA user_version')->fetchColumn()===CMS_DB_SCHEMA,'schema version');
$db->exec(file_get_contents(dirname(__DIR__).'/modules/experts/schema.sql'));
cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['fixture','fixture@example.test','test-hash',1]);
$id=(int)$db->lastInsertId();
core_reject($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['FIXTURE','other@example.test','test',1],'case insensitive login');
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',['test-token',$id,'https://example.test',2]);
cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$id]);
core_check((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'cascade session removal');
foreach (['one','two'] as $label) cms_query($db,'INSERT INTO mod_experts__collections(labels_json) VALUES(?)',[json_encode(['en'=>$label])]);
foreach ([1,2] as $collection) {
    cms_query($db,'INSERT INTO mod_experts__fields(collection_id,field_key,labels_json,field_type) VALUES(?,?,?,?)',[$collection,'name','{}','text']);
    cms_query($db,'INSERT INTO mod_experts__profiles(collection_id,title,created_at,updated_at) VALUES(?,?,?,?)',[$collection,'Card',1,1]);
}
cms_query($db,'INSERT INTO mod_experts__values(collection_id,profile_id,field_id,value) VALUES(?,?,?,?)',[1,1,1,'value']);
core_reject($db,'INSERT INTO mod_experts__values(collection_id,profile_id,field_id,value) VALUES(?,?,?,?)',[1,1,2,'cross'],'foreign collection field');
core_reject($db,'INSERT INTO mod_experts__fields(collection_id,field_key,labels_json,field_type) VALUES(?,?,?,?)',[1,'NAME','{}','text'],'duplicate field');
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',['page-one','experts','1',0]);
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',['page-two','experts','1',0]);
core_reject($db,'INSERT INTO core_page_blocks(page_uid,module_id,position) VALUES(?,?,?)',['page-one','content-blocks',0],'position conflict');
core_reject($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','1','1','picture','missing',0],'file reference without claim');
cms_query($db,'INSERT INTO core_media_claims(path) VALUES(?)',['fixture.png']);
cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','1','1','picture','fixture.png',0]);
try {
    cms_transaction($db,static function(PDO $db): void {
        cms_query($db,'INSERT INTO core_page_translations(page_uid,locale,title) VALUES(?,?,?)',['page-one','en','Example']);
        throw new RuntimeException('rollback fixture');
    });
    throw new LogicException('Transaction did not throw');
} catch (RuntimeException $e) {if ($e->getMessage()!=='rollback fixture') throw $e;}
core_check((int)$db->query('SELECT count(*) FROM core_page_translations')->fetchColumn()===0,'rollback');
core_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign key check');
core_check($db->query('PRAGMA quick_check')->fetchColumn()==='ok','quick check');
echo 'PASS: SQLite '.cms_sqlite_version()." core schema, profile fields, placement, file claims and transactions.\n";
