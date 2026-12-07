<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('generic_check')) exit(2);
$layoutRow=cms_site_builder_model($db,$primary)['rows'][$forum['page_uid']];
generic_check($layoutRow['navigation']==='horizontal'&&$layoutRow['card_width']==='compact'&&$layoutRow['preview_fields']==='-'&&$layoutRow['grid_columns']==='2'&&$layoutRow['image_position']==='right'&&$layoutRow['feed_format']==='both'&&$layoutRow['feed_size']===17,'builder persists independent presentation and feed settings');
$next=cms_site_builder_model($db,$primary,'forum')['rows'];$next['new-forum']=array_replace($next['new-forum'],['active'=>1,'title'=>'Second forum','moderated'=>0]);
cms_site_builder_save($db,['sections'=>$next,'sections_complete'=>'1'],$primary);
generic_check(count(cms_site_builder_rows($db))===4&&cms_content_type($db,$forum['type_key'])['moderated']===1,'new instance independent of existing forum');
// Instance controls are separate from bulk installation and definition state.
$beforeSections=cms_site_builder_rows($db);
$uid=cms_structure_create($db,['preset'=>'forum','title'=>'Third forum','address'=>'/community/third-forum'],$primary);
$created=cms_site_builder_rows($db)[$uid];
generic_check(!(int)$created['published']&&!(int)$created['enabled']&&(int)$created['type_enabled']===1,'new instance not published but definition enabled');
generic_check(array_intersect_key(cms_site_builder_rows($db),$beforeSections)===$beforeSections,'create preserves other sections');
$catalog=cms_structure_catalog($db,$primary,'forum',$uid);
generic_check(count($catalog['rows'])===3&&array_keys($catalog['editor']['rows'])===[$uid],'one instance editor, same-kind table');
$layoutSources=$catalog['editor']['layout_sources'];
generic_check(count($layoutSources)===count(cms_site_builder_rows($db))-1&&!array_filter(array_keys($layoutSources),static fn($k)=>str_starts_with($k,$uid.':')||!preg_match('/^[a-f0-9]{32}:[a-f0-9]{64}$/D',$k)),'layout sources are persisted page UIDs and exclude the selected page and unsaved draft');
$matrix=cms_structure_catalog($db,$primary,'@functions');
generic_check(count($matrix['columns'])===5&&isset($matrix['functions']['display_neighbors'],$matrix['functions']['input_title'],$matrix['functions']['pagination']),'one column per persisted section and catalog-owned features');
generic_check(cms_content_feed_local_modes($matrix['columns'][$uid])===['rss'=>'auto','json'=>'auto'],'new structure inherits independent site feed defaults');
cms_structure_save_site_policy($db,['catalog'=>$matrix['catalog_token'],'complete'=>'1','policy'=>['rss'=>'1']]);
$feedPolicy=cms_structure_catalog($db,$primary,'@functions');
generic_check(cms_structure_catalog($db,$primary,'@functions',$uid,$uid)['columns'][$uid]['states']['rss'],'typical preview inherits site feed default');
generic_check($feedPolicy['columns'][$uid]['states']['rss']&&!$feedPolicy['columns'][$uid]['states']['json'],'site default supplies only the inherited public format');
cms_structure_save_site_policy($db,['catalog'=>$feedPolicy['catalog_token'],'complete'=>'1','policy'=>['rss'=>'auto']]);
$column=$matrix['columns'][$uid];
$matrixPost=['section_uid'=>$uid,'token'=>$column['token'],'catalog'=>$matrix['catalog_token'],'complete'=>'1',
    'features'=>['display_neighbors'=>'1','input_summary'=>'2','rss'=>'1','json'=>'1']];
cms_structure_save_functions($db,$matrixPost);
$changed=cms_structure_catalog($db,$primary,'@functions')['columns'];
generic_check($changed[$uid]['states']['display_neighbors']&&$changed[$uid]['states']['input_summary']===2&&$changed[$forum['page_uid']]===$matrix['columns'][$forum['page_uid']],'only edited column changes');
$preview=cms_structure_catalog($db,$primary,'@functions',null,$uid);
generic_check(!$preview['columns'][$uid]['states']['display_neighbors']&&$preview['columns'][$uid]['token']===$changed[$uid]['token'],'reset preview leaves saved values intact');
try {cms_structure_save_functions($db,$matrixPost);throw new LogicException('Stale matrix accepted');} catch(DomainException) {}
$matrixPost['token']=$changed[$uid]['token'];$matrixPost['features']=['rss'=>'0','display_neighbors'=>'auto'];
foreach ([['catalog'=>'stale'],['complete'=>''],['features'=>['rss'=>'0','pagination'=>'0']]] as $bad) {
    try {cms_structure_save_functions($db,$bad+$matrixPost);throw new LogicException('Invalid matrix accepted');}
    catch(InvalidArgumentException|DomainException) {}
    generic_check(cms_structure_catalog($db,$primary,'@functions')['columns'][$uid]['token']===$matrixPost['token'],'invalid patch atomic');
}
cms_structure_save_functions($db,$matrixPost);
$after=cms_structure_catalog($db,$primary,'@functions')['columns'][$uid];
generic_check(!$after['states']['rss']&&$after['states']['json']&&$after['states']['input_summary']===2&&$after['display_neighbors']==='auto','explicit off, omitted keys survive, inheritance restored');
$policyPost=['catalog'=>$matrix['catalog_token'],'complete'=>'1','policy'=>['json'=>'deny','display_neighbors'=>'1']];
cms_structure_save_site_policy($db,$policyPost);
$withPolicy=cms_structure_catalog($db,$primary,'@functions');
generic_check(!$withPolicy['columns'][$uid]['states']['json']&&$withPolicy['columns'][$uid]['states']['display_neighbors'],'global prohibition and inherited layout applied');
try {cms_structure_save_site_policy($db,$policyPost);throw new LogicException('Stale site policy accepted');} catch(DomainException) {}
try {cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$after]],$primary);throw new LogicException('Stale structure form accepted');}
catch(DomainException $expected) {generic_check(true,'ordinary structure form invalidated by site policy change');}
$ordinary=cms_structure_catalog($db,$primary,'forum',$uid)['selected'];
$feedControls=cms_content_feed_controls($ordinary,$withPolicy['policy']);
generic_check($feedControls['json']['blocked']&&$feedControls['json']['mode']==='1'&&!$feedControls['json']['effective'],'denied JSON retains its saved preference');
generic_check(!$feedControls['rss']['blocked']&&array_keys($feedControls['rss']['options'])===['auto',0,1],'ordinary form exposes independent RSS modes');
generic_check(array_keys(cms_function_local_options('display_neighbors','auto',['auto'=>1,0=>2,1=>3],['display_neighbors'=>'deny']))===['auto'],'layout form offers only the preserved local mode under site denial');
$ordinary['feed_format']='off';
$beforeRejected=cms_site_builder_rows($db,$uid)[$uid];
try {cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$ordinary]],$primary);throw new LogicException('Disallowed ordinary structure update accepted');}
catch(InvalidArgumentException $expected) {generic_check(cms_site_builder_rows($db,$uid)[$uid]===$beforeRejected,'denied feed change rolls back the full ordinary form');}
$blocked=['section_uid'=>$uid,'token'=>$withPolicy['columns'][$uid]['token'],'catalog'=>$withPolicy['catalog_token'],'complete'=>'1','features'=>['json'=>'1']];
try {cms_structure_save_functions($db,$blocked);throw new LogicException('Blocked local change accepted');} catch(InvalidArgumentException) {}
$blocked['features']=['input_title'=>'2'];
cms_structure_save_functions($db,$blocked);
cms_structure_save_site_policy($db,['catalog'=>$withPolicy['catalog_token'],'complete'=>'1','policy'=>['json'=>'auto','display_neighbors'=>'auto']]);
$after=cms_structure_catalog($db,$primary,'@functions')['columns'][$uid];
generic_check($after['states']['json']&&!$after['states']['display_neighbors'],'removing global policy restores preserved local mode and profile');
$ordinary=cms_structure_catalog($db,$primary,'forum',$uid)['selected'];
unset($ordinary['feed_format']);$ordinary['feed_modes']=['rss'=>'auto','json'=>'0'];
cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$ordinary]],$primary);
$after=cms_structure_catalog($db,$primary,'@functions')['columns'][$uid];
generic_check(cms_content_feed_local_modes($after)===['rss'=>'auto','json'=>'0'],'ordinary structure form writes independent matrix modes');
$ordinary=cms_structure_catalog($db,$primary,'forum',$uid)['selected'];
unset($ordinary['feed_format']);$ordinary['feed_modes']=['rss'=>'0','json'=>'1'];
cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$ordinary]],$primary);
$after=cms_structure_catalog($db,$primary,'@functions')['columns'][$uid];
generic_check(cms_content_feed_local_modes($after)===['rss'=>'0','json'=>'1'],'ordinary form can remove inheritance explicitly');
$scoped=cms_structure_catalog($db,$primary,'@functions',$uid);
generic_check(array_keys($scoped['columns'])===[$uid]&&$scoped['selected']['preset']==='forum','context matrix bound to selected UID');
$patch=['section_uid'=>$uid,'token'=>$after['token'],'catalog'=>$scoped['catalog_token'],'complete'=>'1','features'=>['sitemap'=>'0']];
cms_structure_save_functions($db,$patch);
generic_check(!(int)cms_site_builder_rows($db,$uid)[$uid]['sitemap']&&(int)cms_site_builder_rows($db,$forum['page_uid'])[$forum['page_uid']]['sitemap'],'page sitemap preference isolated');
$catalog=cms_structure_catalog($db,$primary,'forum',$uid);
$settings=$catalog['selected'];$settings['title']='Third forum renamed';$settings['active']=1;$settings['view']='table';$settings['address']='/community/third-forum/topics';
$peerId=$gallery['page_uid'];$peers=cms_site_builder_model($db,$primary)['rows'];$peer=$peers[$peerId];
$layoutKey=$peerId.':'.$peer['token'];
generic_check(isset($catalog['editor']['layout_sources'][$layoutKey]),'review source is the actual option emitted by the editor');
$copy=['section_uid'=>$uid,'sections'=>[$uid=>$settings],'review'=>'layout','layout_source'=>$layoutKey];
$prior=cms_site_builder_rows($db);$borrowed=cms_structure_review($db,$copy,$primary);
generic_check($borrowed['display_variant']==='compact'&&$borrowed['pagination_variant']==='compact'&&$settings['display_variant']===''&&$settings['pagination_variant']==='','copy block and pager appearance into preview only');
generic_check($borrowed['view']===$peer['view']&&$borrowed['title']===$settings['title']&&$borrowed['visibility']===$settings['visibility']&&$borrowed['type_key']===$settings['type_key']&&cms_site_builder_rows($db)===$prior,'borrow presentation across sections without modifying identity, content or publication');
try {cms_structure_review($db,array_replace($copy,['layout_source'=>$peerId.':'.str_repeat('0',64)]),$primary);throw new LogicException('Stale source accepted');}
catch(DomainException $expected) {generic_check(!$db->inTransaction()&&cms_site_builder_rows($db)===$prior,'stale layout source aborts review');}
$beforeReview=cms_site_builder_rows($db);
$review=cms_structure_review($db,['section_uid'=>$uid,'sections'=>[$uid=>$settings]],$primary);
generic_check($review['title']===$settings['title']&&$review['view']==='table'&&$review['address']===$primary.$settings['address']&&$review['token']===$settings['token'],'review returns canonical proposed settings and original token');
generic_check(cms_site_builder_rows($db)===$beforeReview&&!$db->inTransaction(),'review leaves all revisions and routes intact');
cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$settings]],$primary);
$row=cms_site_builder_rows($db)[$uid];
generic_check(!(int)$row['published']&&!(int)$row['enabled']&&json_decode($row['config_json'],true)['view']==='table','settings do not publish');
generic_check($row['slug']===$created['slug']&&$row['route_path']==='/community/third-forum/topics'&&cms_site_section_resolve($db,'/community/third-forum','')===null,'moving route preserves identity and removes former address');
generic_check(cms_site_section_resolve($db,'/community/third-forum/topics','')['page_uid']===$uid,'nested route resolves');
generic_check(array_intersect_key(cms_site_builder_rows($db),$beforeSections)===$beforeSections,'settings preserve other sections');
try {cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$settings,$forum['page_uid']=>$settings]],$primary);throw new LogicException('Multi-instance settings accepted');}
catch(InvalidArgumentException $expected) {generic_check(true,'other instance rejected');}
$token=cms_function_policy_token($row);
$overview=array_column(cms_admin_dashboard_sections($db),null,'id');
generic_check(array_keys($overview)===array_keys(cms_site_builder_rows($db)),'overview includes every connected structure in position order');
generic_check($overview[$uid]['token']===$token&&!$overview[$uid]['active']&&$overview[$uid]['settings']===cms_structure_url('forum',['section_uid'=>$uid]),'overview controls address the selected structure');
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>$overview[$uid]['token'],'active'=>'1']);
generic_check(array_column(cms_admin_dashboard_sections($db),null,'id')[$uid]['active'],'overview reads the resulting visibility');
$visible=cms_site_builder_rows($db)[$uid];
generic_check((int)$visible['published']===1&&(int)$visible['enabled']===1&&$visible['type_revision']===$row['type_revision'],'toggle only display');
try {cms_structure_toggle($db,['section_uid'=>$uid,'token'=>$token,'active'=>'0']);throw new LogicException('Stale toggle accepted');}
catch(DomainException $expected) {generic_check(true,'stale toggle rejected');}
$thirdEntry=cms_content_save($db,['type_key'=>$visible['type_key'],'type_revision'=>$visible['type_revision'],'entry_id'=>'','revision'=>0,'title'=>'Retained topic','body'=>'<p>Text</p>','summary'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$visible['set_key']]]);
require_once $source.'/system/core/search.php';
require_once $source.'/system/core/content-feeds.php';
$publicPages=static fn()=>array_column(iterator_to_array(cms_search_page_rows(),false),'uid');
generic_check(in_array($uid,$publicPages(),true),'published structure indexed before override');
$applyFeatures=static function(array $changes) use($db,$uid,$primary): void {
    $matrix=cms_structure_catalog($db,$primary,'@functions',$uid);
    cms_structure_save_functions($db,['section_uid'=>$uid,'catalog'=>$matrix['catalog_token'],'token'=>$matrix['selected']['token'],'features'=>$changes,'complete'=>'1']);
};
