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
$uid=cms_page_seed()['uid'];$otherUid=str_repeat('2',32);
cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,1,0,?)",[$otherUid,'second','Second','Second',cms_page_seed()['body_json']]);
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',[$uid,'experts','1',0]);
cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position) VALUES(?,?,?,?)',[$otherUid,'experts','1',0]);
core_reject($db,'INSERT INTO core_page_blocks(page_uid,module_id,position) VALUES(?,?,?)',[$uid,'content-blocks',0],'position conflict');
core_reject($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','1','1','picture','missing',0],'file reference without claim');
cms_query($db,'INSERT INTO core_media_claims(path) VALUES(?)',['fixture.png']);
cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','1','1','picture','fixture.png',0]);
cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','2','1','picture','fixture.png',0]);
core_reject($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',['experts','1','1','picture','fixture.png',0],'duplicate within a scope');
try {
    cms_transaction($db,static function(PDO $db) use($uid): void {
        cms_query($db,'INSERT INTO core_page_translations(page_uid,locale,title) VALUES(?,?,?)',[$uid,'en','Example']);
        throw new RuntimeException('rollback fixture');
    });
    throw new LogicException('Transaction did not throw');
} catch (RuntimeException $e) {if ($e->getMessage()!=='rollback fixture') throw $e;}
core_check((int)$db->query('SELECT count(*) FROM core_page_translations')->fetchColumn()===0,'rollback');
// Pages own their placements and navigation links, not module catalogs.
cms_query($db,'INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES(?,?,?,?)',['gorizont',$otherUid,'Second',1]);
cms_query($db,'INSERT INTO core_page_translations(page_uid,locale,title) VALUES(?,?,?)',[$otherUid,'en','Second']);
cms_query($db,'INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)',['https://second.example.test','en',$otherUid]);
cms_query($db,'UPDATE core_pages SET slug=? WHERE uid=?',['renamed',$otherUid]);
core_check(cms_query($db,'SELECT p.slug FROM core_navigation_links n JOIN core_pages p ON p.uid=n.page_uid WHERE n.page_uid=?',[$otherUid])->fetchColumn()==='renamed','navigation follows renamed page');
core_check((int)cms_query($db,'SELECT count(*) FROM core_page_blocks WHERE page_uid=?',[$otherUid])->fetchColumn()===1,'placement retained on rename');
core_reject($db,'DELETE FROM core_pages WHERE uid=?',[$otherUid],'subdomain homepage protected');
cms_query($db,'DELETE FROM core_site_hosts WHERE home_uid=?',[$otherUid]);
cms_query($db,'DELETE FROM core_pages WHERE uid=?',[$otherUid]);
foreach(['core_page_blocks','core_page_translations','core_navigation_links'] as $table)
    core_check((int)cms_query($db,'SELECT count(*) FROM '.$table.' WHERE page_uid=?',[$otherUid])->fetchColumn()===0,'dependent rows removed: '.$table);
core_check((int)$db->query('SELECT count(*) FROM mod_experts__profiles')->fetchColumn()===2,'shared catalog remains');
core_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign key check');
core_check($db->query('PRAGMA quick_check')->fetchColumn()==='ok','quick check');
echo 'PASS: SQLite '.cms_sqlite_version()." core schema, profile fields, placement, file claims and transactions.\n";
