<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-modules-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['content-blocks','mod.sitemap','ai-chat','newstape','jobs','scientific','events'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-query.php';
require $source.'/modules/ai-chat/model.php';
function mod_check($ok,$label): void {if (!$ok) throw new LogicException($label);}
$uid=sps_page_read_metadata('index')['uid'];
mod_check(!cms_db_exists(),'no database before first use');
$types=cms_block_types();
mod_check(isset($types['@content'],$types['ai-chat'])&&!isset($types['gallery'])&&!isset($types['forum']),'registered block types');
mod_check(!cms_db_exists(),'options do not create an empty store');
foreach($types as $t) mod_check(count(cms_block_field_models($t,[]))>=1,'generic fields');
$db=cms_db();
sps_storage_json_write(DR.'/data/config/module-state.dat',['ai-chat'=>true]);
sps_storage_json_write(DR.'/data/config/languages.json',['default'=>'en','digest'=>'en']);
$account=cms_account_create('alice','alice@example.test','fixture-password-one',true);
$other=cms_account_create('bob','bob@example.test','fixture-password-two',true);
$album=cms_content_set_save($db,['set_key'=>'gallery-fixture','title'=>'Gallery','revision'=>0,'kind'=>'catalog']);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0uQAAAAASUVORK5CYII=',true);
file_put_contents(DR.'/data/media/fixture.png',$png);
$photo=cms_content_save($db,['type_key'=>'gallery','type_revision'=>cms_content_type($db,'gallery')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Fixture','summary'=>'Gallery','body'=>'','locale'=>'en','state'=>'published','values'=>['image'=>'/files/fixture.png'],'sets'=>[$album]]);
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>false],'unplaced album file private');
$gallery=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','block_id'=>0,'revision'=>0,'position'=>1,'enabled'=>1,'config'=>['type'=>'gallery','set'=>$album,'view'=>'gallery','order'=>'position','size'=>20]]);
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>true],'placed album file public');
mod_check(count(cms_media_usage_sources(DR,['fixture.png'])['fixture.png'])===1,'file use registered');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$gallery]);
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>false],'disabled gallery file private');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$gallery]);
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>true],'enabled gallery placement public');
cms_transaction($db,static function(PDO $db) {
    cms_media_owner_replace_inside($db,'@content','scope-a','shared-id',['photo'=>['path'=>'/files/scope-a.png','public'=>false]]);
    cms_media_owner_replace_inside($db,'@content','scope-b','shared-id',['photo'=>['path'=>'/files/scope-b.png','public'=>false]]);
    cms_media_owner_replace_inside($db,'@content','scope-a','shared-id',[]);
});
mod_check(count(cms_media_usage_sources(DR,['scope-b.png'])['scope-b.png'])===1,'same record key in different scopes independent');
mod_check(cms_media_marks(DR,['scope-a.png','scope-b.png'])===['/files/scope-a.png'=>false,'/files/scope-b.png'=>false]||
    cms_media_marks(DR,['scope-b.png','scope-a.png'])===['/files/scope-b.png'=>false,'/files/scope-a.png'=>false],'unlinked claims remain controlled');
require_once $source.'/system/core/search-blocks.php';
$found=iterator_to_array(cms_search_block_items('core-content'),false);
mod_check(count($found)===1&&str_contains($found[0]['url'],'pi_'.$gallery.'='),'gallery search links to an item');
mod_check($found[0]['title']==='Fixture','gallery search caption');
$registry=cms_tool_registry('search');
$revision=cms_search_policy_revision($registry,cms_search_policy($registry));
cms_search_policy_save(['omit'=>['@content|core-content|summary']],$revision);
$found=iterator_to_array(cms_search_block_items('core-content'),false);
mod_check(count($found)===1&&$found[0]['summary']==='','excluded field not exposed in search');
$revision=cms_search_policy_revision($registry,cms_search_policy($registry));
cms_search_policy_save(['disabled'=>['@content']],$revision);
mod_check(iterator_to_array(cms_search_block_items('core-content'),false)===[],'admin exclusion removes search provider');
mod_check(count(iterator_to_array(cms_search_block_items('core-content',true),false))===1,'sitemap unaffected by search settings');
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>true],'search exclusion does not revoke file access');
try {cms_search_policy_save([],$revision);throw new LogicException('Stale settings accepted');}
catch(DomainException $e){}
cms_search_policy_save([],cms_search_policy_revision($registry,cms_search_policy($registry)));
require_once $source.'/system/core/search.php';
$docs=[];
$found=iterator_to_array(cms_search_page_items(false,$docs),false);
mod_check(count($found)===1&&$found[0]['url']==='/','core page search uses seed without corporate catalog');
cms_translation_save($uid,'en','Translated page','Translated summary','Translated content',0);
$found=iterator_to_array(cms_search_page_items(false,$docs),false);
mod_check($found[0]['title']==='Translated page'&&$found[0]['text']==='Translated content','page search uses current translation');
cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);
mod_check(iterator_to_array(cms_search_page_items(false,$docs),false)===[],'unpublished page excluded');
mod_check(iterator_to_array(cms_search_block_items('core-content'),false)===[],'unpublished placement excluded');
cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$uid]);
cms_translation_delete($uid,'en',1);
require_once $source.'/system/core/page-media.php';
$original=cms_query($db,'SELECT body_json FROM core_pages WHERE uid=?',[$uid])->fetchColumn();
$record=sps_article_empty('<p><a href="/files/page-source.pdf">Source</a></p>')+
    ['composition_version'=>1,'page_view'=>'tabs','page_blocks'=>[],'page_tabs'=>[
        ['uid'=>str_repeat('c',32),'id'=>'tab-one','title'=>'Tab','html'=>'<a href="/files/page-active.pdf">Active</a>','blocks'=>[],'appearance'=>'standard']
    ]];
cms_store_write(cms_store_address(DR.'/data/pages/page_index.dat'),sps_article_bytes($record));
mod_check(sps_media_access(DR,'page-source.pdf')===['allowed'=>false,'controlled'=>true],'inactive page source claimed but private');
mod_check(sps_media_access(DR,'page-active.pdf')===['allowed'=>true,'controlled'=>true],'active authored tab public');
cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);
mod_check(!sps_media_access(DR,'page-active.pdf')['allowed'],'unpublished page revokes attachment');
cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$uid]);
cms_store_write(cms_store_address(DR.'/data/pages/page_index.dat'),$original);
mod_check(sps_media_access(DR,'page-active.pdf')===['allowed'=>false,'controlled'=>true],'removed page reference retains private claim');
// Document entries use the same content and file ownership contract.
file_put_contents(DR.'/data/media/doc-main.pdf','main');
file_put_contents(DR.'/data/media/doc-body.pdf','body');
$docPost=['type_key'=>'documents','type_revision'=>cms_content_type($db,'documents')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Fixture document',
    'body'=>'<p><a href="/files/doc-body.pdf">Body</a></p>','summary'=>'','locale'=>'en','state'=>'draft','values'=>['attachment'=>'/files/doc-main.pdf'],'sets'=>[]];
$docId=cms_content_save($db,$docPost);
$doc=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>2,'enabled'=>1,'config'=>['type'=>'documents','view'=>'table','show_fields'=>1,'size'=>20]]);
mod_check(!sps_media_access(DR,'doc-body.pdf')['allowed']&&!sps_media_access(DR,'doc-main.pdf')['allowed'],'draft document hides references');
$docPost=array_replace($docPost,['entry_id'=>$docId,'revision'=>1,'state'=>'published']);
cms_content_save($db,$docPost);
mod_check(sps_media_access(DR,'doc-body.pdf')['allowed']&&sps_media_access(DR,'doc-main.pdf')['allowed'],'published constructor record allows both links');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$doc]);
mod_check(!sps_media_access(DR,'doc-body.pdf')['allowed'],'disabled placement revokes document file');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$doc]);
$docPost=array_replace($docPost,['revision'=>2,'state'=>'archived']);
try {cms_transaction($db,static function(PDO $db) use($docPost) {cms_content_save($db,$docPost);throw new RuntimeException('fixture rollback');});}
catch(RuntimeException $e) {if ($e->getMessage()!=='fixture rollback') throw $e;}
mod_check(sps_media_access(DR,'doc-main.pdf')['allowed'],'rollback preserves original ACL');
cms_content_save($db,$docPost);
mod_check(!sps_media_access(DR,'doc-main.pdf')['allowed']&&!sps_media_access(DR,'doc-body.pdf')['allowed'],'archived constructor record revokes references');
cms_block_delete($uid,$doc,1);
require_once $source.'/system/core/sitemap.php';
$GLOBALS['cms_host']=['origin'=>'https://example.test','locale'=>'en','home_uid'=>'','primary'=>true];
$rows=iterator_to_array(sps_sitemap_rows(),false);
mod_check(count($rows)===2&&$rows[0]['url']==='https://example.test/'&&str_contains($rows[1]['url'],'pi_'.$gallery.'='),'core sitemap page and gallery');
$rev=cms_sitemap_revision(cms_sitemap_policy(),cms_sitemap_catalog());
cms_sitemap_save(['tabs'=>true,'types_off'=>['@content|core-content']],$rev);
mod_check(count(iterator_to_array(sps_sitemap_rows(),false))===1,'sitemap excludes declared provider type');
mod_check(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'sitemap exclusion does not affect search');
cms_sitemap_save([],cms_sitemap_revision(cms_sitemap_policy(),cms_sitemap_catalog()));
cms_query($db,'UPDATE core_pages SET sitemap=0 WHERE uid=?',[$uid]);
mod_check(iterator_to_array(sps_sitemap_rows(),false)===[],'page sitemap flag excludes descendants');
cms_query($db,'UPDATE core_pages SET sitemap=1 WHERE uid=?',[$uid]);
$mapBlock=cms_block_save(['page_uid'=>$uid,'module_id'=>'mod.sitemap','position'=>2,'enabled'=>1,'config'=>['size'=>1]]);
mod_check(cms_sitemap_page(2,1)['number']===2&&count(cms_sitemap_page(2,1)['items'])===1,'HTML sitemap pagination');
cms_block_delete($uid,$mapBlock,1);
cms_block_delete($uid,$gallery,1);
mod_check(iterator_to_array(cms_search_block_items('core-content'),false)===[],'removed gallery placement excluded');
mod_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>false],'removed placement revokes public file');
$board=cms_content_set_save($db,['set_key'=>'board','title'=>'Board','revision'=>0,'kind'=>'catalog']);
$otherBoard=cms_content_set_save($db,['set_key'=>'other-board','title'=>'Other','revision'=>0,'kind'=>'catalog']);
$selection=['type'=>'forum','set'=>$board];
$topic=cms_content_save($db,['type_key'=>'forum','type_revision'=>cms_content_type($db,'forum')['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Topic','summary'=>'','body'=>'<p>Text</p>','locale'=>'en','state'=>'pending','values'=>[],'sets'=>[$board]],$account);
mod_check(cms_content_public_entry($db,$selection,$topic)===null,'pending topic hidden');
mod_check(cms_content_moderation_page($db,'pending','forum',1)['total']===1,'shared moderation queue');
cms_content_moderate_entry($db,['entry_id'=>$topic,'revision'=>1,'state'=>'published']);
mod_check(cms_content_public_entry($db,$selection,$topic)!==null&&cms_content_public_entry($db,['type'=>'forum','set'=>$otherBoard],$topic)===null,'board isolation');
$reply=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,null,'Hidden reply','en'));
mod_check(cms_content_visible_comments($db,$topic)['items']===[],'pending reply hidden');
mod_check(cms_content_moderation_page($db,'pending','forum',1)['items'][0]['comment_id']===$reply,'pending reply in shared queue');
cms_content_comment_moderate($db,['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>1,'state'=>'published']);
$nested=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,$reply,'Nested reply','de'));
cms_content_comment_moderate($db,['entry_id'=>$topic,'comment_id'=>$nested,'revision'=>1,'state'=>'published']);
mod_check(count(cms_content_visible_comments($db,$topic)['items'])===2,'approved replies visible');
$forum=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,
    'config'=>$selection+['view'=>'forum','size'=>1,'comment_size'=>1,'accept_entries'=>1]]);
$found=iterator_to_array(cms_search_block_items('core-comment'),false);
mod_check(count($found)===2&&str_contains($found[1]['url'],'-comment-'.$nested)&&str_contains($found[1]['url'],'ft_'.$forum.'=2'),'reply search includes correct page and anchor');
mod_check(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'topic search distinct from replies');
mod_check(iterator_to_array(cms_search_block_items('core-comment',true),false)===[],'replies not in sitemap');
cms_content_comment_moderate($db,['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>2,'state'=>'hidden']);
mod_check(iterator_to_array(cms_search_block_items('core-comment'),false)===[],'hidden ancestor excludes nested search results');
cms_content_comment_moderate($db,['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>3,'state'=>'published']);
cms_content_moderate_entry($db,['entry_id'=>$topic,'revision'=>2,'state'=>'hidden']);
mod_check(iterator_to_array(cms_search_block_items('core-comment'),false)===[],'hidden topic excludes all replies');
cms_content_moderate_entry($db,['entry_id'=>$topic,'revision'=>3,'state'=>'published','discussion_closed'=>1]);
mod_check(count(iterator_to_array(cms_search_block_items('core-comment'),false))===2,'closed topic remains searchable');
try {cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,null,'Closed'));throw new LogicException('Closed topic accepted');}
catch(DomainException $e){}
$chat=cms_block_save(['page_uid'=>$uid,'module_id'=>'ai-chat','position'=>2,'enabled'=>1,'config'=>[]]);
cms_chat_db();$prompt=sps_ai_prompt('chat','en');
foreach([[$account,'alice-private'],[$other,'bob-private']] as [$owner,$body]) cms_query($db,
    "INSERT INTO mod_ai_chat__turns(block_id,account_id,request_key,locale,question,answer,status,prompt_revision,created_at) VALUES(?,?,?,?,?,?,'complete',?,?)",
    [$chat,$owner,bin2hex(random_bytes(16)),'en',$body,'answer',$prompt['revision'],time()]);
mod_check(count(cms_chat_history($db,$chat,$account,1,20)['items'])===1,'chat history isolation');
$m=cms_chat_messages($db,$chat,$account,12,'question',$prompt);
mod_check(str_contains($m[1]['content'],'alice-private')&&!str_contains($m[1]['content'],'bob-private'),'chat context isolation');
mod_check(cms_chat_reply('{"answer":"line one\nline two"}')==="line one\nline two",'multiline model result');
try {cms_chat_reply('{"answer":"ok","secret":"bad"}');throw new LogicException('Invalid answer accepted');}
catch(RuntimeException $e){}
cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$account]);
mod_check(cms_chat_history($db,$chat,$account,1,20)['items']===[],'account deletion clears private chat');
mod_check(cms_content_entry($db,$topic)['author_id']===null,'forum record retained without account link');
mod_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
require_once $source.'/modules/publication/block-model.php';
$index=sps_module_data('newstape').'/list.dat';
sps_storage_write_batch([$index=>"one^One\ntwo^Two\nthree^Three\n"]);
$slice=cms_material_rows('newstape',1,2);
mod_check($slice['total']===3&&$slice['pages']===2&&array_column($slice['items'],0)===['three','two'],'material SQL pagination');
mod_check(array_column(cms_material_rows('newstape',2,2)['items'],0)===['one'],'next material page');
mod_check(array_column(cms_material_rows('newstape',1,1,'oldest')['items'],0)===['one'],'material order');
mod_check(cms_material_rows('newstape',1,2,'newest','missing')['total']===0,'unknown material not selected');
mod_check(cms_block_material_relink_url('/?pi_7=old&amp;lang=en#block-7',[7=>'/'],'old','new','https://example.test')==='/?pi_7=new&amp;lang=en#block-7','relink block record');
mod_check(cms_block_material_relink_url('/?pi_7=old&pi_7=other',[7=>'/'],'old','new','https://example.test')==='/?pi_7=old&pi_7=other','ambiguous link unchanged');
mod_check(cms_block_material_relink_url('https://other.test/?pi_7=old',[7=>'/'],'old','new','https://example.test')==='https://other.test/?pi_7=old','external link unchanged');
echo "PASS: clean modules, gallery visibility, forum moderation, private AI history and material pagination.\n";
