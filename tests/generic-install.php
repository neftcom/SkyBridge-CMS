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
$packages=['ai-chat','avatars','contact-inbox','feeds','geometry-consumer-fixture','max','news-digest','payments','site-diagnostics','sitemap','telegram','text-library'];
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
$expectedRoutes=['index',...array_column($setup['module_pages'],'slug'),...array_column($sections,'slug')];
sort($expectedRoutes,SORT_STRING);
generic_check($db->query('SELECT slug FROM core_pages ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN)===$expectedRoutes,'Selected empty sections, library and home');
foreach (['core_content_entries','core_content_values','core_content_links','core_content_choice_values','core_content_choice_options','core_content_members',
          'core_content_value_translations','core_content_pages'] as $table)
    generic_check((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()===0,'no seeded business records: '.$table);
generic_check((int)$db->query("SELECT count(*) FROM core_content_translations t WHERE NOT EXISTS(SELECT 1 FROM core_pages p WHERE p.uid=t.subject) OR t.revision<>1 OR t.title='' OR t.locale='de'")->fetchColumn()===0,'only localized initial pages, no seeded material translations');
generic_check((int)$db->query("SELECT count(*) FROM core_content_translations WHERE subject=(SELECT uid FROM core_pages WHERE slug='index')")->fetchColumn()===count(CMS_LOCALE_IDS)-1,'initial home localized');
generic_check((int)$db->query("SELECT count(*) FROM core_history_snapshots h WHERE h.kind NOT IN ('page','placement','translation') OR (h.kind='page' AND NOT EXISTS(SELECT 1 FROM core_pages p WHERE p.uid=h.subject))")->fetchColumn()===0,'only initial revisions of pages, placements and translations');
$expectedHistory=[];foreach(cms_query($db,'SELECT subject,locale FROM core_content_translations') as $tr) $expectedHistory[]=cms_history_translation_subject($tr['subject'],$tr['locale']);
foreach(cms_query($db,"SELECT subject FROM core_history_snapshots WHERE kind='translation'") as $tr) generic_check(in_array($tr['subject'],$expectedHistory,true),'translation history belongs to seeded page');
generic_check((int)$db->query('SELECT count(*) FROM core_content_sets')->fetchColumn()===3,'only explicitly selected section catalogs');
generic_check((int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()===1,'only installed owner account');
generic_check((int)$db->query('SELECT count(*) FROM core_page_blocks')->fetchColumn()===count($sections)+count($setup['module_pages']),'Selected sections and module placements');
generic_check((int)$db->query('SELECT count(*) FROM core_navigation_links')->fetchColumn()===count($expectedRoutes),'Generated navigation for selected pages');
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
require __DIR__.'/generic-install-instances.php';
require __DIR__.'/generic-install-access.php';
require __DIR__.'/generic-install-routes.php';
