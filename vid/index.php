<?php
require '../system/global.dat';
require DR.'/templates/admin/start.php';
if ($_SERVER['REQUEST_METHOD']==='GET') {
    require_once DR.'/system/content-backup.php';
    register_shutdown_function('sps_backup_dashboard');
}
?>
<div class="header"><h1>Панель управления</h1></div>
<div class="menu_page"><a class="button" href="module.php?module=newstape&amp;act=add_block">Добавить новость</a>
<a href="editor.php?new_page=on">Создать страницу</a></div>
<div class="content">
<?php if (is_file(sps_data_root().'/logs/backup-retry.dat')): ?><p role="alert">Ежедневная копия не создана. <a href="setting.php?act=backups">Проверить копии</a></p><?php endif;?>
<?php if (!is_writable(sps_data_root().'/config/config.dat') || !is_writable(sps_data_root().'/modules')): ?><p role="alert">Проверьте права записи PHP в каталоги настроек и материалов.</p><?php endif;?>
<?php if ($Config->errorReporting): ?><p role="alert">Включен вывод ошибок PHP. <a href="setting.php">Настройки сайта</a></p><?php endif;?>
<div class="panel-groups">
<?php foreach (['Материалы','Каналы и сервисы','Устройство сайта'] as $group): ?>
<section><h2><?=sps_panel_h($group)?></h2><ul class="panel-list">
<?php foreach (Module::registry() as $id=>$definition): if ($definition['group']!==$group || !Module::isAdminPage($id)) continue; ?>
<li><a href="module.php?module=<?=rawurlencode($id)?>"><?=sps_panel_h($definition['title'])?></a></li>
<?php endforeach;?></ul></section><?php endforeach;?>
</div>
<p class="panel-footer"><a href="notifications.php">Журнал событий</a><a href="license.php">Сведения о системе</a></p>
</div>
<?php foreach (System::listModules() as $id) if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
