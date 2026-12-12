<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];
require DR.'/system/core/content-block.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$catalog=cms_presentation_catalog();$keys=array_keys($catalog['material_types']);
ck($keys===cms_content_field_types(),'constructor field types');
ck(array_keys($catalog['collections'])===array_keys(cms_content_view_labels()),'collection registry');
ck(cms_content_system_fields()===$catalog['system_input'],'system fields');
foreach($catalog['presets'] as $key=>$spec) ck(cms_content_presets()[$key]===$spec['view']&&cms_content_typical_input($key)===$spec['author_profile'],'one source for typical profiles '.$key);
// Changing a deployed declaration, not a structure name, selects a capability.
$expectedRules=['news'=>[0,1,0,1],'forum'=>[1,1,1,1],'gallery'=>[0,1,0,1],'blog'=>[1,1,0,1],'custom'=>[0,1,0,1]];
foreach($expectedRules as $key=>$rules) ck(array_values(cms_structure_rule_defaults($key))===$rules,'type rule semantics '.$key);
ck(CMS_CONTENT_AUTHOR_PROFILE===$catalog['input_profiles']['author']&&CMS_CONTENT_REPLY_PROFILE===$catalog['input_profiles']['reply'],'one input default');
foreach($catalog['collections'] as $view=>$spec) {
    ck(cms_content_typical_output($view)['order']===($spec[3]??$catalog['collection_defaults']['order']),'ordering default '.$view);
    foreach($spec[2] as $cap) ck(cms_presentation_has($view,$cap),'declared capability '.$view.'/'.$cap);
}
foreach(['old-preset','unknown-rule','unknown-cap','invalid-order','invalid-initial-field','conflicting-discussion'] as $failure) {
    $bad=$catalog;
    switch($failure) {
        case 'old-preset': $bad['presets']['forum']=['forum',20];break;
        case 'unknown-rule': $bad['presets']['forum']['rules']['arbitrary']=1;break;
        case 'unknown-cap': $bad['collections']['forum'][2][]='execute_php';break;
        case 'invalid-order': $bad['collections']['forum'][3]='SQL';break;
        case 'invalid-initial-field': $bad['presets']['gallery']['fields'][0]['parameter']='invalid';break;
        case 'conflicting-discussion': $bad['collections']['forum'][2][]='discussion_count';break;
    }
    try {cms_presentation_validate_profiles($bad);throw new LogicException('Invalid catalog accepted: '.$failure);}
    catch(RuntimeException $e) {ck(true,'reject '.$failure);}
}
foreach($catalog['material_types'] as $key=>$spec) {
    ck(cms_material_field_types()===array_keys(cms_presentation_material_types('scalar')),'scalar registry');
    ck(cms_form_input_kind($key)===in_array($spec[0],['scalar','choice'],true),'intake '.$key);
    ck(cms_content_media_type($key)===($spec[0]==='media')&&cms_content_reference_type($key)===($spec[0]==='reference')&&cms_content_choice_type($key)===($spec[0]==='choice'),'validators '.$key);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t('material_type_'.$key,$lang)!=='material_type_'.$key,'localized type '.$key.'/'.$lang);
}
$fields=array_column(cms_content_block_contract()['fields'](['types'=>[],'sets'=>[],'fieldOptions'=>[]]),null,'key');
foreach($catalog['fields'] as $key=>$spec) {
    ck($spec[1]===null||isset($fields[$spec[1]]),'constructor flag '.$key);
    if ($key!=='fields') token_get_all(cms_presentation_example('field',$key),TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($spec[0],$lang)!==$spec[0],'localized slot '.$key.'/'.$lang);
}
foreach($catalog['output'] as $key=>$spec) {
    ck($spec[0]===null||isset($fields[$spec[0]]),'constructor function '.$key);
    ck(isset(cms_theme_contract()[$spec[3]]),'required fragment '.$key);
    token_get_all(cms_presentation_example('output',$key),TOKEN_PARSE);
    foreach([false,true] as $detail) ck(cms_content_output_context($key,$detail)===($spec[2]==='both'||$spec[2]===($detail?'detail':'collection')),'same scope '.$key);
    foreach(array_keys($catalog['collections']) as $mode) {
        ck(cms_content_output_enabled([],$mode,$key)===cms_presentation_default($spec[4],$mode),'auto '.$key.'/'.$mode);
        if ($spec[0]!==null) ck(!cms_content_output_enabled([$spec[0]=>'0'],$mode,$key),'off '.$key.'/'.$mode);
    }
}
foreach($catalog['examples'] as $path=>$examples) foreach(cms_theme_general_snippets($path,static fn()=>true) as $label=>$source) {
    ck(isset(cms_theme_contract()[$path]),'declared file '.$path);token_get_all($source,TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($label,$lang)!==$label,'localized example '.$label.'/'.$lang);
}
foreach(cms_theme_components() as $file=>$spec) {
    ck(is_file(DR.'/templates/base-minimal/components/'.$file),'component exists');
    token_get_all($spec[3],TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_mt('site-editor',$spec[0],'',$lang)!==$spec[0],'component description '.$file.'/'.$lang);
}
$registry=require DR.'/system/module-registry.php';
foreach(cms_presentation_module_files() as $file=>$module) {
    ck(isset($registry[$module]['block'])&&isset(cms_theme_contract()[$file]),'module block declaration '.$module);
    $root='blocks/'.$registry[$module]['block']['view'].'.php';
    ck((cms_presentation_module_files()[$root]??null)===$module,'same root as constructor '.$module);
}
foreach($catalog['module_blocks'] as $module=>[$view,$parts,$functions]) {
    $file='blocks/'.$view.'.php';$snippets=cms_theme_general_snippets($file,static fn()=>true);
    ck(!cms_theme_general_snippets($file,static fn()=>false),'disabled module has no insertions');
    foreach($functions as $key=>[$label,$kind,$target]) {
        ck(isset($snippets[$label])&&str_contains($snippets[$label],"'".$key."'"),'module insertion '.$module.'/'.$key);
        token_get_all($snippets[$label],TOKEN_PARSE);
        ck(str_contains(file_get_contents(DR.'/templates/base-minimal/'.$file),'cms_theme_module_feature($block,'.var_export($key,true).')'),'runtime and editor share module call '.$key);
        foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($label,$lang)!==$label,'localized module feature '.$key.'/'.$lang);
    }
}
ck(cms_theme_module_feature(['view'=>'text','data'=>['body'=>'<script>x</script>','secret'=>'secret']],'body')==='&lt;script&gt;x&lt;/script&gt;','module scalar escaped');
ck(cms_theme_module_feature(['view'=>'text','data'=>['secret'=>'secret']],'secret')==='','undeclared field not exposed');
ck(cms_theme_module_feature(['view'=>'chat','data'=>['form'=>['allowed'=>false],'selected'=>['state'=>'active']]],'compose')==='','denied chat form');
ck(cms_theme_module_feature(['view'=>'chat','data'=>['form'=>['allowed'=>true],'selected'=>['state'=>'invited']]],'history')==='','invited chat does not reveal history');
$code= <<<'PHP'
<?= cms_theme_module_feature($block, 'title') ?>
<?= cms_theme_module_feature($block, 'history') ?>
<?php // cms_theme_module_feature($block, 'comment'); ?>
PHP;
ck(cms_theme_context_notices($code,[],[],cms_theme_module_slots('blocks/text.php',static fn()=>true))===['cms_theme_module_feature: history'],'module diagnostic context');
ck(cms_theme_context_notices($code,[],[],cms_theme_module_slots('blocks/chat.php',static fn()=>true))===[],'allowed module calls');
ck(count(cms_theme_context_notices($code,[],[],cms_theme_module_slots('blocks/chat.php',static fn()=>false)))===2,'disabled module diagnostic');
// Only module activation is simulated; declarations, providers and validators are real.
if (!class_exists('Module',false)) {
    class Module {
        public static array $catalog=[];
        public static function registry(): array {return self::$catalog;}
        public static function enabled($id): bool {return $id==='feeds'||isset(self::$catalog[$id]['block']);}
        public static int $batchReads=0;
        public static function enabledMany(array $ids): array {++self::$batchReads;return array_combine($ids,array_map([self::class,'enabled'],$ids));}
    }
}
Module::$catalog=$registry;
$batchIds=[...array_keys(cms_presentation_module_blocks()),'missing-provider'];
$expected=array_combine($batchIds,array_map('cms_presentation_provider_ready',$batchIds));
$before=Module::$batchReads;
ck(cms_presentation_provider_readiness($batchIds)===$expected&&Module::$batchReads===$before+1,'catalog readiness uses one batch and preserves individual results');
ck(cms_presentation_provider_readiness([])===[]&&Module::$batchReads===$before+1,'empty projection avoids state read');
$activity=Module::enabledMany($batchIds);$before=Module::$batchReads;
ck(cms_presentation_provider_readiness($batchIds,$activity)===$expected&&Module::$batchReads===$before,'shared activity snapshot avoids a duplicate batch read');
require_once DR.'/system/core/structure-functions.php';
$compose=cms_module_output_key('ai-chat','compose');$history=cms_module_output_key('ai-chat','history');$pagination=cms_module_output_key('ai-chat','pagination');
$local=[$compose=>'0',$history=>'0'];
ck(cms_module_locked_settings('ai-chat',[],[])===[],'all declared settings available');
ck(array_keys(cms_module_locked_settings('ai-chat',$local,[]))===['context_turns','per_minute','daily_limit'],'one remaining function permits a shared field');
ck(array_keys(cms_module_locked_settings('ai-chat',$local,[$pagination=>'deny']))===['context_turns','per_minute','daily_limit','size'],'site prohibition locks the last available function');
ck(count(cms_module_locked_settings('ai-chat',['provider:ai-chat'=>'0',$compose=>'1'],[]))===4,'provider denial takes precedence over local slot');
ck(count(cms_module_locked_settings('ai-chat',[$compose=>'1'],['provider:ai-chat'=>'deny']))===4,'site provider denial takes precedence');
$provider=cms_block_contract('ai-chat');$all=($provider['fields'])(($provider['options'])());
$types=cms_block_types($local,[]);$visible=array_column($types['ai-chat']['fields'],'key');
ck(!in_array('context_turns',$visible,true)&&!in_array('per_minute',$visible,true)&&!in_array('daily_limit',$visible,true),'constructor omits locked fields');
ck(in_array('size',$visible,true)&&in_array('mode',$visible,true)&&in_array('guest_mode',$visible,true),'shared and unbound controls remain');
ck(!in_array('size',array_column(cms_block_setting_fields('ai-chat',$all,$local,[$pagination=>'deny']),'key'),true),'last slot denial hides shared control');
$locked=cms_module_locked_settings('ai-chat',$local,[]);
$saved=($provider['validate'])(['context_turns'=>37,'per_minute'=>19,'daily_limit'=>135,'title'=>'original']);
$input=cms_block_input_with_locked(['title'=>'changed','size'=>'35'],$saved,$locked);
$validated=($provider['validate'])($input);cms_block_assert_locked_preserved($validated,$saved,$locked);
ck($validated['title']==='changed'&&$validated['size']===35&&$validated['context_turns']===37&&$validated['per_minute']===19&&$validated['daily_limit']===135,'actual provider preserves locked values exactly');
foreach([['context_turns'=>'37'],['context_turns'=>'0'],['daily_limit'=>null],['per_minute'=>['3']]] as $forged) {
    try {cms_block_input_with_locked($forged,$saved,$locked);throw new LogicException('locked input accepted');}
    catch(InvalidArgumentException $expected) {ck(true,'reject submitted locked field');}
}
foreach([array_diff_key($saved,['daily_limit'=>true]),array_replace($saved,['context_turns'=>'37'])] as $drift) {
    try {cms_block_assert_locked_preserved($drift,$saved,$locked);throw new LogicException('locked value changed');}
    catch(DomainException $expected) {ck(true,'validator cannot discard or alter locked value');}
}
ck(cms_block_input_with_locked(['title'=>'new'],[],$locked)===['title'=>'new'],'new block uses provider defaults');
try {cms_block_setting_fields('ai-chat',[],$local,[]);throw new LogicException('unregistered field accepted');}
catch(RuntimeException $expected) {ck(true,'binding must name a real provider field');}
$matrix=cms_structure_function_catalog();
ck($matrix[$compose]['settings_fields']===['context_turns','per_minute','daily_limit'],'matrix owns setting dependencies');
ck($matrix[$history]['settings_fields']===['size']&&$matrix[$pagination]['settings_fields']===['size'],'shared dependency listed under both functions');
$row=['preset'=>'forum','view'=>'forum','author_profile'=>cms_content_typical_input('forum'),'feed_format'=>'both','display_discussion'=>'1','search_index'=>'1','module_output'=>[]]+cms_structure_rule_defaults('forum');
$policy=['rss'=>'deny','display_discussion'=>'deny','search_index'=>'deny',$compose=>'deny'];
$states=cms_structure_function_states($row,$matrix,false,$policy);
ck(!$states['rss']&&$states['json']&&!$states['display_discussion']&&!$states['field_replies']&&!$states['search_index']&&!$states[$compose],'one policy snapshot resolves all matrix consumers');
$states=cms_structure_function_states($row,$matrix,false,[]);
ck($states['rss']&&$states['json']&&$states['display_discussion']&&$states['field_replies']&&$states['search_index']&&$states[$compose],'no persisted preference changed by denial');
// Two placements of one shared theme file must have independent projections.
require_once DR.'/system/core/site-editor/theme-draft-tools.php';
$root=DR.'/templates/base-minimal';$file='blocks/core-content.php';
$makePlacement=static fn($id,$uid,$module,$view,$config,$modes=[])=>['row'=>['id'=>$id,'page_uid'=>$uid,'module_id'=>$module,
    'revision'=>4,'enabled'=>1,'structure_block'=>10,'structure_revision'=>3],'config'=>$config,'view'=>$view,'modes'=>$modes];
$a=$makePlacement(10,str_repeat('a',32),'@content','forum',['view'=>'forum','feed_format'=>'json','accept_entries'=>1,'show_summary'=>'1']);
$b=$makePlacement(20,str_repeat('b',32),'@content','forum',['view'=>'forum','feed_format'=>'off','accept_entries'=>0,'show_summary'=>'0']);
$type=['revision'=>7,'allow_create'=>1,'comments'=>1];
$ap=cms_theme_editor_projection($file,$root,$a,[],$type,[]);
$bp=cms_theme_editor_projection($file,$root,$b,[],$type,[]);
ck(isset($ap['features']['feed_links'],$ap['features']['submission'])&&!isset($bp['features']['feed_links'],$bp['features']['submission']),'same source different effective feature sets');
$fields='blocks/forum/forum.php';
ck(isset(cms_theme_editor_projection($fields,$root,$a,[],$type,[])['slots']['summary'])&&!isset(cms_theme_editor_projection($fields,$root,$b,[],$type,[])['slots']['summary']),'local display flag in editor');
ck(!isset(cms_theme_editor_projection($fields,$root,$a,[],$type,['show_summary'=>'deny'])['slots']['summary']),'explicit global deny in editor');
ck(!isset(cms_theme_editor_projection($file,$root,$a,[],$type,['json'=>'deny'])['features']['feed_links']),'effective feed availability in editor');
ck(isset(cms_theme_editor_projection($file,$root,null,[],null,['json'=>'deny'])['features']['feed_links']),'shared file retains allowed RSS vocabulary');
ck(!isset(cms_theme_editor_projection($file,$root,null,[],null,['json'=>'deny','rss'=>'deny'])['features']['feed_links']),'shared file excludes globally prohibited feed functions');
ck(cms_theme_editor_placement_views($fields,$root,'@content',$a['config'],[],[])===['forum'],'compatible collection file');
ck(cms_theme_editor_placement_views('blocks/gallery/gallery.php',$root,'@content',$a['config'],[],[])===[],'unrelated view cannot acquire placement');
$chat=$makePlacement(30,$a['row']['page_uid'],'ai-chat','chat',[],[$compose=>'0']);$chatFile='blocks/chat.php';
$chatProjection=cms_theme_editor_projection($chatFile,$root,$chat,[],null,[]);
ck(!isset($chatProjection['moduleSlots']['compose'])&&isset($chatProjection['moduleSlots']['history']),'module projection follows selected structure');
ck(isset(cms_theme_editor_projection($chatFile,$root,null,[],null,[$compose=>'0'])['moduleSlots']['compose']),'shared source retains explicitly overridable site default');
ck(!isset(cms_theme_editor_projection($chatFile,$root,null,[],null,[$compose=>'deny'])['moduleSlots']['compose']),'shared source respects global prohibition');
ck(cms_theme_editor_placement_views($chatFile,$root,'ai-chat',[],['provider:ai-chat'=>'0'],[])===[],'denied module absent from contextual placement list');
ck(cms_theme_editor_placement_views($chatFile,$root,'ai-chat',[],[],['provider:ai-chat'=>'deny'])===[],'site-wide provider prohibition');
ck(cms_theme_editor_placement_views('blocks/chat-compose.php',$root,'ai-chat',[],[],[])===['chat'],'compatible module partial retains context');
parse_str(parse_url(cms_theme_editor_related_url($root,'blocks/forum/forum-topic.php',$a,[]),PHP_URL_QUERY),$query);
ck($query['placement']==='10:forum-topic','navigation to detail preserves placement and selects compatible view');
parse_str(parse_url(cms_theme_editor_related_url($root,'site/page.php',$a,[]),PHP_URL_QUERY),$query);
ck(!isset($query['placement']),'unrelated shared source is not falsely bound');
$choices=['10:forum'=>$a,'20:forum'=>$b];
ck(cms_theme_editor_select_placement($choices,'10:forum')===$a&&cms_theme_editor_select_placement($choices,'')===null,'exact context or explicit shared source');
foreach(['999:forum','10:gallery','10:forum-topic',[],null] as $wrong) {
    try {cms_theme_editor_select_placement($choices,$wrong);throw new LogicException('invalid placement accepted');}
    catch(InvalidArgumentException $expected) {ck(true,'unknown, incompatible or malformed placement rejected');}
}
$stamp=cms_theme_editor_context_stamp('base-minimal',$file,$a,$type,[],$ap);
$shared=cms_theme_editor_context_stamp('base-minimal',$file,null,null,[],$ap);
$other=$a;$other['row']['structure_revision']++;
$changed=$a;$changed['row']['revision']++;
$changedMode=$a;$changedMode['config']['feed_format']='off';
$changedType=$type;$changedType['revision']++;
foreach([$shared,cms_theme_editor_context_stamp('base-minimal',$file,$b,$type,[],$ap),
    cms_theme_editor_context_stamp('base-minimal',$file,$other,$type,[],$ap),
    cms_theme_editor_context_stamp('base-minimal',$file,$changed,$type,[],$ap),
    cms_theme_editor_context_stamp('base-minimal',$file,$changedMode,$type,[],$ap),
    cms_theme_editor_context_stamp('base-minimal',$file,$a,$changedType,[],$ap),
    cms_theme_editor_context_stamp('base-minimal',$file,$a,$type,['rss'=>'deny'],$ap),
    cms_theme_editor_context_stamp('base-minimal',$fields,$a,$type,[],$ap),
    cms_theme_editor_context_stamp('other-theme',$file,$a,$type,[],$ap),null,[]] as $wrong) {
    try {cms_theme_editor_require_context($stamp,$wrong);throw new LogicException('stale context accepted');}
    catch(SpsDraftConflictException $expected) {ck(true,'context stamp invalidated');}
}
cms_theme_editor_require_context($stamp,$stamp);ck(true,'unchanged scoped context accepted');
try {cms_theme_editor_require_context($stamp,$stamp,true);throw new LogicException('invalid context accepted');}
catch(SpsDraftConflictException $expected) {ck(true,'invalid context never authorizes save');}
echo "PASS: $n shared presentation registry, localization, constructor and context checks.\n";
