<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/login-policy.php';
if ($status!=='admin'&&cms_owner_row()!==null) {
    if (cms_login_owner_public($Config)) {header('Location: /account.php',true,303);exit;}
    if (!cms_login_owner_entry_allowed('direct',$Config)) {header('Cache-Control: no-store');http_response_code(404);exit;}
}
$act='index';
require DR.'/templates/admin/start.php'; // Guest requests end at the login view.
$sections=cms_db_exists()?cms_db()->query('SELECT s.type_key,s.set_key,p.title,p.published,b.enabled,t.enabled AS type_enabled
    FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id
    JOIN core_content_types t ON t.type_key=s.type_key ORDER BY p.position,p.uid'):[];
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
    require_once DR.'/system/content-backup.php';
    if (sps_backup_enabled()) register_shutdown_function('sps_backup_dashboard');
}
$sectionLinks=[];
foreach($sections as $section) $sectionLinks[]=[
    'href'=>'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$section['type_key'],'cset'=>$section['set_key']]),
    'title'=>html_entity_decode($section['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
    'active'=>(bool)($section['published']&&$section['enabled']&&$section['type_enabled'])
];
// Use the same functional destinations as the sidebar; no second menu registry.
$navigation=sps_panel_links();unset($navigation['index']);
?>
<div class="menu_page panel-quick-create" aria-label="<?=cms_h(cms_t('content_new_entry'))?>">
<?php foreach($sectionLinks as $link): if($link['active']): ?><a class="button" href="<?=cms_h($link['href'].'&new_entry=1')?>">+ <?=cms_h($link['title'])?></a><?php endif; endforeach; ?>
<a class="button" href="core.php?view=site_builder"><?=cms_h(cms_t('j0172'))?></a>
<a class="button" href="core.php?view=content_records&amp;new_entry=1">+ <?=cms_h(cms_t('j0215'))?></a>
<a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1">+ <?=cms_h(cms_t('j0404'))?></a>
</div>
<?php if(Module::isAdminPage('news-digest')): ?><div class="menu_page panel-quick-service">
<a class="button" href="<?=cms_h(sps_admin_module_url('news-digest').'&filter=ready')?>"><?=cms_h(cms_t('dashboard_ready_news'))?></a>
<a href="<?=cms_h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>"><?=cms_h(cms_t('admin_selection'))?></a></div><?php endif; ?>
<div class="content">
<?php if(function_exists('sps_backup_enabled')&&sps_backup_enabled()&&is_file(sps_data_root().'/logs/backup-retry.dat')): ?>
<p role="alert"><?=cms_h(cms_t('dashboard_backup_failed'))?> <a href="core.php?view=backup_files"><?=cms_h(cms_t('backup_files'))?></a></p><?php endif; ?>
<?php if(!is_writable(sps_data_root().'/private')||!is_writable(sps_data_root().'/modules')): ?><p role="alert"><?=cms_h(cms_t('dashboard_storage_write'))?></p><?php endif; ?>
<?php if($Config->errorReporting): ?><p role="alert"><?=cms_h(cms_t('dashboard_logging'))?> <a href="setting.php"><?=cms_h(cms_t('settings'))?></a></p><?php endif; ?>
<div class="panel-groups">
<section><h2><?=cms_h(cms_t('j0215'))?></h2><ul class="panel-list">
<?php foreach($sectionLinks as $link): ?><li><a href="<?=cms_h($link['href'])?>"><?=cms_h($link['title'])?></a><?php if(!$link['active']): ?> · <?=cms_h(cms_t('j0261'))?><?php endif; ?></li><?php endforeach; ?>
<?php if(!$sectionLinks): ?><li><a href="core.php?view=site_builder"><?=cms_h(cms_t('j0176'))?></a></li><?php endif; ?>
</ul></section>
<?php foreach($navigation as $area=>[$label,$href,$icon]): ?><section><h2><a href="<?=cms_h($href)?>"><?=cms_h($label)?></a></h2><ul class="panel-list">
<?php foreach(sps_panel_area_tabs($area) as [$tab,$url]): ?><li><a href="<?=cms_h($url)?>"><?=cms_h($tab)?></a></li><?php endforeach; ?>
</ul></section><?php endforeach; ?>
</div></div>
<?php
foreach(System::listModules() as $id)
    if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
