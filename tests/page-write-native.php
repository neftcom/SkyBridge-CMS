<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/page-write.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) throw new RuntimeException('Native PDO_SQLITE required.');
$db=cms_db_connect(':memory:');
cms_db_require_version($db);
foreach(['schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql'] as $name)
    $db->exec(file_get_contents($root.'/system/core/'.$name));
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Native page writer check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|LogicException|PDOException $e){ck(true);return;}throw new RuntimeException('Invalid native page write accepted.');}
$a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);$d=str_repeat('d',32);
$entry='c-'.str_repeat('e',32);
$body='{"source_html":"<p>Text</p>","seo":{"title":"SEO"},"page_tabs":[{"id":"one","html":"Text"}]}';
$blank='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}';
$fields=static fn(string $slug,string $name,string $html): array=>['slug'=>$slug,'name'=>$name,'title'=>$name,
    'access'=>1,'published'=>1,'sitemap'=>1,'modified'=>0,'body_json'=>$html];
$read=static fn(string $uid): array=>cms_query($db,'SELECT * FROM core_page_document_rows WHERE uid=?',[$uid])->fetch();
rejected(fn()=>cms_page_store_inside($db,$a,0,$fields('first','Title',$body)));
cms_transaction($db,static function(PDO $db) use($a,$b,$c,$fields,$body,$blank,$entry) {
    cms_page_store_inside($db,$a,0,$fields('first','Title',$body)+['keywords'=>'words','description'=>'description']);
    cms_page_store_inside($db,$b,0,$fields('section-internal','News',$blank));
    cms_page_store_inside($db,$c,0,$fields('typed','',$blank));
    $db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    $db->exec("INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture','Fixture','catalog')");
    cms_query($db,"INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,'{\"type\":\"fixture\",\"set\":\"fixture\",\"view\":\"list\"}')",[$b]);
    $block=(int)$db->lastInsertId();
    cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,'fixture','fixture','fixture','/news')",[$b,$block]);
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Material','Text','en','published',0,1,1)",[$entry]);
    cms_query($db,"INSERT INTO core_content_pages(page_uid,entry_id,presentation) VALUES(?,?,'standard')",[$c,$entry]);
    cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Material DE')",[$entry]);
    cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Titel')",[$a]);
    $db->exec("INSERT INTO core_navigation_groups(group_id,kind,side,position) VALUES('gorizont','links','top',0)");
    cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('gorizont',?,'Title',0)",[$a]);
});
$before=$read($a);
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$d,0,$fields('NEWS','Conflict',$blank))));
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$a,1,['slug'=>'TYPED'])));
ck($read($a)===$before&&cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$d])->fetchColumn()===false);
cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$a,1,['slug'=>'renamed','published'=>0,'modified'=>5]));
$after=$read($a);
ck($after===array_replace($before,['slug'=>'renamed','published'=>0,'modified'=>5,'revision'=>2]));
ck(cms_query($db,"SELECT title FROM core_content_translations WHERE page_uid=? AND locale='de'",[$a])->fetchColumn()==='Titel');
ck(cms_query($db,'SELECT page_uid FROM core_navigation_links WHERE label=?',['Title'])->fetchColumn()===$a);
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$a,1,['title'=>'Stale'])));
ck($read($a)===$after);
$typed=$read($c);
cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$c,1,['slug'=>'material-page','sitemap'=>0,'modified'=>7]));
ck($read($c)===array_replace($typed,['slug'=>'material-page','sitemap'=>0,'modified'=>7,'revision'=>2]));
ck(cms_query($db,'SELECT entry_id FROM core_content_pages WHERE page_uid=?',[$c])->fetchColumn()===$entry);
ck(cms_query($db,"SELECT title FROM core_content_translations WHERE entry_id=? AND locale='de'",[$entry])->fetchColumn()==='Material DE');
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_store_inside($db,$c,2,['body_json'=>'{"source_html":"Duplicate"}'])));
ck($read($c)['body_json']===null);
try {cms_transaction($db,static function(PDO $db) use($a) {
    cms_page_store_inside($db,$a,2,['name'=>'Rollback']);
    throw new DomainException('Abort fixture.');
});throw new LogicException('Expected rollback.');} catch(DomainException $e) {ck($read($a)===$after);}
// A shared removal boundary rejects stale revisions and attached owners
// before touching navigation or file claims.
rejected(fn()=>cms_page_remove_inside($db,$a,2));
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_remove_inside($db,$a,1)));
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_remove_inside($db,$b,1)));
rejected(fn()=>cms_transaction($db,fn(PDO $db)=>cms_page_remove_inside($db,$c,2)));
$group=(int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='gorizont'")->fetchColumn();
cms_transaction($db,fn(PDO $db)=>cms_page_remove_inside($db,$a,2));
ck(cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$a])->fetchColumn()===false);
ck(cms_query($db,'SELECT 1 FROM core_content_translations WHERE page_uid=?',[$a])->fetchColumn()===false);
ck(cms_query($db,'SELECT 1 FROM core_navigation_links WHERE page_uid=?',[$a])->fetchColumn()===false);
ck((int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='gorizont'")->fetchColumn()===$group+1);
ck(cms_query($db,'SELECT entry_id FROM core_content_pages WHERE page_uid=?',[$c])->fetchColumn()===$entry);
ck($db->query('PRAGMA foreign_key_check')->fetch()===false&&$db->query('PRAGMA quick_check')->fetchColumn()==='ok');
echo "PASS: $n native page writer, collision, typed page and rollback checks.\n";
