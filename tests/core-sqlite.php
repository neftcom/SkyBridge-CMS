<?php
require_once __DIR__.'/document-fixture.php';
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
cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['fixture','fixture@example.test','test-hash',1]);
$id=(int)$db->lastInsertId();
core_reject($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['FIXTURE','other@example.test','test',1],'case insensitive login');
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',['test-token',$id,'https://example.test',2]);
cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$id]);
core_check((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'cascade session removal');
// Generic content replaces the retired expert schema; test the current composite FK.
foreach(['one','two'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
foreach(['one','two'] as $type) cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES(?,?,?,?)',[$type,'name','Name','text']);
$id1='c-'.str_repeat('1',32);$id2='c-'.str_repeat('2',32);
foreach([['one',$id1],['two',$id2]] as [$type,$entry]) {
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,?,?,'draft',0,1,1)",[$entry,$type,'Record','','en']);
}
cms_query($db,'INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)',['one',$id1,'name','value']);
core_reject($db,'INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)',['two',$id1,'name','bad'],'cross-type value');
core_reject($db,'INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)',['one',$id1,'name','bad'],'duplicate value');
core_reject($db,'UPDATE core_content_entries SET component_json=? WHERE entry_id=?',['[]',$id1],'composition object required');
core_reject($db,'UPDATE core_content_entries SET component_json=? WHERE entry_id=?',['bad',$id1],'valid composition JSON required');
$uid=cms_page_seed()['uid'];$otherUid=str_repeat('2',32);
cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,1,0,?)",[$otherUid,'second','Second','Second',cms_page_seed()['body_json']]);
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',[$uid,'@content','1',0]);
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',[$otherUid,'@content','1',0]);
core_reject($db,'INSERT INTO core_page_blocks(page_uid,module_id,position) VALUES(?,?,?)',[$uid,'content-blocks',0],'position conflict');
core_reject($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['@content','1','1','picture','missing',0],'file reference without claim');
cms_query($db,'INSERT INTO core_media_claims(path) VALUES(?)',['fixture.png']);
cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['@content','1','1','picture','fixture.png',0]);
cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['@content','2','1','picture','fixture.png',0]);
core_reject($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['@content','1','1','picture','fixture.png',0],'duplicate within a scope');
try {
    cms_transaction($db,static function(PDO $db) use($uid): void {
        cms_query($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES(?,?,?)',[$uid,'en','Example']);
        throw new RuntimeException('rollback fixture');
    });
    throw new LogicException('Transaction did not throw');
} catch (RuntimeException $e) {if ($e->getMessage()!=='rollback fixture') throw $e;}
core_check((int)$db->query('SELECT count(*) FROM core_content_translations WHERE page_uid IS NOT NULL')->fetchColumn()===0,'rollback');
// Pages own their placements and navigation links, not module catalogs.
cms_query($db,'INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES(?,?,?,?)',['gorizont',$otherUid,'Second',1]);
cms_query($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES(?,?,?)',[$otherUid,'en','Second']);
cms_query($db,'INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)',['https://second.example.test','en',$otherUid]);
cms_query($db,'UPDATE core_pages SET slug=? WHERE uid=?',['renamed',$otherUid]);
core_check(cms_query($db,'SELECT p.slug FROM core_navigation_links n JOIN core_pages p ON p.uid=n.page_uid WHERE n.page_uid=?',[$otherUid])->fetchColumn()==='renamed','navigation follows renamed page');
core_check((int)cms_query($db,'SELECT count(*) FROM core_page_blocks WHERE page_uid=?',[$otherUid])->fetchColumn()===1,'placement retained on rename');
core_reject($db,'DELETE FROM core_pages WHERE uid=?',[$otherUid],'subdomain homepage protected');
cms_query($db,'DELETE FROM core_site_hosts WHERE home_uid=?',[$otherUid]);
cms_query($db,'DELETE FROM core_pages WHERE uid=?',[$otherUid]);
foreach(['core_page_blocks','core_content_translations','core_navigation_links'] as $table)
    core_check((int)cms_query($db,'SELECT count(*) FROM '.$table.' WHERE page_uid=?',[$otherUid])->fetchColumn()===0,'dependent rows removed: '.$table);
core_check((int)$db->query("SELECT count(*) FROM core_content_entries WHERE type_key IN ('one','two')")->fetchColumn()===2,'shared objects remain');
core_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign key check');
core_check($db->query('PRAGMA quick_check')->fetchColumn()==='ok','quick check');
echo 'PASS: SQLite '.cms_sqlite_version()." core schema, typed fields, component JSON, placement, file claims and transactions.\n";
