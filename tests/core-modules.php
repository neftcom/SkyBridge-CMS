<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-modules-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['content-blocks','sitemap','ai-chat'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-query.php';
require $source.'/modules/ai-chat/actions.php';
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
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg==',true);
require_once __DIR__.'/media-record-fixture.php';
$photoFile=fixture_media($db,'gallery/fixture.png',$png)['address'];$photoUrl=cms_media_url($photoFile);
$photo=cms_content_save($db,['type_key'=>'gallery','type_revision'=>cms_content_type($db,'gallery')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Fixture','summary'=>'Gallery','body'=>'','locale'=>'en','state'=>'published','values'=>['image'=>$photoUrl],'sets'=>[$album]]);
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>false],'unplaced album file private');
$gallery=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','block_id'=>0,'revision'=>0,'position'=>1,'enabled'=>1,'config'=>['type'=>'gallery','set'=>$album,'view'=>'gallery','order'=>'position','size'=>20]]);
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>true],'placed album file public');
mod_check(count(cms_media_usage_sources(DR,[$photoFile])[$photoFile])===1,'file use registered');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$gallery]);
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>false],'disabled gallery file private');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$gallery]);
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>true],'enabled gallery placement public');
$scopeA=fixture_media($db,'gallery/scope-a.png',$png)['address'];$scopeB=fixture_media($db,'gallery/scope-b.png',$png)['address'];
$scopeAUrl=cms_media_url($scopeA);$scopeBUrl=cms_media_url($scopeB);
cms_transaction($db,static function(PDO $db) use($scopeAUrl,$scopeBUrl) {
    cms_media_owner_replace_inside($db,'@content','scope-a','shared-id',['photo'=>['path'=>$scopeAUrl,'public'=>false]]);
    cms_media_owner_replace_inside($db,'@content','scope-b','shared-id',['photo'=>['path'=>$scopeBUrl,'public'=>false]]);
    cms_media_owner_replace_inside($db,'@content','scope-a','shared-id',[]);
});
mod_check(count(cms_media_usage_sources(DR,[$scopeB])[$scopeB])===1,'same record key in different scopes independent');
mod_check(cms_media_marks(DR,[$scopeA,$scopeB])===[$scopeAUrl=>false,$scopeBUrl=>false]||
    cms_media_marks(DR,[$scopeB,$scopeA])===[$scopeBUrl=>false,$scopeAUrl=>false],'unlinked claims remain controlled');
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
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>true],'search exclusion does not revoke file access');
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
$original=cms_query($db,'SELECT body_json FROM core_page_document_rows WHERE uid=?',[$uid])->fetchColumn();
require_once __DIR__.'/pdf-fixture.php';
$pdf=cms_test_pdf_fixture();
$pageSource=fixture_media($db,'editor/page/source.pdf',$pdf)['address'];$pageActive=fixture_media($db,'editor/page/active.pdf',$pdf)['address'];
$record=array_replace(sps_article_empty('<p><a href="'.cms_media_url($pageSource).'">Source</a></p>'),
    ['page_view'=>'tabs','page_tabs'=>[
        ['uid'=>str_repeat('c',32),'id'=>'tab-one','title'=>'Tab','html'=>'<a href="'.cms_media_url($pageActive).'">Active</a>','blocks'=>[],'appearance'=>'standard']
    ]]);
cms_store_write(cms_store_address(DR.'/data/pages/page_index.dat'),sps_article_bytes($record));
mod_check(sps_media_access(DR,$pageSource)===['allowed'=>false,'controlled'=>true],'inactive page source claimed but private');
mod_check(sps_media_access(DR,$pageActive)===['allowed'=>true,'controlled'=>true],'active authored tab public');
cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[$uid]);
mod_check(!sps_media_access(DR,$pageActive)['allowed'],'unpublished page revokes attachment');
cms_query($db,'UPDATE core_pages SET published=1 WHERE uid=?',[$uid]);
cms_store_write(cms_store_address(DR.'/data/pages/page_index.dat'),$original);
mod_check(sps_media_access(DR,$pageActive)===['allowed'=>false,'controlled'=>true],'removed page reference retains private claim');
$restored=sps_article_decode(cms_query($db,'SELECT body_json FROM core_page_document_rows WHERE uid=?',[$uid])->fetchColumn());
mod_check($restored['source_html']===sps_article_decode($original)['source_html']&&$restored['history_id']===$uid,'body-only writer keeps original text and new page lineage');
$historyKeys=cms_query($db,"SELECT version,snapshot FROM core_history_snapshots WHERE kind='page' AND subject=? ORDER BY version",[$uid])->fetchAll();
mod_check(count($historyKeys)===2,'body-only writes retain both preceding snapshots');
$last=json_decode($historyKeys[1]['snapshot'],true,512,JSON_THROW_ON_ERROR);
mod_check($last['article']['page_tabs'][0]['uid']===str_repeat('c',32)&&$last['article']['source_html']===$record['source_html'],'previous tabs and source preserved in history');
// Document entries use the same content and file ownership contract.
// Generate a minimal one-page PDF with valid byte offsets and a cross-reference table.
require_once __DIR__.'/pdf-fixture.php';
$pdf=cms_test_pdf_fixture();
mod_check((new finfo(FILEINFO_MIME_TYPE))->buffer($pdf)==='application/pdf','valid PDF fixture MIME');
$docMain=fixture_media($db,'documents/main.pdf',$pdf)['address'];$docBody=fixture_media($db,'documents/body.pdf',$pdf)['address'];
$custom=cms_content_type_save($db,['type_key'=>'documents','title'=>'Fixture documents','revision'=>0,'enabled'=>1]);
cms_content_field_save($db,['type_key'=>$custom,'type_revision'=>cms_content_type($db,$custom)['revision'],'field_key'=>'attachment','title'=>'Attachment','field_type'=>'file','public'=>1]);
$docPost=['type_key'=>'documents','type_revision'=>cms_content_type($db,'documents')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Fixture document',
    'body'=>'<p><a href="'.cms_media_url($docBody).'">Body</a></p>','summary'=>'','locale'=>'en','state'=>'draft','values'=>['attachment'=>cms_media_url($docMain)],'sets'=>[]];
$docId=cms_content_save($db,$docPost);
$doc=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>2,'enabled'=>1,'config'=>['type'=>'documents','view'=>'table','show_fields'=>1,'size'=>20]]);
mod_check(!sps_media_access(DR,$docBody)['allowed']&&!sps_media_access(DR,$docMain)['allowed'],'draft document hides references');
$docPost=array_replace($docPost,['entry_id'=>$docId,'revision'=>1,'state'=>'published']);
cms_content_save($db,$docPost);
mod_check(sps_media_access(DR,$docBody)['allowed']&&sps_media_access(DR,$docMain)['allowed'],'published constructor record allows both links');
$docs=[];
sps_search_add_document($docs,cms_media_url($docMain),'','first',false);
sps_search_add_document($docs,cms_media_url($docMain),'Explicit label','second',true);
sps_search_add_document($docs,cms_media_url($docMain),'Other label','third',true);
sps_search_add_document($docs,cms_media_url($docBody),'','body',false);
$missing=str_repeat('f',32).'.pdf';sps_search_add_document($docs,cms_media_url($missing),'Missing','',true);
$visible=iterator_to_array(cms_search_document_items(DR,$docs),false);
mod_check(count($visible)===2&&$visible[0]['title']==='Explicit label'&&$visible[1]['title']==='body.pdf','deferred resolution, explicit title priority, missing file omitted');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$doc]);
mod_check(!sps_media_access(DR,$docBody)['allowed'],'disabled placement revokes document file');
mod_check(iterator_to_array(cms_search_document_items(DR,$docs),false)===[],'same revocation in document search');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$doc]);
$docPost=array_replace($docPost,['revision'=>2,'state'=>'archived']);
try {cms_transaction($db,static function(PDO $db) use($docPost) {cms_content_save($db,$docPost);throw new RuntimeException('fixture rollback');});}
catch(RuntimeException $e) {if ($e->getMessage()!=='fixture rollback') throw $e;}
mod_check(sps_media_access(DR,$docMain)['allowed'],'rollback preserves original ACL');
cms_content_save($db,$docPost);
mod_check(!sps_media_access(DR,$docMain)['allowed']&&!sps_media_access(DR,$docBody)['allowed'],'archived constructor record revokes references');
cms_block_delete($uid,$doc,1);
require_once $source.'/system/core/public-addresses.php';
require_once $source.'/system/core/api.php';
$GLOBALS['cms_host']=['origin'=>'https://example.test','locale'=>'en','home_uid'=>'','primary'=>true];
$kind='text-library.section';
$type=['fields'=>['title'],'selectors'=>['tlw','tle','tls']];
$record=['kind'=>$kind,'title'=>'Public section','params'=>['tls'=>3,'tlw'=>1,'tle'=>2],'modified'=>42];
$placement=['id'=>77,'slug'=>'library','name'=>'Library','module_id'=>'text-library'];
$projected=cms_search_block_result($placement,$record,$type);
mod_check(str_contains($projected['url'],'tlw_77=1&tle_77=2&tls_77=3')&&$projected['modified']===42,'core builds stable module selector address');
foreach([['tlw'=>1,'tle'=>2],['tlw'=>1,'tle'=>2,'tls'=>0],['tlw'=>1,'tle'=>2,'tls'=>3,'own'=>1],['tlw'=>1,'tle'=>2,'tls'=>'999999999999999999999999999']] as $bad) {
    try {cms_search_block_result($placement,array_replace($record,['params'=>$bad]),$type);throw new LogicException('Invalid resource identity accepted');}
    catch(LogicException $e) {mod_check($e->getMessage()!=='Invalid resource identity accepted','invalid module selector rejected');}
}
$rows=iterator_to_array(cms_public_address_rows(),false);
mod_check(count($rows)===2&&$rows[0]['url']==='https://example.test/'&&str_contains($rows[1]['url'],'pi_'.$gallery.'='),'core sitemap page and gallery');
$rev=cms_public_address_revision(cms_public_address_policy(),cms_public_address_catalog());
cms_public_address_save(['tabs'=>true,'types_off'=>['@content|core-content']],$rev);
mod_check(count(iterator_to_array(cms_public_address_rows(),false))===1,'sitemap excludes declared provider type');
mod_check(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'sitemap exclusion does not affect search');
cms_public_address_save([],cms_public_address_revision(cms_public_address_policy(),cms_public_address_catalog()));
cms_query($db,'UPDATE core_pages SET sitemap=0 WHERE uid=?',[$uid]);
mod_check(iterator_to_array(cms_public_address_rows(),false)===[],'page sitemap flag excludes descendants');
cms_query($db,'UPDATE core_pages SET sitemap=1 WHERE uid=?',[$uid]);
$mapBlock=cms_block_save(['page_uid'=>$uid,'module_id'=>'sitemap','position'=>2,'enabled'=>1,'config'=>['size'=>1,'display_variant'=>'columns','pagination_variant'=>'compact']]);
$stored=cms_query($db,'SELECT config_json,revision FROM core_page_blocks WHERE id=?',[$mapBlock])->fetch();
$decoded=json_decode($stored['config_json'],true,32,JSON_THROW_ON_ERROR);
mod_check($decoded['display_variant']==='columns'&&$decoded['pagination_variant']==='compact','sitemap stores both placement choices');
$update=['page_uid'=>$uid,'module_id'=>'sitemap','block_id'=>$mapBlock,'position'=>2,'revision'=>$stored['revision'],'enabled'=>1];
try {cms_block_save($update+['config'=>['pagination_variant'=>'unknown']]);throw new LogicException('invalid pager accepted');} catch(InvalidArgumentException) {}
cms_block_save($update+['config'=>['size'=>1,'display_variant'=>'']]);
$decoded=json_decode(cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=?',[$mapBlock])->fetchColumn(),true);
mod_check(!isset($decoded['display_variant'])&&$decoded['pagination_variant']==='compact','reset only submitted appearance');

$slice=cms_core_api_call('public_addresses.page',['number'=>2,'size'=>1],CmsCoreApiContext::session($db),1);
mod_check($slice['number']===2&&count($slice['items'])===1,'shared address pagination');
// The page planner sends both sitemap requests to the same API operation.
$mapTwo=cms_block_save(['page_uid'=>$uid,'module_id'=>'sitemap','position'=>3,'enabled'=>1,'config'=>['size'=>2]]);
$_GET=['bp_'.$mapBlock=>'2','bp_'.$mapTwo=>'999'];
$maps=array_column(cms_block_models((object)['id'=>'index','uid'=>$uid]),null,'id');
mod_check($maps[$mapBlock]['view']==='ext-sitemap'&&$maps[$mapBlock]['data']['number']===2&&count($maps[$mapBlock]['data']['items'])===1,'planned first sitemap slice');
mod_check($maps[$mapTwo]['view']==='ext-sitemap'&&$maps[$mapTwo]['data']['number']===1&&count($maps[$mapTwo]['data']['items'])===2,'planned second sitemap slice');
$_GET=[];cms_block_delete($uid,$mapTwo,1);
cms_block_delete($uid,$mapBlock,(int)$stored['revision']+1);
cms_block_delete($uid,$gallery,1);
mod_check(iterator_to_array(cms_search_block_items('core-content'),false)===[],'removed gallery placement excluded');
mod_check(cms_media_marks(DR,[$photoFile])===[$photoUrl=>false],'removed placement revokes public file');
$board=cms_content_set_save($db,['set_key'=>'board','title'=>'Board','revision'=>0,'kind'=>'catalog']);
$otherBoard=cms_content_set_save($db,['set_key'=>'other-board','title'=>'Other','revision'=>0,'kind'=>'catalog']);
$selection=['type'=>'forum','set'=>$board];
$topic=cms_content_save($db,['type_key'=>'forum','type_revision'=>cms_content_type($db,'forum')['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Topic','summary'=>'','body'=>'<p>Text</p>','locale'=>'en','state'=>'pending','values'=>[],'sets'=>[$board]],$account);
mod_check(cms_content_public_entry($db,$selection,$topic)===null,'pending topic hidden');
mod_check(cms_content_moderation_page($db,'pending','forum',1)['total']===1,'shared moderation queue');
cms_content_moderate($db,'entry',['entry_id'=>$topic,'revision'=>1,'state'=>'published']);
mod_check(cms_content_public_entry($db,$selection,$topic)!==null&&cms_content_public_entry($db,['type'=>'forum','set'=>$otherBoard],$topic)===null,'board isolation');
$reply=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,null,'Hidden reply','en'));
mod_check(cms_content_visible_comments($db,$topic)['items']===[],'pending reply hidden');
mod_check(cms_content_moderation_page($db,'pending','forum',1)['items'][0]['comment_id']===$reply,'pending reply in shared queue');
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>1,'state'=>'published']);
$nested=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,$reply,'Nested reply','de'));
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$nested,'revision'=>1,'state'=>'published']);
mod_check(count(cms_content_visible_comments($db,$topic)['items'])===2,'approved replies visible');
// The outer sort must work on both arms of UNION ALL, including tied timestamps.
cms_query($db,'UPDATE core_content_entries SET created_at=? WHERE entry_id=?',[1700000000,$topic]);
cms_query($db,'UPDATE core_content_entries SET created_at=? WHERE thread_id=?',[1700000000,$topic]);
$queue=cms_content_moderation_page($db,'published','forum',1,3);
mod_check($queue['total']===3&&$queue['pages']===1&&count($queue['items'])===3,'mixed moderation queue');
mod_check(array_column($queue['items'],'kind')===['comment','comment','entry']&&
    array_map('intval',array_column($queue['items'],'comment_id'))===[$nested,$reply,0],'stable mixed queue order');
foreach([1,2,3] as $n) {
    $page=cms_content_moderation_page($db,'published','forum',$n,1);
    mod_check($page['total']===3&&$page['pages']===3&&$page['number']===$n&&
        $page['items']===[$queue['items'][$n-1]],'moderation LIMIT/OFFSET '.$n);
}
mod_check(cms_content_moderation_page($db,'published','forum',99,1)['number']===3,'moderation clamps high page');
$empty=cms_content_moderation_page($db,'pending','forum',99,1);
mod_check($empty['total']===0&&$empty['pages']===1&&$empty['number']===1&&$empty['items']===[],'empty moderation queue');
mod_check(cms_content_moderation_page($db,'published','gallery',1)['total']===1,'moderation type filter');
mod_check(cms_content_moderation_page($db,'published','',1)['total']>=4,'unfiltered moderation queue');
$forum=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,
    'config'=>$selection+['view'=>'forum','size'=>1,'comment_size'=>1,'accept_entries'=>1]]);
$found=iterator_to_array(cms_search_block_items('core-comment'),false);
mod_check(count($found)===2&&str_contains($found[1]['url'],'-comment-'.$nested)&&str_contains($found[1]['url'],'ft_'.$forum.'=2'),'reply search includes correct page and anchor');
mod_check(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'topic search distinct from replies');
mod_check(iterator_to_array(cms_search_block_items('core-comment',true),false)===[],'replies not in sitemap');
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>2,'state'=>'hidden']);
mod_check(iterator_to_array(cms_search_block_items('core-comment'),false)===[],'hidden ancestor excludes nested search results');
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$reply,'revision'=>3,'state'=>'published']);
cms_content_moderate($db,'entry',['entry_id'=>$topic,'revision'=>2,'state'=>'hidden']);
$hidden=cms_content_moderation_page($db,'hidden','forum',1);
mod_check($hidden['total']===1&&$hidden['items'][0]['kind']==='entry'&&$hidden['items'][0]['entry_id']===$topic,'hidden queue maps archived entry');
mod_check(iterator_to_array(cms_search_block_items('core-comment'),false)===[],'hidden topic excludes all replies');
cms_content_moderate($db,'entry',['entry_id'=>$topic,'revision'=>3,'state'=>'published','discussion_closed'=>1]);
mod_check(count(iterator_to_array(cms_search_block_items('core-comment'),false))===2,'closed topic remains searchable');
try {cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$selection,$topic,$other,null,'Closed'));throw new LogicException('Closed topic accepted');}
catch(DomainException $e){}
$chat=cms_block_save(['page_uid'=>$uid,'module_id'=>'ai-chat','position'=>2,'enabled'=>1,'config'=>[]]);
cms_chat_db();$prompt=sps_ai_prompt('chat','en');
cms_query($db,"INSERT OR IGNORE INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','module.ai-chat.interact')");
$ids=[];
foreach([[$account,'alice-private'],[$other,'bob-private']] as [$owner,$body]) {
    $ids[$owner]=cms_transaction($db,static function(PDO $db) use($owner,$body,$prompt) {
        $chat=cms_chat_open($db,$owner,'ai','');
        $job=['prompt_revision'=>$prompt['revision'],'stamp'=>str_repeat('a',64)];
        $r=cms_chat_message($db,$chat,$owner,$body,'en',bin2hex(random_bytes(16)),null,$job);
        if (!cms_core_external_claim_inside($db,cms_external_receipt_subject('ai-chat.member',$chat,$r['id']),$owner,time())) throw new LogicException('Fixture claim failed.');
        cms_chat_finish($db,$chat,$owner,$r['id'],'answer','en');return $chat;
    });
}
mod_check(count(cms_chat_history($db,$ids[$account],$account,1,20)['items'])===2,'chat history isolation');
mod_check(cms_chat_member($db,$ids[$other],$account)===null,'foreign chat denied');
// The page dispatcher now uses one authenticated module plan. Two placements
// share the same private conversation but retain independent form and links.
if (!defined('HTTPS')) define('HTTPS',true);
$chatTwo=cms_block_save(['page_uid'=>$uid,'module_id'=>'ai-chat','position'=>3,'enabled'=>1,'config'=>['mode'=>'ai','size'=>20]]);
$chatUsers=cms_block_save(['page_uid'=>$uid,'module_id'=>'ai-chat','position'=>4,'enabled'=>1,'config'=>['mode'=>'users']]);
$token=str_repeat('a',64);
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$token),$account,'https://example.test',time()+300]);
$_COOKIE['__Host-cms_user']=$token;$GLOBALS['User']=(object)['authorized'=>true,'id'=>$account];
$page=(object)['id'=>'index','uid'=>$uid];$_GET=['ch_'.$chat=>$ids[$account],'ch_'.$chatTwo=>$ids[$account]];
$models=array_column(cms_block_models($page),'data','id');
mod_check($models[$chat]['actor']===$account&&$models[$chatTwo]['actor']===$account&&$models[$chat]['items']===$models[$chatTwo]['items'],'same authorized history across planned placements');
mod_check(count($models[$chat]['items'])===2&&str_contains(json_encode($models[$chat],JSON_THROW_ON_ERROR),'alice-private')&&!str_contains(json_encode($models[$chat],JSON_THROW_ON_ERROR),'bob-private'),'planned private history isolated');
mod_check($models[$chat]['form']['id']===$chat&&$models[$chatTwo]['form']['id']===$chatTwo&&$models[$chat]['form']['csrf']!==''&&$models[$chat]['request_key']!==$models[$chatTwo]['request_key'],'independent forms and request keys');
mod_check($models[$chatUsers]['inbox']===[]&&$models[$chatUsers]['items']===[],'users-only view does not inherit AI inbox');
$_GET=['ch_'.$chat=>$ids[$other],'ch_'.$chatTwo=>$ids[$account]];
$models=array_column(cms_block_models($page),'data','id');
mod_check($models[$chat]['selected']===null&&$models[$chat]['items']===[]&&count($models[$chatTwo]['items'])===2,'foreign selection does not affect neighboring placement');
cms_query($db,'UPDATE core_user_sessions SET expires_at=? WHERE token_hash=?',[time()-1,hash('sha256',$token)]);
$models=array_column(cms_block_models($page),'data','id');
mod_check($models[$chat]['items']===[]&&!$models[$chat]['form']['allowed'],'expired session denies history even with stale User object');
unset($_COOKIE['__Host-cms_user'],$GLOBALS['User']);$_GET=[];
cms_block_delete($uid,$chatTwo,1);cms_block_delete($uid,$chatUsers,1);
$m=cms_chat_ai_input('ai',cms_chat_ai_history($db,$ids[$account],$account,PHP_INT_MAX,12),'question',$prompt,65536);
mod_check(str_contains($m[1]['content'],'alice-private')&&!str_contains($m[1]['content'],'bob-private'),'chat context isolation');
mod_check(cms_chat_reply('{"answer":"line one\\nline two"}')==="line one\nline two",'multiline model result');
try {cms_chat_reply('{"answer":"ok","secret":"bad"}');throw new LogicException('Invalid answer accepted');}
catch(RuntimeException $e){}
cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$account]);
mod_check(cms_query($db,'SELECT 1 FROM mod_ai_chat__conversations WHERE chat_id=?',[$ids[$account]])->fetchColumn()===false,'account deletion clears private chat');
mod_check(cms_content_entry($db,$topic)['author_id']===null,'forum record retained without account link');
mod_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
$types=cms_block_types();
foreach (['newstape','jobs','scientific','events','publication'] as $retired) {
    mod_check(!isset($types[$retired])&&!isset(Module::registry()[$retired]),'retired provider absent');
    try {cms_block_contract($retired);throw new LogicException('Retired provider accepted');}
    catch(InvalidArgumentException $expected) {}
}
// Exercise two actual independent structures through the existing matrix writer.
require_once $source.'/system/core/site-builder-admin.php';
require_once $source.'/system/core/public-addresses.php';
$primary='https://example.test';$discovery=[];
foreach(['a','b'] as $side) {
    $section=cms_structure_create($db,['preset'=>'news','title'=>'Discovery '.$side,'address'=>'/discovery-'.$side],$primary);
    cms_structure_toggle($db,['section_uid'=>$section,'token'=>cms_function_policy_token(cms_site_builder_rows($db,$section)[$section]),'active'=>'1']);
    $id=cms_block_save(['page_uid'=>$section,'module_id'=>'content-blocks','position'=>2,'enabled'=>1,
        'config'=>['title'=>'Module '.$side,'body'=>'Discoveryword '.$side]]);
    $discovery[$side]=[$section,$id];
}
$apply=static function(string $section,array $changes) use($db,$primary): void {
    $m=cms_structure_catalog($db,$primary,'@functions',$section);
    cms_structure_save_functions($db,['section_uid'=>$section,'catalog'=>$m['catalog_token'],'token'=>$m['selected']['token'],'features'=>$changes,'complete'=>'1']);
};
$find=static function(int $id): ?array {
    foreach(cms_search_block_items('page') as $item) if (str_ends_with($item['url'],'#block-'.$id)) return $item;
    return null;
};
[$left,$leftBlock]=$discovery['a'];[$right,$rightBlock]=$discovery['b'];
$bodyKey=cms_module_output_key('content-blocks','body');$titleKey=cms_module_output_key('content-blocks','title');
mod_check($find($leftBlock)['text']==='Discoveryword a'&&$find($rightBlock)['text']==='Discoveryword b','both text blocks searchable');
$apply($left,[$bodyKey=>'0']);
mod_check($find($leftBlock)['text']===''&&$find($rightBlock)['text']==='Discoveryword b','matrix body restriction scoped to one structure');
$apply($right,[$titleKey=>'0']);
mod_check($find($rightBlock)['title']==='Discovery b'&&$find($rightBlock)['text']==='Discoveryword b','disabled title uses public page label');
$apply($left,[$titleKey=>'0']);
mod_check($find($leftBlock)===null,'no permitted fields means no module result');
$apply($left,[$titleKey=>'1',$bodyKey=>'1']);
$m=cms_structure_catalog($db,$primary,'@functions');
cms_structure_save_site_policy($db,['catalog'=>$m['catalog_token'],'complete'=>'1','policy'=>[$bodyKey=>'deny']]);
mod_check($find($leftBlock)['text']===''&&$find($rightBlock)===null,'site prohibition wins over both local preferences');
$m=cms_structure_catalog($db,$primary,'@functions');
cms_structure_save_site_policy($db,['catalog'=>$m['catalog_token'],'complete'=>'1','policy'=>[$bodyKey=>'auto']]);
mod_check($find($leftBlock)['text']==='Discoveryword a'&&$find($rightBlock)['text']==='Discoveryword b','removing site prohibition restores saved preferences');
$apply($left,['search_index'=>'0','sitemap'=>'1']);
mod_check($find($leftBlock)===null&&$find($rightBlock)!==null&&!in_array($left,array_column(iterator_to_array(cms_search_page_rows(),false),'uid'),true),'structure discovery off');
mod_check(in_array($left,array_column(iterator_to_array(cms_public_address_page_rows(),false),'uid'),true),'sitemap independent of search');
$apply($left,['search_index'=>'1','sitemap'=>'0']);
mod_check($find($leftBlock)!==null&&!in_array($left,array_column(iterator_to_array(cms_public_address_page_rows(),false),'uid'),true),'search independent of sitemap');
$stored=json_decode(cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=?',[$leftBlock])->fetchColumn(),true,32,JSON_THROW_ON_ERROR);
mod_check($stored['body']==='Discoveryword a'&&$stored['title']==='Module a','matrix visibility does not erase module content');
echo "PASS: clean modules, gallery visibility, forum moderation, private AI history and independent discovery.\n";
