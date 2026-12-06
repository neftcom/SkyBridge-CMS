<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
require $source.'/system/install-site.php';
require_once $source.'/system/admin-credentials.php';
require_once $source.'/system/core/site-builder-admin.php';
require_once $source.'/system/core/admin-dashboard.php';
$n=0;function generic_check($ok,$msg): void {global $n;if (!$ok) throw new LogicException($msg);++$n;}
$root=sys_get_temp_dir().'/cms-init-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
define('DR',$root);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);
});
generic_check(sps_site_is_generic($source),'distribution is generic');
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/data',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $file) {
    $relative=substr($file->getPathname(),strlen($source)+1);
    generic_check(!$file->isLink(),'seed has no symlink');
    $dest=$root.'/'.$relative;
    if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
    else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
}
$config=cms_site_config();
generic_check($config['adminPassword']==='' && $config['salt']==='' && $config['ticketSalt']==='' && $config['adminEmail']==='','no installed credentials');
generic_check($config['template']==='base-minimal','neutral theme default');
generic_check(!file_exists($root.'/data/config/module-state.dat')&&!file_exists($root.'/data/config/languages.json'),'module settings have no physical record files');
generic_check(!file_exists($root.'/data/private/core/site.sqlite3'),'clean seed contains no initialized database');
generic_check(scandir($root.'/data/media')===['.','..','.gitkeep'],'empty media');
generic_check(scandir($root.'/data/history')===['.','..','.gitkeep'],'empty history');
generic_check(scandir($root.'/data/private')===['.','..','.gitkeep'],'empty private state');
generic_check(!file_exists($root.'/data/users/list.dat'),'no obsolete account index');
$packages=['ai-chat','avatars','contact-inbox','feeds','geometry-consumer-fixture','max','news-digest','site-diagnostics','sitemap','telegram','text-library'];
$actual=array_map('basename',glob($source.'/modules/*',GLOB_ONLYDIR));sort($actual,SORT_STRING);
generic_check($actual===$packages,'only declared distribution packages');
generic_check(!array_diff(array_map('basename',glob($root.'/data/modules/*',GLOB_ONLYDIR)),$packages),'no data of undeclared packages');
foreach (['experts','advantages','gratitude','documents','snippets','newstape','jobs','scientific','events','publication'] as $retired) generic_check(!is_dir($root.'/modules/'.$retired)&&!is_dir($root.'/data/modules/'.$retired),'retired catalog absent '.$retired);
generic_check(sps_storage_json_read($root.'/data/modules/contact-inbox/settings.dat')['mail']['enabled']===false,'delivery disabled');
$routes=sps_storage_json_read($root.'/data/pages/list.dat');
generic_check($routes===['index'],'only one neutral starter page');
generic_check(!glob($root.'/data/pages/*.dat')&&!glob($root.'/data/navigation/*.dat'),'no physical page or navigation records');
generic_check(sps_record_read_bytes($root.'/data/navigation/links_gorizont.dat')==="page<||>index<||>Главная\n",'neutral starter navigation');
foreach ($routes as $id) {
    $fields=explode('<||>',sps_record_read_bytes($root.'/data/pages/cfg_'.$id.'.dat'));
    generic_check(($fields[9] ?? '')===($id==='index'?'':'hidden'),'only home published '.$id);
    $record=sps_storage_json_read($root.'/data/pages/page_'.$id.'.dat');
    generic_check($record['schema']==='sps.article' && $record['composition_version']===1,'current page format');
}

// The real profile installs a module page. Copy only trusted source code to
// the isolated root; never copy live records or real owner credentials.
foreach (['system','templates','modules'] as $dir) {
    $tree=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/'.$dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($tree as $file) {
        if ($file->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$root.'/'.substr($file->getPathname(),strlen($source)+1);
        if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
        else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
    }
}
$before=cms_site_config();
try {sps_install_site($root,'Fixture','admin@example.test','http://example.test','invalid-password');throw new LogicException('HTTP accepted');}
catch (InvalidArgumentException $expected) {generic_check(cms_site_config()===$before,'bad input does not write');}
$password='fixture-'.bin2hex(random_bytes(12));
$primary='https://example.test';
$plan=cms_site_builder_model(null,$primary);$setup=cms_theme_setup('fixture-theme');$choice=['mode'=>'theme','theme'=>'fixture-theme'];
generic_check(array_keys($plan['rows'])===['new-news','new-forum','new-gallery','new-blog'],'installer offers exactly four directions');
$quick=sps_install_profile_plan($plan,['profiles_complete'=>'1','profiles'=>['forum','blog']],'de',$setup);
generic_check(array_keys($quick['sections'])===['new-forum','new-blog']&&$quick['sections']['new-forum']['order']==='activity'&&$quick['sections']['new-blog']['title']==='Blogs'&&$quick['sections']['new-forum']['address']==='/community'&&$quick['sections']['new-blog']['address']==='/blogs','quick setup resolves only checked localized presets');
generic_check(sps_install_profile_plan($plan,['profiles_complete'=>'1'],'en',$setup)['sections']===[],'explicit empty site');
foreach ([[],['profiles_complete'=>'1','profiles'=>['forum','forum']],['profiles_complete'=>'1','profiles'=>['page']]] as $bad) {
    try {sps_install_profile_plan($plan,$bad,'en',$setup);throw new LogicException('Invalid short setup accepted');}
    catch (InvalidArgumentException $expected) {generic_check(true,'invalid or truncated setup rejected');}
}
$rows=$plan['rows'];
$rows['new-forum']['active']=1;
$rows['new-forum']['visibility']='assigned';
$rows['new-gallery']=array_replace($rows['new-gallery'],['active'=>1,'address'=>'gallery.example.test','locale'=>'de']);
$rows['new-news']=array_replace($rows['new-news'],['active'=>1,'address'=>'https://news-example.test','locale'=>'en','view'=>'cards']);
$broken=$rows;$broken['new-news']['address']='/search';
try {sps_install_site($root,'Fixture','admin@example.test',$primary,$password,['sections'=>$broken,'sections_complete'=>'1','site_language'=>'fr'],$choice);throw new LogicException('Invalid section plan accepted');}
catch (InvalidArgumentException $expected) {
    generic_check(cms_owner_row()===null&&cms_language_settings()['default']==='ru'&&cms_site_builder_rows(cms_db())===[],'failed section plan rolls back owner and pages');
}
sps_install_site($root,'Новый & сайт','admin@example.test','https://example.test/',$password,['sections'=>$rows,'sections_complete'=>'1','site_language'=>'de'],$choice);
generic_check(cms_db()->query("SELECT title FROM core_pages WHERE slug='index'")->fetchColumn()===cms_t('settings_homepage','de'),'starter homepage in chosen language');
generic_check(cms_language_settings()===['default'=>'de','digest'=>'de'],'site language committed with owner');
$db=cms_db();generic_check(cms_site_config($db)['template']==='fixture-theme','Thematic theme selected only after installation');$sections=cms_site_builder_rows($db);$byPreset=array_column($sections,null,'preset');
// A chosen section is an empty definition and placement, never a seed record.
$expectedRoutes=['index','library',...array_column($sections,'slug')];
sort($expectedRoutes,SORT_STRING);
generic_check($db->query('SELECT slug FROM core_pages ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN)===$expectedRoutes,'Selected empty sections, library and home');
foreach (['core_content_entries','core_content_values','core_content_links','core_content_choice_values','core_content_choice_options','core_content_members',
          'core_content_translations','core_content_value_translations','core_content_pages'] as $table)
    generic_check((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()===0,'no seeded business records: '.$table);
generic_check((int)$db->query("SELECT count(*) FROM core_history_snapshots h WHERE h.kind NOT IN ('page','placement') OR (h.kind='page' AND NOT EXISTS(SELECT 1 FROM core_pages p WHERE p.uid=h.subject))")->fetchColumn()===0,'only initial revisions of selected pages may be retained');
generic_check((int)$db->query('SELECT count(*) FROM core_content_sets')->fetchColumn()===3,'only explicitly selected section catalogs');
generic_check((int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()===1,'only installed owner account');
generic_check((int)$db->query('SELECT count(*) FROM core_page_blocks')->fetchColumn()===4,'Selected sections and library placement');
generic_check((int)$db->query('SELECT count(*) FROM core_navigation_links')->fetchColumn()===5,'Generated navigation including library');
generic_check(scandir($root.'/data/media')===['.','..','.gitkeep'],'installation does not import images or documents');
generic_check(count($sections)===3&&count(array_unique(array_column($sections,'type_key')))===3&&count(array_unique(array_column($sections,'set_key')))===3,'independent installed sections');
generic_check((int)$db->query('SELECT count(*) FROM core_content_roles')->fetchColumn()===6*(int)$db->query('SELECT count(*) FROM core_content_types')->fetchColumn(),'each structure receives its own six default roles');
generic_check($byPreset['forum']['visibility']==='assigned'&&$byPreset['gallery']['visibility']==='public','independent visibility from installer');
generic_check((int)$db->query('SELECT count(*) FROM core_content_account_roles')->fetchColumn()===0,'no automatic administrative assignments');
$forum=$byPreset['forum'];$gallery=$byPreset['gallery'];$news=$byPreset['news'];
generic_check($forum['host_origin']===null&&$gallery['host_origin']==='https://gallery.example.test'&&$news['host_origin']==='https://news-example.test','all three addressing modes');
generic_check($forum['route_path']==='/forum'&&$gallery['route_path']==='/'&&$news['route_path']==='/', 'canonical installed addresses');
generic_check(cms_site_section_resolve($db,'/forum','')['page_uid']===$forum['page_uid']&&cms_site_section_resolve($db,'/'.$forum['slug'],'')===null,'only canonical route resolves');
generic_check(cms_site_section_page_allowed($db,$forum['page_uid'],'')&&!cms_site_section_page_allowed($db,$gallery['page_uid'],'')&&cms_site_section_page_allowed($db,$gallery['page_uid'],$gallery['host_origin']),'host-bound section routing');
generic_check(cms_host_resolve('https://news-example.test',$primary,['https://news-example.test'=>['home_uid'=>$news['page_uid'],'locale'=>'en']])['home_uid']===$news['page_uid']&&cms_host_resolve('https://unknown.test',$primary,[])===null,'only registered alternate hosts');
generic_check((int)$forum['allow_create']===1&&(int)$gallery['allow_create']===0,'independent creation policies');
$entry=cms_content_save($db,['type_key'=>$forum['type_key'],'type_revision'=>$forum['type_revision'],'entry_id'=>'','revision'=>0,'title'=>'Topic','body'=>'<p>Text</p>','summary'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$forum['set_key']]]);
$plan=cms_site_builder_model($db,$primary)['rows'];$disabled=$plan;$disabled[$forum['page_uid']]['active']=0;
cms_site_builder_save($db,['sections'=>$disabled,'sections_complete'=>'1'],$primary);
generic_check(!cms_site_section_page_allowed($db,$forum['page_uid'],'')&&cms_content_entry($db,$entry)!==null&&!cms_content_public_entry($db,['type'=>$forum['type_key']],$entry),'disable preserves data and revokes public placement');
try {cms_site_builder_save($db,['sections'=>$plan,'sections_complete'=>'1'],$primary);throw new LogicException('Stale plan accepted');}
catch (DomainException $expected) {generic_check(true,'stale builder token rejected');}
$next=cms_site_builder_model($db,$primary)['rows'];$next[$gallery['page_uid']]['display_variant']='compact';$next[$gallery['page_uid']]['pagination_variant']='compact';
$next[$forum['page_uid']]['active']=1;$next[$forum['page_uid']]['view']='feed';$next[$forum['page_uid']]['navigation']='horizontal';$next[$forum['page_uid']]['card_width']='compact';$next[$forum['page_uid']]['preview_fields']='-';$next[$forum['page_uid']]['grid_columns']='2';$next[$forum['page_uid']]['image_position']='right';$next[$forum['page_uid']]['feed_format']='both';$next[$forum['page_uid']]['feed_size']='17';
cms_site_builder_save($db,['sections'=>$next,'sections_complete'=>'1'],$primary);
generic_check(cms_site_section_page_allowed($db,$forum['page_uid'],'')&&cms_content_entry($db,$entry)!==null&&!cms_content_public_entry($db,['type'=>$forum['type_key']],$entry),'reenable retains identity and private visibility');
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
// Type permission and placement acceptance remain separate after a matrix
// write and after saving the ordinary structure settings.
$applyFeatures(['allow_create'=>'0','accept_entries'=>'1']);
$readConfig=static fn()=>json_decode(cms_site_builder_rows($db,$uid)[$uid]['config_json'],true,32,JSON_THROW_ON_ERROR);
$local=$readConfig();
generic_check($local['accept_entries']===1&&cms_content_submission_definition($db,$local)!==null&&cms_content_submission_model($db,$local)===null,'stored submission definition survives type permission denial');
$ordinary=cms_structure_catalog($db,$primary,'forum',$uid)['selected'];
cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$ordinary]],$primary);
generic_check($readConfig()['accept_entries']===1,'ordinary settings do not reset independent placement preference');
$applyFeatures(['allow_create'=>'1']);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'restored type permission reuses saved placement');
require_once $source.'/system/core/content-management.php';
$delegated=cms_account_create('p0-rule-admin','p0-rule-admin@example.test','fixture-password-rules',true);
$typeKey=$visible['type_key'];
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$typeKey,$delegated]);
$settingsInput=static function() use($db,$typeKey,$delegated): array {
    $m=cms_content_manage_model($db,$delegated,['manage_type'=>$typeKey]);
    return [$typeKey,$m['settings']['revision'],cms_content_rule_values($m['settings'])];
};
$placementInput=static function() use($db,$visible,$delegated): array {
    $m=cms_content_manage_model($db,$delegated,['manage_block'=>(string)$visible['block_id']]);$p=$m['placement'];
    return [$p['id'],$p['revision'],$p['accept_entries']];
};
$saveRules=static fn(array $p)=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_type_rules_inside($db,$delegated,...$p));
$savePlacement=static fn(array $p)=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_placement_inside($db,$delegated,...$p));
$input=$settingsInput();$input[2]['allow_create']=0;$saveRules($input);
generic_check($readConfig()['accept_entries']===1&&cms_content_submission_model($db,$readConfig())===null,'delegated type denial preserves placement');
$input=$settingsInput();$input[2]['allow_create']=1;$saveRules($input);
$stale=$placementInput();$input=$stale;$input[2]=0;$savePlacement($input);
generic_check((int)cms_content_type($db,$typeKey)['allow_create']===1&&$readConfig()['accept_entries']===0,'delegated placement denial preserves type permission');
$input=$placementInput();
foreach([[$forum['block_id'],$input[1],1],$stale,[$input[0],$input[1],2]] as $bad) {
    $before=cms_site_builder_rows($db,$uid)[$uid];
    try {$savePlacement($bad);throw new LogicException('Invalid delegated placement accepted');}
    catch(DomainException|InvalidArgumentException $expected) {generic_check(cms_site_builder_rows($db,$uid)[$uid]===$before,'invalid delegated write is atomic');}
}
$before=cms_site_builder_rows($db,$uid)[$uid];$mixed=$settingsInput();$mixed[2]['accept_entries']=1;
try {$saveRules($mixed);throw new LogicException('Mixed scope accepted');}
catch(InvalidArgumentException $expected) {generic_check(cms_site_builder_rows($db,$uid)[$uid]===$before,'mixed scope changes neither object');}
$input[2]=1;$savePlacement($input);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'delegated placement restored');
// A hidden group keeps its configuration but never becomes an author target.
cms_query($db,'UPDATE core_content_sets SET public=0,revision=revision+1 WHERE set_key=?',[$visible['set_key']]);
generic_check(cms_content_submission_definition($db,$readConfig())!==null&&cms_content_submission_model($db,$readConfig())===null,'hidden group preserves definition but denies submission');
cms_query($db,'UPDATE core_content_sets SET public=1,revision=revision+1 WHERE set_key=?',[$visible['set_key']]);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'restored group uses original definition');
$applyFeatures(['search_index'=>'0','rss'=>'0','json'=>'1']);
$blockId=(int)$visible['block_id'];
generic_check(!in_array($uid,$publicPages(),true)&&cms_site_section_page_allowed($db,$uid,''),'search exclusion preserves the public page');
generic_check(cms_content_feed_model($db,$blockId,'rss','en')===null&&cms_content_feed_model($db,$blockId,'json','en')!==null,'matrix controls the two public feed formats independently');
$applyFeatures(['search_index'=>'auto','rss'=>'1']);
generic_check(in_array($uid,$publicPages(),true)&&cms_content_feed_model($db,$blockId,'rss','en')!==null,'restored search inheritance and RSS reappear');
$visible=cms_site_builder_rows($db)[$uid];
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($visible),'active'=>'0']);
$hidden=cms_site_builder_rows($db)[$uid];
generic_check(!cms_site_section_page_allowed($db,$uid,'')&&(int)$hidden['type_enabled']===1&&cms_content_entry($db,$thirdEntry)!==null,'hide preserves records and type');
try {cms_structure_delete($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($hidden)]);throw new LogicException('Unconfirmed deletion accepted');}
catch(DomainException $expected) {generic_check(true,'confirmation required');}
cms_structure_delete($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($hidden),'confirm'=>'1']);
generic_check(!isset(cms_site_builder_rows($db)[$uid])&&cms_content_entry($db,$thirdEntry)!==null&&cms_content_type($db,$hidden['type_key'])!==null,'delete instance, preserve records');
generic_check(array_intersect_key(cms_site_builder_rows($db),$beforeSections)===$beforeSections,'delete preserves other sections');
$shared=cms_structure_create($db,['preset'=>'forum','title'=>'Shared domain forum','address'=>'https://gallery.example.test/community/forum'],$primary);
$sr=cms_site_builder_rows($db)[$shared];
generic_check($sr['host_origin']===$gallery['host_origin']&&$sr['route_path']==='/community/forum','multiple routes on one domain');
generic_check(cms_site_builder_rows($db)[$gallery['page_uid']]['host_locale']===$gallery['host_locale'],'new nested route does not change domain language');
generic_check(cms_site_section_resolve($db,'/',$gallery['host_origin'])['page_uid']===$gallery['page_uid']&&cms_site_section_resolve($db,'/community/forum',$gallery['host_origin'])['page_uid']===$shared,'root and nested route resolve independently');
try {cms_structure_create($db,['preset'=>'forum','title'=>'Collision','address'=>'https://gallery.example.test/community/forum'],$primary);throw new LogicException('Duplicate address accepted');}
catch(DomainException $expected) {generic_check(true,'duplicate address rejected');}
cms_structure_delete($db,['section_uid'=>$shared,'token'=>cms_function_policy_token($sr),'confirm'=>'1']);
generic_check(cms_site_section_resolve($db,'/',$gallery['host_origin'])['page_uid']===$gallery['page_uid'],'delete nested route preserves domain root');
generic_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'section foreign keys');
$after=cms_site_config();
generic_check(sps_admin_password_verify($password,$after['adminPassword']),'new password hash');
generic_check(strlen($after['salt'])===64 && strlen($after['ticketSalt'])===64 && $after['salt']!==$after['ticketSalt'],'fresh independent salts');
generic_check($after['header']==='Новый &amp; сайт' && $after['adminEmail']==='admin@example.test','configured identity');
generic_check(sps_site_profile_record($root)['origin']==='https://example.test','configured origin');
generic_check((fileperms(cms_db_path())&0077)===0,'credentials mode 0600');
generic_check((fileperms($root.'/data/private')&0077)===0,'private directory 0700');
try {sps_install_site($root,'Second','admin@example.test','https://example.test','different-password');throw new LogicException('reset accepted');}
catch (DomainException $expected) {generic_check(cms_site_config()===$after,'repeat setup rejected');}
generic_check(!file_exists($root.'/data/config/config.dat'),'no separate physical credential file');
generic_check(cms_owner_row()['email']==='admin@example.test','owner in unified accounts');
generic_check(cms_account_authenticate('owner',$password)===null,'owner cannot bypass factor via visitor login');
// Public account catalog uses the same scoped grants across origins.
$actor=cms_account_create('fixture-user','user@example.test','fixture-password-user',true);
$urls=static fn()=>array_column(cms_account_structure_catalog($db,$actor,$primary),'url');
generic_check(in_array('https://gallery.example.test/',$urls(),true)&&!in_array($primary.'/forum',$urls(),true),'account catalog hides assigned-only structure');
cms_transaction($db,static fn(PDO $db)=>cms_access_individual_mode_inside($db,$actor,true));
cms_query($db,'INSERT INTO core_account_individual_scopes(account_id,type_key,permissions) VALUES(?,?,32)',[$actor,$forum['type_key']]);
cms_query($db,'DELETE FROM core_account_individual_scopes WHERE account_id=? AND type_key=?',[$actor,$gallery['type_key']]);
generic_check(in_array($primary.'/forum',$urls(),true)&&!in_array('https://gallery.example.test/',$urls(),true),'individual catalog grant and deny across hosts');
generic_check(cms_content_access_can_read($db,$gallery['type_key'],null),'public visitor policy unchanged');
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=?',[time()+1000,$actor]);
generic_check($urls()===[],'banned account receives no structures');
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=?',[$actor]);
cms_transaction($db,static fn(PDO $db)=>cms_access_individual_mode_inside($db,$actor,false));
generic_check(in_array('https://gallery.example.test/',$urls(),true)&&!in_array($primary.'/forum',$urls(),true),'catalog returns to role policy');
// Owner creates a second route and a secondary instance using the same
// actual definitions. Creating, editing or deleting a placement must not
// change its common material type, group, ACL or stored data.
$original=cms_site_builder_rows($db)[$forum['page_uid']];$source=['source_type'=>$original['type_key'],'source_catalog'=>$original['set_key']];
$typeBefore=cms_content_type($db,$original['type_key']);$setBefore=cms_content_sets($db)[$original['set_key']];
$accessBefore=cms_query($db,'SELECT * FROM core_content_access WHERE type_key=?',[$original['type_key']])->fetch();
$peer=cms_structure_create($db,['preset'=>'forum','title'=>'Reused forum','address'=>'/reused-forum']+$source,$primary);
$pr=cms_site_builder_rows($db)[$peer];
generic_check($pr['type_key']===$original['type_key']&&$pr['set_key']===$original['set_key']&&$pr['block_id']!==$original['block_id']&&$pr['shared_type']==1,'reused source independent route');
generic_check(cms_content_type($db,$original['type_key'])===$typeBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore&&cms_query($db,'SELECT * FROM core_content_access WHERE type_key=?',[$original['type_key']])->fetch()===$accessBefore,'creation does not mutate shared type, catalog or ACL');
generic_check(cms_structure_navigation($db,$original['type_key'])===null,'no arbitrary type context when reused');
$item=cms_site_builder_model($db,$primary)['rows'][$peer];$bad=$item;$bad['visibility']='public';
try {cms_structure_save($db,['section_uid'=>$peer,'sections'=>[$peer=>$bad]],$primary);throw new LogicException('Implicit shared ACL write accepted');}
catch(DomainException $expected) {generic_check(cms_site_builder_rows($db)[$peer]===$pr,'shared ACL write rolled back');}
$item['title']='Reused forum renamed';cms_structure_save($db,['section_uid'=>$peer,'sections'=>[$peer=>$item]],$primary);
generic_check(cms_content_type($db,$original['type_key'])===$typeBefore,'local rename leaves shared type intact');
$second=cms_transaction($db,static fn(PDO $db)=>cms_site_builder_add_instance_inside($db,$peer,'Same source on same route',$source));
generic_check($second['type']===$original['type_key']&&$second['set']===$original['set_key']&&$second['block_id']!==$pr['block_id'],'secondary instance reuses same source');
$beforeCount=(int)$db->query('SELECT count(*) FROM core_pages')->fetchColumn();
try {cms_structure_create($db,['preset'=>'forum','title'=>'Bad source','address'=>'/bad-source','source_type'=>'missing-type'],$primary);throw new LogicException('Missing type accepted');}
catch(DomainException $expected) {generic_check((int)$db->query('SELECT count(*) FROM core_pages')->fetchColumn()===$beforeCount,'failed reused source creation rolled back');}
// Dedicated rebind command uses the same block validator and keeps ACL, route,
// source records and identities. A stale request or invalid source is rejected.
$pr=cms_site_builder_rows($db)[$peer];
$rebind=['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'block_id'=>(int)$pr['block_id'],'revision'=>(int)$pr['block_revision'],'confirm'=>'1','source_type'=>$original['type_key'],'source_catalog'=>$gallery['set_key']];
$aclBefore=cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$pr['block_id']])->fetch();
$reb=cms_structure_rebind_sources($db,$rebind);$afterRebind=cms_site_builder_rows($db)[$peer];
generic_check($reb['revision']===$rebind['revision']+1&&$afterRebind['set_key']===$gallery['set_key']&&$afterRebind['block_id']===$pr['block_id']&&$afterRebind['route_path']===$pr['route_path'],'managed rebind preserves identity and route');
generic_check(cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$pr['block_id']])->fetch()===$aclBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore,'managed rebind preserves ACL and sources');
try {cms_structure_rebind_sources($db,$rebind);throw new LogicException('Stale rebind accepted');} catch(DomainException $expected) {generic_check(true,'stale source request rejected');}
$restore=array_replace($rebind,['token'=>cms_function_policy_token($afterRebind),'revision'=>$reb['revision'],'source_catalog'=>$original['set_key']]);
try {cms_structure_rebind_sources($db,array_replace($restore,['source_catalog'=>'missing-catalog']));throw new LogicException('Missing catalog accepted');} catch(DomainException $expected) {generic_check(cms_site_builder_rows($db)[$peer]===$afterRebind,'invalid source rollback');}
cms_structure_rebind_sources($db,$restore);
// The same operation must work on a secondary instance without modifying
// the primary route, and a no-op must not create another audit event.
$pr=cms_site_builder_rows($db)[$peer];
$secondaryId=(int)$second['block_id'];
$readSecondary=static fn()=>cms_query($db,'SELECT * FROM core_page_blocks WHERE id=?',[$secondaryId])->fetch();
$oldSecondary=$readSecondary();
$eventCount=static fn()=>(int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='placements.sources.changed' AND subject=?",[(string)$secondaryId])->fetchColumn();
$eventBefore=$eventCount();
$secondaryAcl=cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$secondaryId])->fetch();
$command=['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'block_id'=>$secondaryId,
    'revision'=>(int)$oldSecondary['revision'],'confirm'=>'1','source_type'=>$original['type_key'],'source_catalog'=>$gallery['set_key']];
$changed=cms_structure_rebind_sources($db,$command);$newSecondary=$readSecondary();
generic_check($changed['revision']===(int)$oldSecondary['revision']+1&&$newSecondary['id']===$oldSecondary['id']&&
    $newSecondary['position']===$oldSecondary['position']&&$newSecondary['enabled']===$oldSecondary['enabled']&&
    $newSecondary['scope_key']!==$oldSecondary['scope_key'],'secondary rebind preserves identity, order and state');
generic_check(cms_site_builder_rows($db)[$peer]===$pr&&cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$secondaryId])->fetch()===$secondaryAcl,'secondary rebind leaves primary route and local ACL untouched');
generic_check($eventCount()===$eventBefore+1,'secondary rebind records one event');
$noop=array_replace($command,['revision'=>$changed['revision']]);
generic_check(cms_structure_rebind_sources($db,$noop)===$changed&&$readSecondary()===$newSecondary&&$eventCount()===$eventBefore+1,'same source is an audited no-op without another event');
try {cms_structure_rebind_sources($db,$command);throw new LogicException('Stale secondary rebind accepted');}
catch(DomainException $expected) {generic_check($eventCount()===$eventBefore+1&&$readSecondary()===$newSecondary,'stale secondary rebind has no side effects');}
$back=array_replace($noop,['source_catalog'=>$original['set_key']]);
cms_structure_rebind_sources($db,$back);
generic_check($eventCount()===$eventBefore+2&&cms_site_builder_rows($db)[$peer]===$pr,'secondary restore preserves primary route');
$pr=cms_site_builder_rows($db)[$peer];cms_structure_delete($db,['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'confirm'=>'1']);
generic_check(cms_site_builder_rows($db)[$peer]['block_id']===$second['block_id'],'shared-source secondary promoted');
$pr=cms_site_builder_rows($db)[$peer];cms_structure_delete($db,['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'confirm'=>'1']);
generic_check(isset(cms_site_builder_rows($db)[$forum['page_uid']])&&cms_content_type($db,$original['type_key'])===$typeBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore,'deletion preserves shared source and original placement');
echo "PASS: $n clean seed and installation checks.\n";
