<?php
require '../system/global.dat';
require DR.'/templates/admin/start.php';
if ($_SERVER['REQUEST_METHOD']==='GET') {
    require_once DR.'/system/content-backup.php';
    register_shutdown_function('sps_backup_dashboard');
}
?>
<div class="menu_page"><a class="button" href="module.php?module=newstape&amp;act=add_block">Добавить новость</a>
<a href="editor.php?new_page=on">Создать страницу</a>
<?php if (Module::isAdminPage('news-digest')): ?>
<a class="button" href="<?=sps_panel_h(sps_admin_module_url('news-digest').'&filter=ready')?>">Сформированные ИИ новости</a>
<a href="<?=sps_panel_h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>">Настройки отбора и сортировки</a>
<?php endif; ?></div>
<div class="content">
<?php if (is_file(sps_data_root().'/logs/backup-retry.dat')): ?><p role="alert">Ежедневная копия не создана. <a href="setting.php?act=backups">Проверить копии</a></p><?php endif;?>
<?php if (!is_writable(sps_data_root().'/config/config.dat') || !is_writable(sps_data_root().'/modules')): ?><p role="alert">Проверьте права записи PHP в каталоги настроек и материалов.</p><?php endif;?>
<?php if ($Config->errorReporting): ?><p role="alert">Включен вывод ошибок PHP. <a href="setting.php">Настройки сайта</a></p><?php endif;?>
<div class="panel-groups">
<section><h2>Публикации</h2><ul class="panel-list">
<?php foreach (['news-digest','jobs','scientific','events'] as $id): if (!Module::isAdminPage($id)) continue; ?>
<li><a href="<?=sps_panel_h(sps_admin_module_url($id))?>"><?=sps_panel_h(Module::registry()[$id]['title'])?></a></li>
<?php endforeach;?></ul></section>
<section><h2>Работа с сайтом</h2><ul class="panel-list">
<li><a href="module.php?module=documents">Материалы сайта</a></li>
<li><a href="module.php?module=contact-inbox">Обращения</a></li>
<li><a href="module.php?module=publication">Выбор материалов для витрины</a></li>
</ul></section>
<section><h2>Обслуживание</h2><ul class="panel-list">
<li><a href="modules.php">Состояние модулей</a></li>
<li><a href="setting.php?act=storage">Хранилище</a></li>
</ul></section>
</div></div>
<?php foreach (System::listModules() as $id) if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
