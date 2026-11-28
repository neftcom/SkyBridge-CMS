<?php
require '../system/global.dat';
require DR.'/templates/admin/start.php';
require_once DR.'/system/core/site-builder.php';
$sections=cms_db_exists()?cms_site_builder_rows(cms_db()):[];
if ($_SERVER['REQUEST_METHOD']==='GET') {
    require_once DR.'/system/content-backup.php';
    if (sps_backup_enabled()) register_shutdown_function('sps_backup_dashboard');
}
?>
<div class="menu_page panel-quick-create" aria-label="Быстрое создание">
<?php foreach($sections as $section): if(!$section['published']||!$section['enabled']||!$section['type_enabled']) continue; ?>
<a class="button" href="<?=cms_h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$section['type_key'],'cset'=>$section['set_key']]))?>">+ <?=cms_h(html_entity_decode($section['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a>
<?php endforeach; ?>

<a class="button" href="core.php?view=site_builder"><?=cms_h(cms_t('site_builder'))?></a>
<a class="button" href="core.php?view=content_records">+ <?=cms_h(cms_t('content_records'))?></a>
<a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1">+ <?=cms_h(cms_t('pages'))?></a>
</div>
<div class="menu_page panel-quick-service">
<?php if (Module::isAdminPage('news-digest')): ?>
<a class="button" href="<?=sps_panel_h(sps_admin_module_url('news-digest').'&filter=ready')?>">Сформированные ИИ новости</a>
<a href="<?=sps_panel_h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>">Настройки отбора и сортировки</a>
<?php endif; ?></div>
<div class="content">
<?php if (function_exists('sps_backup_enabled') && sps_backup_enabled() && is_file(sps_data_root().'/logs/backup-retry.dat')): ?><p role="alert">Ежедневная копия не создана. <a href="core.php?view=backup_files">Проверить копии</a></p><?php endif;?>
<?php if (!is_writable(sps_data_root().'/private') || !is_writable(sps_data_root().'/modules')): ?><p role="alert">Проверьте права записи PHP в каталоги настроек и материалов.</p><?php endif;?>
<?php if ($Config->errorReporting): ?><p role="alert">Включен вывод ошибок PHP. <a href="setting.php">Настройки сайта</a></p><?php endif;?>
<div class="panel-groups">
<section><h2><?=cms_h(cms_t('content_records'))?></h2><ul class="panel-list">
<?php foreach($sections as $section): ?><li><a href="<?=cms_h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$section['type_key'],'cset'=>$section['set_key']]))?>"><?=cms_h(html_entity_decode($section['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a><?php if(!$section['published']||!$section['enabled']||!$section['type_enabled']): ?> · <?=cms_h(cms_t('content_hidden'))?><?php endif; ?></li><?php endforeach; ?>
<?php if(!$sections): ?><li><a href="core.php?view=site_builder"><?=cms_h(cms_t('site_builder_add'))?></a></li><?php endif; ?>
</ul></section>
<section><h2>Работа с сайтом</h2><ul class="panel-list">
<li><a href="core.php?view=content_types"><?=cms_h(cms_t('content_types'))?></a></li>
<li><a href="core.php?view=content_groups"><?=cms_h(cms_t('content_groups'))?></a></li>
<li><a href="module.php?module=contact-inbox">Обращения</a></li>
<li><a href="core.php?view=blocks"><?=cms_h(cms_t('content_presets'))?></a></li>
<li><a href="pages.php">Страницы и редактор</a></li>
<li><a href="files.php">Файлы сайта</a></li>
</ul></section>
<section><h2>Обслуживание</h2><ul class="panel-list">
<li><a href="modules.php">Состояние модулей</a></li>
<li><a href="core.php?view=file_settings">Хранилище</a></li>
<li><a href="core.php?view=ai_connections">Подключение ИИ</a></li>
<li><a href="setting.php?act=pass">Пароль и восстановление</a></li>
<li><a href="notifications.php">Журнал событий</a></li>
</ul></section>
</div></div>
<?php foreach (System::listModules() as $id) if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
