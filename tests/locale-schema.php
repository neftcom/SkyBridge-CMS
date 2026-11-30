<?php
// SPDX-License-Identifier: MIT
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/db.php';
require_once dirname(__DIR__).'/system/core/locale.php';
$db=cms_db_connect(':memory:');
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Locale schema scenario '.($n+1));++$n;}
function denied(PDO $db,string $sql,array $args): void {
    try {cms_query($db,$sql,$args);} catch(PDOException $e) {ck(true);return;}
    throw new LogicException('Invalid locale accepted.');
}
$uid=str_repeat('a',32);$id='c-'.str_repeat('b',32);$chat=str_repeat('c',32);$guest=str_repeat('d',32);
$origin='https://example.test';
cms_transaction($db,static function(PDO $db) use($uid,$id,$chat,$guest,$origin) {
    foreach(cms_core_base_sql() as $sql) $db->exec($sql);
    $db->exec('PRAGMA user_version=26');
    cms_core_apply_step($db,27,cms_core_migration_steps(26,27)[27]['sql']);
    cms_query($db,'INSERT INTO core_schema_migrations VALUES(27,?,1,NULL)',[cms_core_migration_steps(26,27)[27]['sha256']]);
    $db->exec('PRAGMA user_version=27');
    cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,created_at) VALUES(1,'fixture','fixture@example.test','hash',1)");
    cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'home','Home','Home',1,1,1,0,1,'{}')",[$uid]);
    cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position) VALUES(1,?,'ai-chat',0)",[$uid]);
    cms_query($db,"INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,'en',?)",[$origin,$uid]);
    cms_query($db,"INSERT INTO core_page_translations(page_uid,locale,title) VALUES(?,'de','Seite')",[$uid]);
    $db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    $db->exec("INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('fixture','caption','Caption','text')");
    cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Original','Body','en','published',0,1,1)",[$id]);
    cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'caption','Original')",[$id]);
    cms_query($db,"INSERT INTO core_content_translations(entry_id,locale,title) VALUES(?,'de','Titel')",[$id]);
    cms_query($db,"INSERT INTO core_content_value_translations VALUES('fixture',?,'caption','de','Bildtext')",[$id]);
    cms_query($db,"INSERT INTO core_content_comments(id,entry_id,body,locale,state,created_at) VALUES(1,?,'First','en','published',1)",[$id]);
    cms_query($db,"INSERT INTO core_content_comments(id,entry_id,parent_id,body,locale,state,created_at) VALUES(2,?,1,'Reply','de','published',1)",[$id]);
    cms_query($db,"INSERT INTO core_content_comments(id,entry_id,body,locale,state,created_at) VALUES(90,?,'Deleted','en','published',1)",[$id]);
    $db->exec('DELETE FROM core_content_comments WHERE id=90');
    cms_query($db,"INSERT INTO core_content_delivery_receipts(service,channel,entry_id,source,locale,entry_revision,proof,status,attempt,updated_at) VALUES('telegram','channel',?,'source','en',1,?,'sent',?,1)",[$id,str_repeat('e',64),str_repeat('f',32)]);
    $p=cms_module_package('ai-chat');$p['schema_version']=2;cms_module_prepare_one($db,$p,false);
    cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,private_account,created_at) VALUES(?,'ai','Chat',1,1)",[$chat]);
    cms_query($db,"INSERT INTO mod_ai_chat__messages(id,chat_id,sender_id,kind,body,locale,created_at) VALUES(1,?,1,'user','First','en',1)",[$chat]);
    cms_query($db,"INSERT INTO mod_ai_chat__messages(id,chat_id,kind,body,locale,reply_to,created_at) VALUES(2,?,'assistant','Reply','de',1,1)",[$chat]);
    cms_query($db,"INSERT INTO mod_ai_chat__jobs(message_id,chat_id,actor_id,status,prompt_revision,permission_stamp,reply_id,created_at) VALUES(1,?,1,'complete','revision','stamp',2,1)",[$chat]);
    cms_query($db,"INSERT INTO mod_ai_chat__guest_threads(chat_id,block_id,block_revision,origin,mode,title,created_at,expires_at) VALUES(?,1,1,?,'ai','Guest',1,2000000000)",[$guest,$origin]);
    cms_query($db,"INSERT INTO mod_ai_chat__guest_messages(id,chat_id,kind,body,locale,request_key,status,created_at) VALUES(1,?,'guest','First','en',?,'complete',1)",[$guest,str_repeat('a',32)]);
    cms_query($db,"INSERT INTO mod_ai_chat__guest_messages(id,chat_id,kind,body,locale,reply_to,status,created_at) VALUES(2,?,'assistant','Reply','de',1,'complete',1)",[$guest]);
});
cms_core_verify_schema($db,27);
$tables=['core_site_hosts','core_page_translations','core_content_entries','core_content_comments','core_content_translations',
    'core_content_value_translations','core_content_values','core_content_publications','core_content_delivery_receipts',
    'mod_ai_chat__messages','mod_ai_chat__jobs','mod_ai_chat__guest_messages'];
$snapshot=static function(PDO $db) use($tables): array {
    $out=[];$unified=(int)$db->query('PRAGMA user_version')->fetchColumn()>=33;
    foreach($tables as $t) {
        $sql='SELECT * FROM '.$t;
        if ($unified&&$t==='core_content_entries') $sql='SELECT entry_id,type_key,title,body,summary,component_json,locale,author_id,state,publish_at,position,discussion_closed,created_at,updated_at,revision FROM core_content_entries WHERE thread_id IS NULL';
        if ($unified&&$t==='core_content_comments') $sql="SELECT reply_no AS id,thread_id AS entry_id,parent_reply AS parent_id,author_id,body,locale,CASE state WHEN 'archived' THEN 'hidden' ELSE state END AS state,created_at,revision FROM core_content_entries WHERE thread_id IS NOT NULL";
        $out[$t]=$db->query($sql.' ORDER BY 1,2')->fetchAll();
    }
    return $out;
};
$before=$snapshot($db);
try {
    cms_schema_rebuild_transaction($db,static function(PDO $db) {
        cms_core_migrate_inside($db,27,null);
        cms_module_prepare_one($db,cms_module_package('ai-chat'),true);
        throw new RuntimeException('fixture rollback');
    });
    throw new LogicException('Rollback was not triggered.');
} catch(RuntimeException $e) {ck($e->getMessage()==='fixture rollback');}
ck($snapshot($db)===$before&&(int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1);
cms_core_verify_schema($db,27);
cms_schema_rebuild_transaction($db,static function(PDO $db) {
    cms_core_migrate_inside($db,27,null);
    cms_module_prepare_one($db,cms_module_package('ai-chat'),true);
});
ck($snapshot($db)===$before&&(int)$db->query('PRAGMA foreign_keys')->fetchColumn()===1);
cms_core_verify_schema($db,CMS_DB_SCHEMA);
cms_module_runtime_check($db,cms_module_package('ai-chat'),cms_module_installed($db,'ai-chat'));
ck((int)$db->query("SELECT last_no FROM core_content_reply_counter WHERE singleton=1")->fetchColumn()===90);
foreach(['pt-br','zh-hant-tw','fil'] as $lang) {
    cms_query($db,'UPDATE core_site_hosts SET locale=?',[$lang]);
    cms_query($db,'UPDATE core_page_translations SET locale=?',[$lang]);
    cms_query($db,"UPDATE core_content_entries SET locale=?",[$lang]);
    cms_query($db,'UPDATE core_content_delivery_receipts SET locale=?',[$lang]);
    cms_query($db,'UPDATE mod_ai_chat__messages SET locale=?',[$lang]);
    cms_query($db,'UPDATE mod_ai_chat__guest_messages SET locale=?',[$lang]);
    cms_query($db,'INSERT INTO core_content_translations(entry_id,locale,title) VALUES(?,?,?)',[$id,'es-'.$lang,'Translation']);
    ck($db->query('SELECT locale FROM core_site_hosts')->fetchColumn()===$lang);
}
foreach(['','EN','en_US','../en','en-','en-a','en--us','en-123456789',"en\0bad",'e1','abcd'] as $bad) {
    denied($db,'UPDATE core_site_hosts SET locale=?',[$bad]);
    denied($db,'UPDATE core_content_entries SET locale=?',[$bad]);
    denied($db,'UPDATE mod_ai_chat__messages SET locale=?',[$bad]);
}
$number=(int)$db->query('UPDATE core_content_reply_counter SET last_no=last_no+1 WHERE singleton=1 RETURNING last_no')->fetchColumn();
cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'fixture','','New','es','published',0,1,1,?,?)",['c-'.str_repeat('f',32),$id,$number]);
ck($number>90);
cms_db_integrity($db,true);
echo "PASS: $n locale migration, rollback, preserved data, regional codes and invalid-code scenarios.\n";
