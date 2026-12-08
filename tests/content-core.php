<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-content-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-admin.php';
require $source.'/system/core/search-blocks.php';
function content_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function content_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid content operation accepted.');}
content_check(isset(cms_block_types()['@content'])&&!cms_db_exists(),'core block options do not create database');
$db=cms_db();
content_check(array_keys(cms_content_types($db))===['blog','forum','gallery','news','page'],'only four directions and generic pages are seeded');
content_check(array_keys(cms_content_fields($db,'gallery'))===['image']&&!cms_content_fields($db,'page'),'gallery image and no subject-specific fields');
content_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0,'clean content');
$key=cms_content_type_save($db,['type_key'=>'fixture','title'=>'Fixture','revision'=>0,'enabled'=>1,'comments'=>1,'moderated'=>1]);
foreach([['cost','number',1],['phase','text',1],['secret','text',0]] as [$field,$kind,$public]) {
    $post=['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind];
    if ($public) $post+=['public'=>1,'searchable'=>1];
    cms_content_field_save($db,$post);
}
$cost=cms_content_fields($db,$key)['cost']['parameter_key'];
$shared=cms_content_type_save($db,['type_key'=>'shared-fixture','title'=>'Shared','revision'=>0,'enabled'=>1]);
cms_content_parameter_attach($db,['type_key'=>$shared,'type_revision'=>cms_content_type($db,$shared)['revision'],
    'parameter_key'=>$cost,'field_key'=>'estimate','public'=>1,'searchable'=>1,'author_input'=>1]);
content_check(cms_content_fields($db,$shared)['estimate']['parameter_key']===$cost,'one shared parameter, distinct local field');
content_check(cms_content_fields($db,$shared)['estimate']['field_type']==='number'&&
    !(int)cms_content_fields($db,$key)['cost']['author_input'],'shared kind does not share permissions');
content_reject(fn()=>cms_content_parameter_attach($db,['type_key'=>$shared,'type_revision'=>cms_content_type($db,$shared)['revision'],'parameter_key'=>$cost,'field_key'=>'duplicate']));
$sharedEntry=cms_content_save($db,['type_key'=>$shared,'type_revision'=>cms_content_type($db,$shared)['revision'],'entry_id'=>'','revision'=>0,
    'title'=>'Shared example','body'=>'<p>Text</p>','locale'=>'en','state'=>'draft','values'=>['estimate'=>'12.50'],'sets'=>[]]);
content_check(cms_content_values($db,$shared,$sharedEntry)['estimate']['value']==='12.5','common save validator uses the shared kind');
content_check(cms_content_values($db,$shared,$sharedEntry)['estimate']['parameter_key']===$cost,'value projection retains shared identity');
foreach([['root','','catalog'],['child','root','catalog'],['other','','category']] as [$group,$parent,$kind])
    cms_content_set_save($db,['set_key'=>$group,'parent_key'=>$parent,'kind'=>$kind,'title'=>$group,'revision'=>0]);
content_reject(fn()=>cms_content_set_save($db,['set_key'=>'root','parent_key'=>'child','kind'=>'catalog','title'=>'Cycle','revision'=>1]));
$temporary=cms_content_set_save($db,['set_key'=>'temporary-group','kind'=>'catalog','title'=>'Temporary','revision'=>0,'public'=>0]);
content_check(!cms_content_group_available($db,$temporary),'closed grouping is unavailable to visitors');
content_reject(fn()=>cms_content_set_delete($db,['set_key'=>'root','revision'=>1,'confirm_remove'=>'1']));
content_reject(fn()=>cms_content_set_delete($db,['set_key'=>$temporary,'revision'=>1]));
cms_content_set_delete($db,['set_key'=>$temporary,'revision'=>1,'confirm_remove'=>'1']);
content_check(!isset(cms_content_sets($db)[$temporary]),'empty unused grouping removed safely');
require_once __DIR__.'/media-record-fixture.php';
$fixtureFile=fixture_media($db,'fixture.txt','fixture')['address'];$fixtureUrl=cms_media_url($fixtureFile);
$post=['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'entry_id'=>'','revision'=>0,
    'title'=>'First','summary'=>'Summary','body'=>'<p>Text <a href="'.$fixtureUrl.'">Attachment</a></p>','locale'=>'en','state'=>'published','publish_at'=>0,
    'values'=>['cost'=>'9007199254740993.00','phase'=>'one','secret'=>'private data'],'sets'=>['child','other']];
$id=cms_content_save($db,$post);
// The real PDO target gate must confirm equivalence for mixed authorized selections.
$batchEntries=[cms_content_entry($db,$id),cms_content_entry($db,$sharedEntry)];
foreach([false,true] as $public) foreach([false,true] as $search) {
    $many=cms_content_values_many($db,$batchEntries,$public,$search,'en');
    foreach($batchEntries as $entry) content_check(($many[$entry['type_key']][$entry['entry_id']]??[])===cms_content_values($db,$entry['type_key'],$entry['entry_id'],$public,$search,'en'),'batch and individual value projections equivalent');
}
$draft=cms_content_save($db,array_replace($post,['title'=>'Draft','state'=>'draft']));
$parameterFilter=['filter_text'=>'@'.$cost.'>=12.5'];
content_check(cms_content_page($db,$parameterFilter,1,20,false)['total']===3,'shared filter spans local aliases and types');
content_check(cms_content_page($db,$parameterFilter,1,20,true)['total']===1,'shared filter preserves publication policy');
cms_query($db,"UPDATE core_content_entries SET state='published' WHERE entry_id=?",[$sharedEntry]);
content_check(cms_content_page($db,$parameterFilter,1,20,true)['total']===2,'published shared fields are selected across types');
$parameterOrder=['order'=>'field_asc','sort_field'=>'@'.$cost]+$parameterFilter;
content_check(cms_content_page($db,$parameterOrder,1,20,true)['items'][0]['entry_id']===$sharedEntry,'shared numeric order uses local aliases');
$selector='@'.$cost;
content_check(cms_content_display_fields($db,cms_content_entry($db,$sharedEntry),'en',null,$selector)[$selector]['value']==='12.5'&&
    cms_content_display_fields($db,cms_content_entry($db,$id),'en',null,$selector)[$selector]['value']==='9007199254740993','shared display resolves both aliases');
content_check(cms_content_layout_columns($db,'',$selector,'en')===[$selector=>'cost'],'mixed table uses common parameter caption');
content_check(cms_content_layout_config(['preview_fields'=>$selector],cms_content_layout_known($db,''))['preview_fields']===$selector,'common selector accepted in placement');
cms_query($db,'UPDATE core_content_fields SET public=0,searchable=0,author_input=0 WHERE type_key=? AND field_key=?',[$shared,'estimate']);
content_check(cms_content_page($db,['filter_text'=>'@'.$cost.'=12.5'],1,20,true)['total']===0,'private binding cannot leak through shared parameter');
content_check(cms_content_display_fields($db,cms_content_entry($db,$sharedEntry),'en',null,$selector)===[],'shared display does not revive private local assignment');
cms_query($db,"UPDATE core_content_entries SET state='draft' WHERE entry_id=?",[$sharedEntry]);
$scheduled=cms_content_save($db,array_replace($post,['title'=>'Scheduled','publish_at'=>time()+3600]));
$editorPage=cms_editor_record_page($db,$key,'',['record_status'=>'scheduled','record_q'=>'scheDULed']);
content_check($editorPage['total']===1&&$editorPage['items'][0]['entry_id']===$scheduled&&$editorPage['items'][0]['state']==='scheduled'&&!isset($editorPage['items'][0]['public_href']),'scheduled listing is distinct from visible publications');
cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?, 'be', 'ВЯСНОВЫ КРАЯВІД')",[$scheduled]);
content_check(cms_editor_record_page($db,$key,'',['record_q'=>'краявід'])['total']===1,'Unicode translated title search');
content_check(cms_editor_record_page($db,$key,'',['record_q'=>'краявід','record_status'=>'published'])['total']===0,'future publication excluded by current status');
cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?, 'de', 'Straße')",[$scheduled]);
content_check(cms_editor_record_page($db,$key,'',['record_q'=>'STRASSE'])['total']===1,'German folded title search');
content_check(cms_editor_record_page($db,$key,'',['record_q'=>'%_'])['total']===0,'literal wildcard characters');
$content=['type'=>$key,'set'=>'root','filter_text'=>"phase=one\ncost=9007199254740993",'order'=>'newest'];
content_check(cms_content_page($db,$content,1,20)['total']===1,'combined field and subtree filter, no draft or future');
content_check(cms_content_page($db,['set'=>'other'],1,20)['items'][0]['entry_id']===$id,'same identity in second grouping');
content_check(cms_content_selection_scope($content+['view'=>'cards'])===cms_content_selection_scope(array_replace($content,['view'=>'table','order'=>'title'])),'presentation independent of selection');
content_check(cms_content_page($db,['type'=>$key,'filter_text'=>'secret=private data'],1,20)['total']===0,'private filter rejected');
content_check(count(cms_content_values($db,$key,$id,true,true))===2,'private search field excluded');
content_check(cms_content_page($db,['type'=>$key,'filter_text'=>"cost>9007199254740992\ncost<=9007199254740993\nphase~on"],1,20)['total']===1,'exact decimal range and substring');
content_check(cms_content_page($db,['type'=>$key,'filter_text'=>'cost>9007199254740993'],1,20)['total']===0,'no float rounding');
content_check(cms_content_page($db,['type'=>$key,'filter_text'=>'phase>one'],1,20)['total']===0,'invalid operator fails closed');
content_check(cms_content_page($db,['type'=>$key,'filter_text'=>'secret~private'],1,20)['total']===0,'private substring fails closed');
content_check(cms_media_marks(DR,[$fixtureFile])===[$fixtureUrl=>false],'unplaced content file private');
$uid=sps_page_read_metadata('index')['uid'];
$b1=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>$content+['view'=>'list']]);
$b2=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>2,'enabled'=>1,'config'=>$content+['view'=>'table']]);
content_check(cms_media_marks(DR,[$fixtureFile])===[$fixtureUrl=>true],'placed content file public');
$page=(object)['id'=>'index','uid'=>$uid];$_GET=[];
$models=cms_block_models($page);
content_check(count($models)===2&&$models[0]['data']['items'][0]['id']===$id&&$models[1]['data']['items'][0]['id']===$id,'one object two views');
$contract=cms_content_block_contract();$layoutInput=$content+['view'=>'table','show_fields'=>1,'navigation'=>'vertical','card_width'=>'wide','preview_fields'=>"phase\ncost\nsecret",'detail_fields'=>'phase','show_summary'=>0,'preview_groups'=>"Characteristics | phase cost\nPrivate | secret",'detail_groups'=>'Phase | phase','image_position'=>'left','grid_columns'=>'3','scroll_height'=>'compact','field_labels'=>'hide'];$layoutConfig=($contract['validate'])($layoutInput);
content_check(cms_content_selection_scope($layoutConfig)===cms_content_selection_scope($content),'presentation never changes query scope');
cms_block_save(['page_uid'=>$uid,'block_id'=>$b2,'revision'=>1,'module_id'=>'@content','position'=>2,'enabled'=>1,'config'=>$layoutInput]);
$shown=array_column(cms_block_models($page),'data','id')[$b2];
$renderContext=CmsCoreApiContext::pageRender($db,$page);
$rendered=cms_core_api_read_many('content.placement.render',[
    ['block_id'=>$b2,'revision'=>1],['block_id'=>$b2,'revision'=>2],['block_id'=>PHP_INT_MAX,'revision'=>1]
],$renderContext);
content_check($rendered[0]===['model'=>null,'failed'=>0]&&$rendered[2]===['model'=>null,'failed'=>0],'stale and absent placements return no browser model');
content_check($rendered[1]['failed']===0&&$rendered[1]['model']['items']===$shown['items'],'live render operation matches page projection');
$otherPage=(object)['id'=>'index','uid'=>str_repeat('f',32)];
content_check(cms_core_api_read_many('content.placement.render',[['block_id'=>$b2,'revision'=>2]],CmsCoreApiContext::pageRender($db,$otherPage))===[['model'=>null,'failed'=>0]],'page context cannot read a different placement');

content_check(array_keys($shown['columns'])===['phase','cost']&&array_keys($shown['items'][0]['attributes'])===['phase','cost'],'table columns and preview order; private fields excluded');
content_check($shown['layout']['navigation']==='vertical'&&!$shown['flags']['summary']&&$shown['layout']['grid_columns']==='3'&&$shown['layout']['scroll_height']==='compact','scroll and summary configuration');
content_check(count($shown['items'][0]['attribute_sections'])===1&&$shown['items'][0]['attribute_sections'][0]['title']==='Characteristics','hidden group excluded from model');
$_GET=['pi_'.$b2=>$id];$detail=array_column(cms_block_models($page),'data','id')[$b2];$_GET=[];
content_check(array_keys($detail['items'][0]['attributes'])===['phase']&&$detail['items'][0]['attribute_sections'][0]['title']==='Phase','independent detail projection');
content_reject(fn()=>($contract['validate'])($content+['view'=>'cards','preview_fields'=>'unknown-field']));

content_check(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'search deduplicates identity');
$actor=cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,created_at,email_checked) VALUES(?,?,?,?,1)',['fixture','fixture@example.test','fixture',1]);
$actor=(int)$db->lastInsertId();
$replyDefinition=cms_content_fields($db,$key)['phase'];
cms_content_field_save($db,['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'field_key'=>'phase','title'=>$replyDefinition['title'],'field_type'=>'text','public'=>1,'searchable'=>1,'reply_input'=>2]);
$replySchema=(int)cms_content_type($db,$key)['revision'];
content_check(array_keys(cms_content_reply_fields($db,$key))===['phase'],'only configured reply field');
$replyFields=cms_content_reply_fields($db,$key);
content_reject(fn()=>cms_content_validate_values($db,$replyFields,'forged',true));
content_reject(fn()=>cms_content_validate_values($db,$replyFields,['phase'=>'','unknown'=>'value'],true));
content_check(cms_content_validate_values($db,$replyFields,['phase'=>''],false)===[],'optional pending projection stores no empty value');
content_check(cms_content_validate_values($db,$replyFields,['phase'=>'  Value  '],true)===['phase'=>'Value'],'same normalization for root and reply');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,null,'Comment')));
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,null,'Comment','en',['phase'=>''])));
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,null,'Comment','en',['phase'=>'Reply value','secret'=>'wrong'])));
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,null,'Comment','en',['phase'=>'Reply value'],$replySchema-1)));
// Policy may change after the form/read projection but before the write.
$policyAddress=cms_store_address(DR.'/data/config/structure-functions.json');
$setPolicy=static function(array $policy) use($db,$policyAddress): void {
    cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$policyAddress,json_encode($policy,JSON_THROW_ON_ERROR)));
};
$originalPolicy=cms_function_policy($db,true);
$beforeCount=(int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn();
$beforeReplyNo=(int)$db->query('SELECT last_no FROM core_content_reply_counter')->fetchColumn();
$setPolicy(array_replace($originalPolicy,['display_discussion'=>'deny']));
content_check(cms_function_policy($db)===$originalPolicy,'read policy was cached before revocation');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content+['display_discussion'=>'1'],$id,$actor,null,'Comment','en',['phase'=>'Reply value'],$replySchema)));
$setPolicy($originalPolicy);cms_function_policy($db,true);
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content+['display_discussion'=>'0'],$id,$actor,null,'Comment','en',['phase'=>'Reply value'],$replySchema)));
content_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===$beforeCount&&(int)$db->query('SELECT last_no FROM core_content_reply_counter')->fetchColumn()===$beforeReplyNo,'revoked discussion consumes neither record nor reply number');
$parent=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,null,'Comment','en',['phase'=>'Reply value'],$replySchema));
content_check(cms_content_visible_comments($db,$id)['total']===0,'premoderation');
cms_content_moderate($db,'comment',['entry_id'=>$id,'comment_id'=>$parent,'revision'=>1,'state'=>'published']);
$reply=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$content,$id,$actor,$parent,'Reply','en',['phase'=>'Nested value']));
cms_content_moderate($db,'comment',['entry_id'=>$id,'comment_id'=>$reply,'revision'=>1,'state'=>'published']);
content_check(cms_content_visible_comments($db,$id)['total']===2,'nested reply');
cms_content_moderate($db,'comment',['entry_id'=>$id,'comment_id'=>$parent,'revision'=>2,'state'=>'hidden']);
content_check(cms_content_visible_comments($db,$id)['total']===0,'hidden ancestor hides subtree');
$replyObject=cms_query($db,'SELECT entry_id FROM core_content_entries WHERE reply_no=?',[$parent])->fetchColumn();
content_check(cms_content_values($db,$key,$replyObject)['phase']['value']==='Reply value','reply values use canonical typed storage');
content_check(cms_content_entry($db,$replyObject)===null&&cms_content_object($db,$replyObject)['thread_id']===$id,'reply is an object but not a root entry');
content_check(cms_content_page($db,['type'=>$key,'entry'=>$replyObject],1,20,false)['total']===0,'direct selection cannot turn reply into root');
content_check((int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject=?",[$replyObject])->fetchColumn()===3,'reply creation and moderation share revision history');
content_check(cms_query($db,'SELECT 1 FROM core_content_publications WHERE entry_id=?',[$replyObject])->fetchColumn()===false,'reply does not generate delivery marker');
content_reject(fn()=>cms_content_moderate($db,'comment',['entry_id'=>$draft,'comment_id'=>$parent,'revision'=>3,'state'=>'published']));
content_reject(fn()=>cms_content_moderate($db,'comment',['entry_id'=>$id,'comment_id'=>$parent,'revision'=>1,'state'=>'published']));
content_reject(fn()=>cms_content_moderate($db,'invalid',['entry_id'=>$id,'revision'=>1,'state'=>'published']));
$post['type_revision']=cms_content_type($db,$key)['revision'];
$update=array_replace($post,['entry_id'=>$id,'revision'=>1,'state'=>'archived']);
content_check(cms_content_save($db,$update)===$id,'update retains identity');
content_reject(fn()=>cms_content_save($db,$update));
$versionQuery=['ctype'=>$post['type_key'],'entry_id'=>$id,'hr'=>'1'];
$oldText=cms_content_admin_model($db,'content_records',$versionQuery+['edit_version'=>'2']);
content_check($oldText['revision_loaded']&&$oldText['revision_text']['title']===$post['title']&&(int)$oldText['entry']['revision']===2,'stage historical text against current revision');
$schema=(string)cms_content_type($db,$key)['revision'];
$fullStage=cms_content_admin_model($db,'content_records',$versionQuery+['edit_version'=>'2','restore_scope'=>'material','restore_schema'=>$schema]);
content_check($fullStage['material_loaded']&&$fullStage['revision_loaded']&&$fullStage['entry']['state']==='archived'&&(int)$fullStage['entry']['revision']===2,'stage material through current editor without publishing or writing history');
$staleSchema=cms_content_admin_model($db,'content_records',$versionQuery+['edit_version'=>'2','restore_scope'=>'material','restore_schema'=>'0']);
content_check($staleSchema['revision_stale']&&!$staleSchema['revision_loaded'],'historical material staging requires current type revision');
$stale=cms_content_admin_model($db,'content_records',$versionQuery+['edit_version'=>'1']);
content_check($stale['revision_stale']&&!$stale['revision_loaded'],'stale comparison cannot stage history');
$diff=cms_content_admin_model($db,'content_records',$versionQuery+['compare_revision'=>'2']);
content_check($diff['comparison_target']===2&&in_array('state',array_column($diff['comparison'],'key'),true),'structured comparison includes publication state');
$same=cms_content_admin_model($db,'content_records',$versionQuery+['compare_revision'=>'1']);
content_check($same['comparison']===[],'same saved revision has no differences');
$bad=cms_content_admin_model($db,'content_records',$versionQuery+['compare_revision'=>'999999']);
content_check($bad['comparison']===null,'unavailable revision does not fall back silently');
content_check($diff['history_total']===2&&$diff['history_pages']===1,'bounded history page preserves total');
content_check((int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject=?",[$id])->fetchColumn()===2,'revision history');
content_check(cms_media_marks(DR,[$fixtureFile])===[$fixtureUrl=>false],'archive revokes file access across views');
content_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
require_once $source.'/system/core/content-presets.php';
content_check(cms_content_presets()===['news'=>'feed','forum'=>'forum','gallery'=>'gallery','blog'=>'blog']&&count(cms_content_view_labels())===11,'four directions preserve every general collection view');
content_check(!array_diff(array_keys(cms_content_presets()),cms_content_preset_keys()),'every preset type seeded');
$before=(int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn();
$gallery=cms_content_preset_create($db,$uid,['preset'=>'gallery','title'=>'Photos','independent_type'=>1,'independent_catalog'=>1,'enabled'=>1,'complete'=>'1']);
$gallery2=cms_content_preset_create($db,$uid,['preset'=>'gallery','title'=>'Other photos','independent_catalog'=>1,'enabled'=>1,'complete'=>'1']);
content_check($gallery['type']!=='gallery'&&$gallery['set']!==$gallery2['set'],'independent gallery instances');
content_check(cms_content_type($db,$gallery['type'])['author_profile']===cms_content_type($db,'gallery')['author_profile'],'preset copies canonical author profile');
content_check(cms_content_fields($db,$gallery['type'])['image']['field_type']==='image','clone gallery image field');
content_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===$before,'presets do not duplicate data');
$groups=(int)$db->query('SELECT count(*) FROM core_content_sets')->fetchColumn();
content_reject(fn()=>cms_content_preset_create($db,str_repeat('0',32),['preset'=>'forum','independent_catalog'=>1,'complete'=>'1']));
content_check((int)$db->query('SELECT count(*) FROM core_content_sets')->fetchColumn()===$groups,'preset rollback');
$model=cms_content_admin_model($db,'content_records',['ctype'=>$gallery['type'],'cset'=>$gallery['set']]);
content_check($model['members']===[$gallery['set']],'new editor inherits catalog');
$forum=cms_content_preset_create($db,$uid,['preset'=>'forum','title'=>'Questions','independent_catalog'=>1,'enabled'=>1,'complete'=>'1']);
$block=cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=?',[$forum['block_id']])->fetchColumn();
$cfg=json_decode($block,true,32,JSON_THROW_ON_ERROR);
content_check($cfg['view']==='forum'&&$cfg['accept_entries']===1,'forum preset config');
$form=['title'=>'Question','body'=>'<script>not executable</script>','ui_language'=>'en','complete'=>'1','type_revision'=>cms_content_type($db,'forum')['revision']];
cms_query($db,"UPDATE core_content_access SET default_role='reader' WHERE type_key='forum'");
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfg,$actor,$form)));
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum','account',?,'member')",[$actor]);
$submitted=cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfg,$actor,$form));
$topic=cms_content_entry($db,$submitted['id']);
content_check($submitted['state']==='pending'&&$topic['author_id']===$actor,'moderated user topic and fixed actor');
content_check(str_contains($topic['body'],'&lt;script&gt;')&&cms_content_public_entry($db,$cfg,$topic['entry_id'])===null,'escape visitor input and hide pending');
content_check(cms_content_members($db,$topic['entry_id'])===[$forum['set']],'topic belongs to correct forum');
$publish=['type_key'=>'forum','type_revision'=>cms_content_type($db,'forum')['revision'],'entry_id'=>$topic['entry_id'],'revision'=>1,'title'=>$topic['title'],'body'=>$topic['body'],'summary'=>'','locale'=>'en','state'=>'published','publish_at'=>0,'values'=>[],'sets'=>[$forum['set']],'discussion_closed'=>1];
cms_content_save($db,$publish);
content_check(cms_content_public_entry($db,$cfg,$topic['entry_id'])!==null,'approved topic public');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$cfg,$topic['entry_id'],$actor,null,'Closed')));
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg==',true);
$galleryFile=fixture_media($db,'gallery-fixture.png',$png)['address'];$galleryUrl=cms_media_url($galleryFile);
$photo=cms_content_save($db,['type_key'=>$gallery['type'],'type_revision'=>cms_content_type($db,$gallery['type'])['revision'],'entry_id'=>'','revision'=>0,'title'=>'Photo','body'=>'','summary'=>'','locale'=>'en','state'=>'published','publish_at'=>0,'values'=>['image'=>$galleryUrl],'sets'=>[$gallery['set']]]);
content_check(cms_media_marks(DR,[$galleryFile])===[$galleryUrl=>true],'gallery field visible');
cms_content_field_save($db,['type_key'=>$gallery['type'],'field_key'=>'image','type_revision'=>cms_content_type($db,$gallery['type'])['revision'],'title'=>'Image','field_type'=>'image','required'=>1]);
content_check(cms_media_marks(DR,[$galleryFile])===[$galleryUrl=>false],'field privacy revokes gallery access without rewriting object');
content_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'preset and media foreign keys');
require_once __DIR__.'/content-core-references.php';
