<?php
// Internal fixture companion; loaded by content-core.php.
// References use the ordinary field editor and a live public target.
cms_content_field_save($db,['type_key'=>'forum','field_key'=>'related','type_revision'=>cms_content_type($db,'forum')['revision'],
    'title'=>'Related','field_type'=>'reference','public'=>1,'target_type'=>$gallery['type']]);
$publish['type_revision']=cms_content_type($db,'forum')['revision'];$publish['revision']=2;$publish['values']=['related'=>$photo];
cms_content_save($db,$publish);
content_check(cms_content_values($db,'forum',$topic['entry_id'],true)['related']['value']===$photo,'reference stored once');
content_check(cms_content_public_location($db,$photo)!==null,'related object public location');
content_check(cms_content_incoming_model($db,$photo,1)['total']===1,'reverse model');
content_check(cms_content_reference_choices($db,['ctype'=>'forum','field'=>'related','entry_id'=>$topic['entry_id'],'q'=>'Photo'])['total']===1,'target picker respects declared type');
$invalid=array_replace($publish,['revision'=>3,'values'=>['related'=>$topic['entry_id']]]);
content_reject(fn()=>cms_content_save($db,$invalid));
$entry=cms_content_entry($db,$photo);
cms_content_save($db,['type_key'=>$gallery['type'],'type_revision'=>cms_content_type($db,$gallery['type'])['revision'],'entry_id'=>$photo,'revision'=>$entry['revision'],
    'title'=>$entry['title'],'body'=>'','summary'=>'','locale'=>'en','state'=>'archived','publish_at'=>0,'values'=>['image'=>$galleryUrl],'sets'=>[$gallery['set']]]);
content_check(cms_content_public_location($db,$photo)===null,'archive revokes related public link');
content_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'reference integrity');
// Native gallery replaces the separate package, not just its default state.
content_check(!isset(cms_module_discovery()['packages']['gallery']),'no independent gallery package');
content_check(!isset(cms_block_types()['gallery']),'no duplicate gallery provider');
$entries=cms_content_page($db,['type'=>$gallery['type'],'set'=>$gallery['set'],'order'=>'position'],1,20,false);
content_check($entries['total']===1&&$entries['items'][0]['entry_id']===$photo,'shared gallery data retained');
$otherPhoto=cms_content_save($db,['type_key'=>$gallery['type'],'type_revision'=>cms_content_type($db,$gallery['type'])['revision'],'entry_id'=>'','revision'=>0,'title'=>'Other photo','body'=>'','summary'=>'','locale'=>'en','state'=>'published','publish_at'=>0,'values'=>['image'=>$galleryUrl],'sets'=>[$gallery['set']]]);
cms_content_field_save($db,['type_key'=>'forum','field_key'=>'many','type_revision'=>cms_content_type($db,'forum')['revision'],
    'title'=>'Many','field_type'=>'references','public'=>1,'target_type'=>$gallery['type']]);
$publish['type_revision']=cms_content_type($db,'forum')['revision'];$publish['revision']=3;$publish['values']=['related'=>$photo,'many'=>$otherPhoto."\n".$photo];
cms_content_save($db,$publish);
content_check(cms_content_values($db,'forum',$topic['entry_id'])['many']['value']===$otherPhoto."\n".$photo,'ordered relations read once');
content_check(cms_content_incoming_model($db,$photo,1)['total']===2,'reverse lookup across field cardinalities');
$shown=cms_content_display_fields($db,cms_content_entry($db,$topic['entry_id']),'en');
content_check(!isset($shown['related'])&&count($shown['many']['links'])===1&&$shown['many']['links'][0]['title']==='Other photo','hidden targets excluded individually');
$invalid=array_replace($publish,['revision'=>4,'values'=>['related'=>$photo,'many'=>$photo."\n".$photo]]);
content_reject(fn()=>cms_content_save($db,$invalid));
content_check(cms_content_entry($db,$topic['entry_id'])['revision']===4,'failed write keeps revision');

// Typed pages use the same object and enforce page privacy in all placements.
$profileType=cms_content_type_save($db,['type_key'=>'specialist','title'=>'Specialist','revision'=>0,'enabled'=>1]);
foreach([['department','text',1],['secret','text',0],['attachment','file',1]] as [$field,$kind,$public]) {
    $def=['type_key'=>$profileType,'type_revision'=>cms_content_type($db,$profileType)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind];
    if ($public) $def['public']=1;
    if ($field==='department') $def['searchable']=1;
    cms_content_field_save($db,$def);
}
$typedFile=fixture_media($db,'typed-fixture.txt','typed page fixture')['address'];$typedUrl=cms_media_url($typedFile);
$profile=cms_content_save($db,['type_key'=>$profileType,'type_revision'=>cms_content_type($db,$profileType)['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Specialist','body'=>'<p>Biography</p>','summary'=>'Summary','locale'=>'en','state'=>'published',
    'values'=>['department'=>'Engineering','secret'=>'Internal','attachment'=>$typedUrl],'sets'=>[]]);
$route=['slug'=>'specialist','presentation'=>'card','access'=>1,'published'=>1,'sitemap'=>1,'menu'=>1,'revision'=>0];
$pageUid=cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$profile,$route));
content_check(cms_content_page_id($db,$pageUid)===$profile&&cms_content_page_binding($db,$profile)['slug']==='specialist','canonical page binding');
content_check(cms_query($db,'SELECT title FROM core_pages WHERE uid=?',[$pageUid])->fetchColumn()===''&&cms_page_get('specialist')['title']==='Specialist','title projected not stored twice');
content_check(cms_content_page_location($db,$profile)['block']===null,'direct placement available without catalog');
content_check(cms_content_has_public_placement($db,$profile),'direct page contributes to media visibility');
content_check(cms_media_marks(DR,[$typedFile])[$typedUrl]===true,'typed page file claim public');
content_check(!isset(cms_content_display_fields($db,cms_content_entry($db,$profile),'en')['secret']),'private field omitted');
cms_content_translation_save($db,['entry_id'=>$profile,'revision'=>1,'type_revision'=>cms_content_type($db,$profileType)['revision'],
    'translation_locale'=>'de','title'=>'Fachkraft','summary'=>'','body'=>'<p>Biografie</p>','values'=>['department'=>'Technik','secret'=>'Intern'],'complete'=>'1']);
content_check(cms_content_page_entry($db,$pageUid,'de')['title']==='Fachkraft','page uses object translation');
$route['revision']=1;$route['access']=2;
cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$profile,$route));
content_check(cms_content_public_entry($db,['type'=>$profileType],$profile)===null&&!cms_content_has_public_placement($db,$profile),'restricted page cannot leak through a catalog');
content_check(cms_media_marks(DR,[$typedFile])[$typedUrl]===false,'restricted page revokes public attachment access');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$profile,$route)));
$route['revision']=2;$route['access']=1;$route['slug']='specialist-renamed';
cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$profile,$route));
content_check(cms_content_page_binding($db,$profile)['uid']===$pageUid&&cms_page_get('specialist')===null&&cms_page_get('specialist-renamed')['entry_id']===$profile,'rename retains object and page identity');
cms_content_page_remove($db,['entry_id'=>$profile,'revision'=>2,'page_revision'=>3,'confirm_remove'=>'1']);
content_check(cms_content_page_binding($db,$profile)===null&&cms_content_entry($db,$profile)['state']==='archived','remove address archives rather than loses data');
content_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'typed page foreign keys');
// Any type can declare single and multiple choices with stable keys.
$choiceType=cms_content_type_save($db,['type_key'=>'choice-fixture','title'=>'Choice fixture','revision'=>0,'enabled'=>1]);
$choiceOptions="alpha | Alpha | Альфа | Alpha | Alpha-DE\nbeta | Beta | Бета | Beta | Beta-DE";
foreach(['status'=>'choice','skills'=>'choices','private'=>'choices'] as $field=>$kind) {
    $def=['type_key'=>$choiceType,'type_revision'=>cms_content_type($db,$choiceType)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind,'options_text'=>$choiceOptions];
    if ($field!=='private') $def+=['public'=>1,'searchable'=>1,'author_input'=>1];
    cms_content_field_save($db,$def);
}
$choicePost=['type_key'=>$choiceType,'type_revision'=>cms_content_type($db,$choiceType)['revision'],'entry_id'=>'','revision'=>0,
    'title'=>'Choice fixture','body'=>'','summary'=>'','locale'=>'en','state'=>'published','values'=>['status'=>'alpha','skills'=>['','beta','alpha'],'private'=>['beta']],'sets'=>[]];
$choiceEntry=cms_content_save($db,$choicePost);
content_check(cms_content_values($db,$choiceType,$choiceEntry)['skills']['value']==="beta\nalpha",'stable multi-choice keys');
content_check(cms_content_page($db,['type'=>$choiceType,'filter_text'=>"skills=alpha\nskills=beta"],1,20)['total']===1,'multiple choice AND filter');
content_check(cms_content_page($db,['type'=>$choiceType,'filter_text'=>'skills=unknown'],1,20)['total']===0,'unknown choice fails closed');
content_check(cms_content_page($db,['type'=>$choiceType,'filter_text'=>'private=beta'],1,20)['total']===0,'private choice fails closed');
$choicePublic=cms_content_display_fields($db,cms_content_entry($db,$choiceEntry),'de');
content_check($choicePublic['status']['value']==='Alpha-DE'&&$choicePublic['skills']['value']==='Beta-DE, Alpha-DE'&&!isset($choicePublic['private']),'localized public options');
$choiceSearch=cms_content_values($db,$choiceType,$choiceEntry,true,true,'de');
content_check($choiceSearch['skills']['value']==="Beta-DE\nAlpha-DE"&&!isset($choiceSearch['private']),'search uses authorized translated choice labels');
content_reject(fn()=>cms_content_save($db,array_replace($choicePost,['values'=>['status'=>'unknown','skills'=>[],'private'=>[]]])));
content_reject(fn()=>cms_content_field_save($db,['type_key'=>$choiceType,'type_revision'=>cms_content_type($db,$choiceType)['revision'],'field_key'=>'status','title'=>'Status','field_type'=>'choice','options_text'=>'beta | Beta']));
content_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'choice integrity');
// Core-controlled sparse creation is not a permission or edit bypass.
$createType=cms_content_type_save($db,['type_key'=>'create-fixture','title'=>'Creation fixture','revision'=>0,'enabled'=>1]);
foreach(['mandatory'=>1,'optional'=>0] as $field=>$required) {
    $def=['type_key'=>$createType,'type_revision'=>cms_content_type($db,$createType)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>'text'];
    if ($required) $def['required']=1;
    cms_content_field_save($db,$def);
}
$definition=cms_content_type($db,$createType);
$input=['title'=>'Created once','locale'=>'en','state'=>'published','values'=>['mandatory'=>'Value']];
$created=cms_content_create($db,$definition,$input);
content_check(array_keys(cms_content_values($db,$createType,$created))===['mandatory'],'sparse creation persists only supplied values');
content_check(cms_content_entry($db,$created)['type_key']===$createType,'type identity set by trusted creation context');
content_reject(fn()=>cms_content_create($db,$definition,array_replace($input,['values'=>[]])));
content_reject(fn()=>cms_content_create($db,$definition,array_replace($input,['values'=>['mandatory'=>'Value','unknown'=>'Wrong']])));
$draft=cms_content_create($db,$definition,['title'=>'Draft','locale'=>'en']);
content_check(cms_content_entry($db,$draft)['state']==='draft'&&cms_content_values($db,$createType,$draft)===[],'draft may omit required values until publication');
$edit=['type_key'=>$createType,'type_revision'=>$definition['revision'],'entry_id'=>$created,'revision'=>1]+$input;
content_reject(fn()=>cms_content_save($db,$edit));
content_reject(fn()=>cms_content_save($db,$edit,null,true));
content_check(cms_content_entry($db,$created)['revision']===1,'partial edit cannot erase fields');
content_reject(fn()=>cms_content_moderate($db,'entry',['entry_id'=>$draft,'revision'=>1,'state'=>'published']));
content_check(cms_content_entry($db,$draft)['state']==='draft'&&cms_content_entry($db,$draft)['revision']===1,'moderation cannot bypass required fields');
$brief=cms_content_type_save($db,['type_key'=>'brief-fixture','title'=>'Brief','revision'=>0,'enabled'=>1,'allow_create'=>1,'author_profile'=>['title'=>0,'summary'=>0,'body'=>2]]);
$cfgBrief=['type'=>$brief,'view'=>'list','accept_entries'=>1];
$profile=cms_content_submission_model($db,$cfgBrief);
content_check(array_keys($profile['system'])===['body'],'type defines its system input fields');
$briefPost=['body'=>'Only text','ui_language'=>'en','complete'=>'1','type_revision'=>$profile['type']['revision']];
$beforeCount=(int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn();
$setPolicy(array_replace($originalPolicy,['display_submission'=>'deny']));
content_check(cms_function_policy($db)===$originalPolicy,'submission read still has the old policy');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief+['display_submission'=>'1'],$actor,$briefPost)));
content_check(cms_content_submission_model($db,$cfgBrief)===null&&cms_content_submission_definition($db,$cfgBrief)!==null,'effective denial does not destroy stored submission definition');
$setPolicy($originalPolicy);cms_function_policy($db,true);
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief+['display_submission'=>'0'],$actor,$briefPost)));
content_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===$beforeCount,'revoked submission writes no record');
$briefEntry=cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,$briefPost));
$briefRow=cms_content_entry($db,$briefEntry['id']);
content_check($briefRow['title']==='Brief'&&$briefRow['summary']===''&&$briefRow['body']==='<p>Only text</p>','missing title generated, only selected input stored');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,$briefPost+['title'=>'Forged'])));
cms_content_type_save($db,['type_key'=>$brief,'title'=>'Brief','revision'=>$profile['type']['revision'],'enabled'=>1,'allow_create'=>1,'author_profile'=>['title'=>1,'summary'=>2,'body'=>0]]);
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,$briefPost)));
$profile=cms_content_submission_model($db,$cfgBrief);
content_check(!$profile['system']['title']['required']&&$profile['system']['summary']['required'],'new optional/required system policy');
$briefPost=['title'=>'','summary'=>'Required summary','ui_language'=>'en','complete'=>'1','type_revision'=>$profile['type']['revision']];
$briefEntry=cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,$briefPost));
$briefRow=cms_content_entry($db,$briefEntry['id']);
content_check($briefRow['title']==='Brief'&&$briefRow['summary']==='Required summary'&&$briefRow['body']==='','optional title fallback and hidden body');
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,array_replace($briefPost,['summary'=>'']))));
content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$cfgBrief,$actor,$briefPost+['body'=>'Forged'])));
// Registered authors can reuse explicitly published files and material links.
$reuseType=cms_content_type_save($db,['type_key'=>'reuse-fixture','title'=>'Reuse','revision'=>0,'enabled'=>1,'allow_create'=>1,'comments'=>1,'moderated'=>1,'submit_moderated'=>1]);
foreach(['asset'=>'file','related'=>'reference'] as $field=>$kind) cms_content_field_save($db,['type_key'=>$reuseType,'type_revision'=>cms_content_type($db,$reuseType)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind,'public'=>1,'author_input'=>1,'reply_input'=>1]);
$reuseConfig=['type'=>$reuseType,'view'=>'list','accept_entries'=>1];
$reuseBlock=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>99,'enabled'=>1,'config'=>$reuseConfig]);
$reuseFiles=[];foreach(['author-shared','reply-shared','not-published'] as $name) $reuseFiles[$name]=fixture_media($db,$name.'.txt','text fixture')['address'];
$reuseUrls=array_map('cms_media_url',$reuseFiles);
$reuseDef=cms_content_type($db,$reuseType);
$sharedRoot=cms_content_create($db,$reuseDef,['title'=>'Author source','locale'=>'en','state'=>'published','values'=>['asset'=>$reuseUrls['author-shared']]]);
$sharedReply=cms_content_create($db,$reuseDef,['title'=>'Reply source','locale'=>'en','state'=>'published','values'=>['asset'=>$reuseUrls['reply-shared']]]);
$privateTarget=cms_content_create($db,$reuseDef,['title'=>'Private source','locale'=>'en','state'=>'draft','values'=>['asset'=>$reuseUrls['not-published']]]);
require_once $source.'/system/core/content-author-picker.php';
$lookupPost=['act'=>'content_submit','field'=>'related','type_revision'=>$reuseDef['revision']];
cms_transaction($db,static function(PDO $db) use($reuseConfig,$actor,$lookupPost,$sharedRoot,$sharedReply,$privateTarget,$reuseUrls) {
    $field=cms_content_author_picker_field($db,$reuseConfig,$actor,$lookupPost);
    $items=array_column(iterator_to_array(cms_content_author_picker_candidates($db,$field,'en','')),'value');
    content_check(in_array($sharedRoot,$items,true)&&in_array($sharedReply,$items,true)&&!in_array($privateTarget,$items,true),'picker excludes nonpublic material');
    $field=cms_content_author_picker_field($db,$reuseConfig,$actor,array_replace($lookupPost,['field'=>'asset']));
    $items=array_column(iterator_to_array(cms_content_author_picker_candidates($db,$field,'en','','author-shared')),'value');
    content_check($items===[$reuseUrls['author-shared']],'picker reuses public file gate and searches names');
    content_reject(fn()=>cms_content_author_picker_field($db,$reuseConfig,$actor,array_replace($lookupPost,['field'=>'missing'])));
    content_reject(fn()=>cms_content_author_picker_field($db,$reuseConfig,$actor,array_replace($lookupPost,['type_revision'=>1])));
    content_reject(fn()=>cms_content_author_picker_field($db,$reuseConfig+['display_submission'=>'0'],$actor,$lookupPost));
});
$reusePost=['title'=>'Reuse thread','body'=>'Text','summary'=>'','ui_language'=>'en','complete'=>'1','type_revision'=>$reuseDef['revision'],'values'=>['asset'=>$reuseUrls['author-shared'],'related'=>$sharedRoot]];
foreach([['asset'=>$reuseUrls['not-published'],'related'=>$sharedRoot],['asset'=>$reuseUrls['author-shared'],'related'=>$privateTarget],['asset'=>'/files/missing.txt','related'=>$sharedRoot]] as $bad)
    content_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$reuseConfig,$actor,array_replace($reusePost,['values'=>$bad]))));
$reuse=cms_transaction($db,static fn(PDO $db)=>cms_content_submit_inside($db,$reuseConfig,$actor,$reusePost))['id'];
cms_content_moderate($db,'entry',['entry_id'=>$reuse,'revision'=>1,'state'=>'published']);
content_check(cms_content_values($db,$reuseType,$reuse)['related']['value']===$sharedRoot,'author creates normal relation');
$reuseParent=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$reuseConfig,$reuse,$actor,null,'Parent','en',['asset'=>'','related'=>''],(int)$reuseDef['revision']));
cms_content_moderate($db,'comment',['entry_id'=>$reuse,'comment_id'=>$reuseParent,'revision'=>1,'state'=>'published']);
$reuseReply=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,$reuseConfig,$reuse,$actor,$reuseParent,'Attachment','en',['asset'=>$reuseUrls['reply-shared'],'related'=>$sharedReply],(int)$reuseDef['revision']));
$reuseObject=cms_query($db,'SELECT entry_id FROM core_content_entries WHERE reply_no=?',[$reuseReply])->fetchColumn();
content_check(cms_content_values($db,$reuseType,$reuseObject)['related']['value']===$sharedReply,'reply owns ordinary outgoing relation');
content_check(cms_content_incoming_model($db,$sharedReply,1)['items'][0]['entry_id']===$reuse,'reverse link opens owning thread');
content_check(cms_query($db,"SELECT 1 FROM core_media_references WHERE module_id='@content' AND record_key=? AND path=?",[$reuseObject,$reuseUrls['reply-shared']])->fetchColumn()!==false,'reply claims media in same transaction');
cms_content_moderate($db,'entry',['entry_id'=>$sharedReply,'revision'=>1,'state'=>'hidden']);
content_check(cms_media_marks(DR,[$reuseFiles['reply-shared']])===[$reuseUrls['reply-shared']=>false],'pending reply cannot make file public');
cms_content_moderate($db,'comment',['entry_id'=>$reuse,'comment_id'=>$reuseReply,'revision'=>1,'state'=>'published']);
content_check(cms_media_marks(DR,[$reuseFiles['reply-shared']])===[$reuseUrls['reply-shared']=>true],'visible reply publishes authorized file');
content_check(!isset(cms_content_display_fields($db,cms_content_object($db,$reuseObject),'en')['related']),'archived relation target hidden');
cms_content_moderate($db,'comment',['entry_id'=>$reuse,'comment_id'=>$reuseParent,'revision'=>2,'state'=>'hidden']);
content_check(cms_media_marks(DR,[$reuseFiles['reply-shared']])===[$reuseUrls['reply-shared']=>false],'hidden ancestor revokes attachment');
// Complete input restoration updates only the two mode columns and the type revision.
$profileKey=cms_content_type_save($db,['type_key'=>'profile-fixture','title'=>'Profile fixture','revision'=>0,'enabled'=>1]);
foreach(['visible'=>1,'private'=>0] as $field=>$public) {
    $def=['type_key'=>$profileKey,'type_revision'=>cms_content_type($db,$profileKey)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>'text'];
    if ($public) $def+=['public'=>1,'author_input'=>1,'reply_input'=>2];
    cms_content_field_save($db,$def);
}
$before=cms_content_fields($db,$profileKey);
$settings=['type_key'=>$profileKey,'title'=>'Profile fixture','revision'=>cms_content_type($db,$profileKey)['revision'],
    'enabled'=>1,'input_fields_complete'=>'1','input_fields'=>['visible'=>['author_input'=>'0','reply_input'=>'0']]];
content_reject(fn()=>cms_content_type_save($db,array_replace($settings,['input_fields'=>[]])));
content_reject(fn()=>cms_content_type_save($db,array_replace($settings,['input_fields'=>$settings['input_fields']+['private'=>['author_input'=>1,'reply_input'=>1]]])));
content_check(cms_content_fields($db,$profileKey)===$before,'rejected profile is atomic');
cms_content_type_save($db,$settings);
$after=cms_content_fields($db,$profileKey);
foreach(['author_input','reply_input'] as $name) {
    content_check((int)$after['visible'][$name]===0,'restored mode '.$name);
    $before['visible'][$name]=$after['visible'][$name];
}
content_check($before===$after,'all unrelated field settings preserved');
content_check((int)cms_content_type($db,$profileKey)['revision']===(int)$settings['revision']+1,'one profile revision');
content_reject(fn()=>cms_content_type_save($db,$settings));
$groupKey=cms_content_set_save($db,['set_key'=>'editor-selection','kind'=>'catalog','title'=>'Bulk group','revision'=>0]);
$one=cms_content_create($db,$definition,['title'=>'One','locale'=>'en']);$two=cms_content_create($db,$definition,['title'=>'Two','locale'=>'en']);
$batch=['type_key'=>$definition['type_key'],'selected'=>[$one=>1,$two=>2],'group_target'=>$groupKey.':1','group_action'=>'add','complete'=>'1'];
content_reject(fn()=>cms_content_admin_action($db,'content_records','group_selection',$batch));
content_check(cms_content_members($db,$one)===[]&&(int)cms_content_entry($db,$one)['revision']===1,'stale second selection rolls back the first');
$batch['selected'][$two]=1;cms_content_admin_action($db,'content_records','group_selection',$batch);
content_check(cms_content_members($db,$one)===[$groupKey]&&cms_content_members($db,$two)===[$groupKey],'both selected materials grouped');
$batch['selected']=[$one=>2,$two=>2];cms_content_admin_action($db,'content_records','group_selection',$batch);
content_check((int)cms_content_entry($db,$one)['revision']===2,'unchanged membership creates no new revision');
$batch['group_action']='remove';cms_content_admin_action($db,'content_records','group_selection',$batch);
content_check(cms_content_members($db,$one)===[]&&(int)cms_content_entry($db,$two)['revision']===3,'removal creates another revision and preserves the materials');
echo "PASS: core content constructor, selection, views, search, files, revisions, comments, presets, references, typed pages and input profiles.\n";
