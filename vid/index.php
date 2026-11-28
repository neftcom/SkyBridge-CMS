<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/login-policy.php';
if ($status!=='admin'&&cms_owner_row()!==null) {
    if (cms_login_owner_public($Config)) {header('Location: /account.php',true,303);exit;}
    if (!cms_login_owner_entry_allowed('direct',$Config)) {header('Cache-Control: no-store');http_response_code(404);exit;}
}
$act='index';
require DR.'/templates/admin/start.php'; // Guest requests end at the login view.
require_once DR.'/system/core/site-builder.php';
$sections=cms_db_exists()?cms_site_builder_rows(cms_db()):[];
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
$navigation=[
    'Работа с сайтом'=>[
        [cms_t('content_types'),'core.php?view=content_types'],[cms_t('content_groups'),'core.php?view=content_groups'],
        ['Обращения','module.php?module=contact-inbox'],[cms_t('content_presets'),'core.php?view=blocks'],
        ['Страницы и редактор','pages.php'],['Файлы сайта','files.php']
    ],
    'Обслуживание'=>[
        ['Модули','modules.php'],['Хранилище','core.php?view=file_settings'],
        ['Подключения ИИ','core.php?view=ai_connections'],['Пароль и восстановление','setting.php?act=pass'],
        ['Журнал событий','notifications.php']
    ]
];
?>
<div class="menu_page panel-quick-create" aria-label="Быстрое создание">
<?php foreach($sectionLinks as $link): if($link['active']): ?><a class="button" href="<?=cms_h($link['href'])?>">+ <?=cms_h($link['title'])?></a><?php endif; endforeach; ?>
<a class="button" href="core.php?view=site_builder"><?=cms_h(cms_t('site_builder'))?></a>
<a class="button" href="core.php?view=content_records">+ <?=cms_h(cms_t('content_records'))?></a>
<a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1">+ <?=cms_h(cms_t('pages'))?></a>
</div>
<?php if(Module::isAdminPage('news-digest')): ?><div class="menu_page panel-quick-service">
<a class="button" href="<?=cms_h(sps_admin_module_url('news-digest').'&filter=ready')?>">Подготовленные новости</a>
<a href="<?=cms_h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>">Настройки отбора</a></div><?php endif; ?>
<div class="content">
<?php if(function_exists('sps_backup_enabled')&&sps_backup_enabled()&&is_file(sps_data_root().'/logs/backup-retry.dat')): ?>
<p role="alert">Ежедневная копия не создана. <a href="core.php?view=backup_files">Проверить копии</a></p><?php endif; ?>
<?php if(!is_writable(sps_data_root().'/private')||!is_writable(sps_data_root().'/modules')): ?><p role="alert">Проверьте разрешения записи в хранилище.</p><?php endif; ?>
<?php if($Config->errorReporting): ?><p role="alert">Включено расширенное протоколирование PHP. <a href="setting.php">Настройки</a></p><?php endif; ?>
<div class="panel-groups">
<section><h2><?=cms_h(cms_t('content_records'))?></h2><ul class="panel-list">
<?php foreach($sectionLinks as $link): ?><li><a href="<?=cms_h($link['href'])?>"><?=cms_h($link['title'])?></a><?php if(!$link['active']): ?> · <?=cms_h(cms_t('content_hidden'))?><?php endif; ?></li><?php endforeach; ?>
<?php if(!$sectionLinks): ?><li><a href="core.php?view=site_builder"><?=cms_h(cms_t('site_builder_add'))?></a></li><?php endif; ?>
</ul></section>
<?php foreach($navigation as $heading=>$links): ?><section><h2><?=cms_h($heading)?></h2><ul class="panel-list">
<?php foreach($links as [$label,$href]): ?><li><a href="<?=cms_h($href)?>"><?=cms_h($label)?></a></li><?php endforeach; ?>
</ul></section><?php endforeach; ?>
</div></div>
<?php
foreach(System::listModules() as $id)
    if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
