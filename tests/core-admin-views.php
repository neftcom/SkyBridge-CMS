<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/admin-views.php';
require dirname(__DIR__).'/system/core/services.php';
$n=0;
function core_view_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$groups=cms_core_admin_groups();$views=cms_core_admin_views();
core_view_check(count($groups)===9,'nine functional groups');
core_view_check(count($views)===37&&!in_array('content_moderation',$views,true)&&count(array_unique($views))===count($views),'single owner of every view');
foreach($groups as $group=>$items) foreach($items as $view) core_view_check(cms_core_admin_group($view)===$group,'group '.$view);
foreach(['document_import','document_vision','document_prepare','file_settings','file_upload','text_files','backup_files','backups','ai_connections','ai_permissions','ai_prompts','ai_research','diagnostics','theme_editor','theme_manifest','messaging_connections','network_connections','visualizer'] as $view) {
    $s=cms_core_admin_service($view);
    core_view_check(is_array($s)&&str_starts_with($s['file'],'system/core/'),'fixed core controller '.$view);
    core_view_check(in_array('GET',$s['methods'],true)&&in_array('HEAD',$s['methods'],true)&&!in_array('DELETE',$s['methods'],true),'safe methods '.$view);
    core_view_check(in_array('POST',$s['methods'],true)===(!in_array($view,['file_settings','document_prepare'],true)),'write policy '.$view);
}
$expectedServices=['document_import'=>'document-import-admin.php','document_vision'=>'site-editor/document-vision-admin.php','document_prepare'=>'document-prepare-admin.php','file_settings'=>'file_manager/storage-settings.php','file_upload'=>'file_manager/storage-settings.php',
    'text_files'=>'file_manager/text-files.php','backup_files'=>'file_manager/backup-settings.php','backups'=>'file_manager/database-settings.php',
    'ai_connections'=>'site-editor/settings.php','ai_permissions'=>'site-editor/settings.php','ai_prompts'=>'site-editor/settings.php','ai_research'=>'site-editor/research.php','diagnostics'=>'diagnostics/admin.php','theme_editor'=>'site-editor/theme-editor.php','theme_manifest'=>'site-editor/theme-manifest.php','messaging_connections'=>'messaging-connections.php','network_connections'=>'network-connections.php','visualizer'=>'visualizer/admin.php'];
foreach($views as $view) {
    $service=cms_core_admin_service($view);
    core_view_check(isset($expectedServices[$view])?$service['file']==='system/core/'.$expectedServices[$view]:$service===null,'exact dispatch '.$view);
    if ($service!==null) core_view_check(is_file(dirname(__DIR__).'/'.$service['file']),'existing controller '.$view);
}
foreach(['unknown','../system/global.dat','blocks','components','branding','storage','ai'] as $view)
    core_view_check(cms_core_admin_service($view)===null,'no arbitrary include '.$view);
try {cms_core_admin_group('../bad');throw new LogicException('invalid group accepted');}
catch(InvalidArgumentException $expected) {core_view_check(true,'unknown view rejected');}
core_view_check(cms_core_packages()===['file_manager','site-editor','content-blocks','diagnostics'],'fixed components');
foreach(cms_core_packages() as $id) core_view_check(cms_core_package($id),'reserved '.$id);
core_view_check(!cms_core_package('file-manager')&&!cms_core_package('../site-editor')&&!cms_core_package('notes'),'external IDs not reserved');
foreach(['site_builder'=>'core','blocks'=>'display','widgets'=>'display','visualizer'=>'display','content_types'=>'core','content_groups'=>'core','theme_editor'=>'theme_editor','theme_manifest'=>'theme_editor','content_records'=>'publications','document_import'=>'publications','document_vision'=>'publications','document_prepare'=>'publications','editors'=>'applications','accounts'=>'accounts','file_settings'=>'files','backup_files'=>'index','backups'=>'setting','ai_connections'=>'ai','ai_permissions'=>'ai','ai_prompts'=>'ai','ai_research'=>'ai','search'=>'discovery','public_addresses'=>'discovery','feed_catalog'=>'discovery','runtime'=>'setting','diagnostics'=>'setting','messaging_connections'=>'setting','network_connections'=>'setting'] as $view=>$area)
    core_view_check(cms_core_admin_area($view)===$area,'navigation owner '.$view);
$keys=['title','type','filter_text','view','date_field','form_action','component_gap','feed_format','comment_size','extra_field'];
$fields=array_map(static fn($key)=>['key'=>$key,'value'=>'fixture'], $keys);
$g=cms_admin_block_field_groups($fields);
$flat=array_column(array_merge(...array_values($g)),'key');sort($flat);sort($keys);
core_view_check($flat===$keys,'all fields retained once');
core_view_check(array_column($g['content_view'],'key')===['view','date_field'],'new agenda controls in view group');
core_view_check(array_column($g['content_form'],'key')===['form_action','comment_size'],'form and discussion settings');
core_view_check(array_column($g['content_feed_formats'],'key')===['feed_format'],'feeds independent');
foreach(cms_admin_structure_routes() as $id=>[$controller,$view,$scope]) {
    if ($controller===null) continue;
    core_view_check(cms_admin_section_scope('/vid/'.$controller,$view)===$scope,'declared context dispatch '.$id);
}
foreach(['accounts','search','public_addresses','widgets','theme_editor','content_records','document_import','document_vision','document_prepare','../bad'] as $view)
    core_view_check(cms_admin_section_scope('/vid/core.php',$view)===null,'site-only controller rejects section '.$view);
$section=['id'=>str_repeat('a',32),'preset'=>'forum','type_key'=>'forum-a','address'=>'https://example.test/forum-a'];
foreach(cms_admin_structure_routes() as $id=>[$controller,$view,$scope]) {
    if ($controller===null) continue;
    $url=cms_admin_structure_route_url($id,$section);parse_str(parse_url($url,PHP_URL_QUERY),$query);
    core_view_check($query['section_uid']===$section['id']&&($query['view']??null)===$view,'declared link retains identity '.$id);
    if ($scope==='type') core_view_check($query['ctype']===$section['type_key'],'type link retains exact type');
}
try {cms_admin_structure_route_url('../bad',$section);throw new LogicException('unknown scoped controller accepted');}
catch(InvalidArgumentException $expected) {core_view_check(true,'unknown scoped controller rejected');}
echo "PASS: $n core administration and ownership checks.\n";
