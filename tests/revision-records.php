<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/page-write.php';
require_once $root.'/system/core/placement-write.php';
require_once $root.'/system/core/content-components.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function rr_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rr_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|LogicException|PDOException $e){rr_check(true,'rejected');return;}throw new RuntimeException('Invalid record mutation accepted.');}
function rr_page(PDO $db,string $id,string $slug): void {cms_page_store_inside($db,$id,0,['slug'=>$slug,'name'=>$slug,'title'=>$slug,'access'=>1,'published'=>1,'sitemap'=>1,'modified'=>1,'body_json'=>'{}']);}
function rr_block(PDO $db,string $id,string $module,int $position,array $config=[]): int {return cms_placement_store_inside($db,$id,$module,0,0,['scope_key'=>'','position'=>$position,'config'=>$config,'enabled'=>1]);}
function rr_row(PDO $db,int $id): array|false {return cms_query($db,'SELECT * FROM core_page_blocks WHERE id=?',[$id])->fetch();}
function rr_brand(PDO $db): array {return cms_query($db,'SELECT rss_block_id,json_block_id,revision FROM core_site_branding WHERE singleton=1')->fetch();}
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
[$a,$b,$c,$d]=array_map(static fn($v)=>str_repeat($v,32),str_split('abcd'));
rr_reject(fn()=>cms_revision_record_plan('other',['uid'=>$a],1,['title'=>'x']));
foreach([[],['uid'=>$b],['revision'=>7],['published'=>'1'],['modified'=>-1],['body_json'=>'broken'],['title'=>"x\0y"]] as $bad) rr_reject(fn()=>cms_revision_record_plan('page',['uid'=>$a],1,$bad));
foreach([0,-1,PHP_INT_MAX] as $rev) rr_reject(fn()=>cms_revision_record_plan('page',['uid'=>$a],$rev,['title'=>'x']));
rr_reject(fn()=>cms_revision_record_plan('placement',['id'=>1],1,['enabled'=>1]));
rr_reject(fn()=>cms_revision_record_plan('page',['uid'=>$a,'sql'=>'injection'],1,['title'=>'x']));
rr_reject(fn()=>cms_revision_record_write_inside($db,'page',['uid'=>$a],1,['title'=>'x']));
rr_reject(fn()=>rr_block($db,$a,'@content',0));
[$source,$other,$widget,$feed]=$tx(function(PDO $db)use($a,$b,$c,$d) {
    rr_page($db,$a,'alpha');rr_page($db,$b,'beta');rr_page($db,$c,'gamma');rr_page($db,$d,'delta');
    $source=rr_block($db,$a,'@content',0,['title'=>'Source']);$other=rr_block($db,$a,'@content',1,['title'=>'Other']);
    $widget=rr_block($db,$b,'@selection',0,['source_scope'=>'selected','selection_sources'=>(string)$source]);
    $feed=rr_block($db,$b,'@content',1,['feed_sources'=>(string)$source]);
    return [$source,$other,$widget,$feed];
});
rr_check($source>0&&$source!==$other&&rr_row($db,$source)['revision']===1,'new placement identity');
$before=rr_row($db,$source);
foreach([['config'=>['a']],['config'=>['_placement'=>'bad']],['enabled'=>true],['position'=>-1],['page_uid'=>$b],['scope_key'=>null]] as $bad) rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@content',$source,1,$bad)));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@content',0,1,['enabled'=>1])));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@content',0,0,['enabled'=>1])));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$b,'@content',$source,1,['enabled'=>0])));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@selection',$source,1,['enabled'=>0])));
rr_check(rr_row($db,$source)===$before,'identity and validation preserve state');
$tx(fn()=>cms_placement_store_inside($db,$a,'@content',$source,1,['enabled'=>0]));
rr_check(rr_row($db,$source)===array_replace($before,['enabled'=>0,'revision'=>2]),'partial update preserves configuration');
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@content',$source,1,['enabled'=>1])));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$a,'@content',$source,2,['config'=>['title'=>'forged']],1)));
$tx(fn()=>cms_placement_store_inside($db,$a,'@content',$source,2,['config'=>['title'=>'Updated'],'enabled'=>1],0));
rr_check(rr_row($db,$source)['revision']===3&&json_decode(rr_row($db,$source)['config_json'],true)===['title'=>'Updated'],'enabled guard and config update');
$tx(function(PDO $db)use($source,$other) {
    cms_query($db,'UPDATE core_site_branding SET rss_block_id=?,json_block_id=? WHERE singleton=1',[$source,$other]);
    cms_query($db,'INSERT INTO core_placement_access(block_id) VALUES(?)',[$source]);
});
$brand=rr_brand($db);
rr_reject(fn()=>$tx(fn()=>cms_placement_delete_inside($db,$a,$source,2)));
rr_reject(fn()=>$tx(fn()=>cms_placement_delete_inside($db,$b,$source,3)));
rr_reject(fn()=>$tx(fn()=>cms_placement_delete_inside($db,$a,$source,3)));
rr_check(rr_row($db,$source)!==false&&rr_brand($db)===$brand,'external selection blocks removal before cleanup');
$tx(fn()=>cms_placement_store_inside($db,$b,'@selection',$widget,1,['config'=>['source_scope'=>'all']]));
rr_reject(fn()=>$tx(fn()=>cms_placement_delete_inside($db,$a,$source,3)));
$tx(fn()=>cms_placement_store_inside($db,$b,'@content',$feed,1,['config'=>['feed_sources'=>'']]));
rr_reject(fn()=>$tx(function()use($db,$a,$source){cms_placement_delete_inside($db,$a,$source,3);throw new DomainException('rollback');}));
rr_check(rr_brand($db)===$brand&&rr_row($db,$source)!==false,'brand and block rollback together');
$tx(fn()=>cms_placement_delete_inside($db,$a,$source,3));
rr_check(rr_row($db,$source)===false&&rr_brand($db)===['rss_block_id'=>null,'json_block_id'=>$other,'revision'=>2],'single deletion clears correct branding feed and advances revision');
rr_check(cms_query($db,'SELECT 1 FROM core_placement_access WHERE block_id=?',[$source])->fetchColumn()===false,'local ACL cascade');
[$inside,$insideRef]=$tx(function()use($db,$c){$i=rr_block($db,$c,'@content',0);return [$i,rr_block($db,$c,'@selection',1,['source_scope'=>'selected','selection_sources'=>(string)$i])];});
$tx(fn()=>cms_placement_store_inside($db,$b,'@content',$feed,2,['config'=>['feed_sources'=>(string)$inside]]));
$tx(function()use($db,$c,$inside,$insideRef){cms_query($db,'UPDATE core_site_branding SET rss_block_id=?,json_block_id=? WHERE singleton=1',[$inside,$insideRef]);cms_query($db,"INSERT INTO core_navigation_groups(group_id,kind,side,position) VALUES('fixture','links','top',0)");cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('fixture',?,'Gamma',0)",[$c]);});
$brand=rr_brand($db);
rr_reject(fn()=>$tx(fn()=>cms_page_remove_inside($db,$c,1)));
rr_check(rr_row($db,$inside)!==false&&rr_brand($db)===$brand&&(int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='fixture'")->fetchColumn()===1,'page deletion blocked before dependent writes');
$tx(fn()=>cms_placement_store_inside($db,$b,'@content',$feed,3,['config'=>['feed_sources'=>'']]));
$tx(fn()=>cms_page_remove_inside($db,$c,1));
rr_check(rr_row($db,$inside)===false&&rr_row($db,$insideRef)===false,'internal dependencies removed with page');
rr_check(rr_brand($db)===['rss_block_id'=>null,'json_block_id'=>null,'revision'=>3],'one branding revision for entire deletion set');
rr_check((int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='fixture'")->fetchColumn()===2,'navigation dependency updated');
rr_check(cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$c])->fetchColumn()===false,'page removed');
// Managed placement constraints remain database-enforced during partial updates.
$managed=$tx(function()use($db,$d) {
    $db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture'),('other','Other')");
    $db->exec("INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture','Fixture','catalog')");
    $id=rr_block($db,$d,'@content',0,['type'=>'fixture','set'=>'fixture','view'=>'list']);
    cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,'fixture','fixture','fixture','/managed')",[$d,$id]);return $id;
});
rr_reject(fn()=>$tx(fn()=>cms_placement_delete_inside($db,$d,$managed,1)));
rr_reject(fn()=>$tx(fn()=>cms_page_remove_inside($db,$d,1)));
rr_reject(fn()=>$tx(fn()=>cms_placement_store_inside($db,$d,'@content',$managed,1,['config'=>['type'=>'other','set'=>'fixture','view'=>'list']])));
$tx(fn()=>cms_placement_store_inside($db,$d,'@content',$managed,1,['scope_key'=>str_repeat('a',64),'config'=>['type'=>'other','set'=>'fixture','view'=>'list']]));
rr_check(cms_query($db,'SELECT type_key FROM core_site_sections WHERE page_uid=?',[$d])->fetchColumn()==='other','managed source projection synchronized');
$tx(fn()=>cms_placement_store_inside($db,$d,'@content',$managed,2,['enabled'=>0]));
rr_check(rr_row($db,$managed)['enabled']===0&&rr_row($db,$managed)['revision']===3,'managed toggle uses same writer');
// Material and reply CAS use the same executor, with a different identity.
$entry='c-'.str_repeat('e',32);$reply='c-'.str_repeat('f',32);
$tx(function()use($db,$entry,$reply) {
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Title','Body','en','draft',0,1,1)",[$entry]);
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'fixture','','Reply','en','pending',0,1,1,?,1)",[$reply,$entry]);
});
rr_reject(fn()=>$tx(fn()=>cms_revision_record_write_inside($db,'material',['entry_id'=>$reply,'thread_id'=>null],1,['body'=>'forged'])));
rr_reject(fn()=>$tx(fn()=>cms_revision_record_write_inside($db,'material',['entry_id'=>$entry,'type_key'=>'other'],1,['title'=>'forged'])));
rr_reject(fn()=>cms_revision_record_plan('material',['entry_id'=>$entry],1,['author_id'=>1]));
$tx(fn()=>cms_revision_record_write_inside($db,'material',['entry_id'=>$entry,'thread_id'=>null],1,['title'=>'New title','updated_at'=>2]));
rr_check(cms_content_entry($db,$entry)['revision']===2&&cms_content_entry($db,$entry)['title']==='New title','material CAS');
rr_reject(fn()=>$tx(fn()=>cms_revision_record_write_inside($db,'material',['entry_id'=>$entry],1,['title'=>'stale'])));
cms_content_moderate($db,'entry',['entry_id'=>$entry,'revision'=>2,'state'=>'hidden']);
cms_content_moderate($db,'comment',['entry_id'=>$entry,'comment_id'=>1,'revision'=>1,'state'=>'hidden']);
rr_check(cms_content_entry($db,$entry)['state']==='archived'&&cms_content_object($db,$reply)['state']==='archived','actual moderation uses common CAS');
rr_check((int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject IN (?,?)",[$entry,$reply])->fetchColumn()===2,'moderation retains both histories');
rr_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'full DDL foreign keys');
echo "PASS: $n common revision, placement lifecycle, dependency and material moderation checks.\n";
