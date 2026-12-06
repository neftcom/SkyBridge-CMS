<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/login-policy.php';
if ($status!=='admin'&&cms_owner_row()!==null) {
    if (cms_login_owner_public($Config)) {header('Location: /account.php',true,303);exit;}
    if (!cms_login_owner_entry_allowed('direct',$Config)) {header('Cache-Control: no-store');http_response_code(404);exit;}
}
$act='index';
require DR.'/templates/admin/start.php'; // Guest requests end at the login view.
require_once DR.'/system/core/admin-dashboard.php';
$sections=cms_db_exists()?cms_admin_dashboard_sections(cms_db()):[];
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
    require_once DR.'/system/content-backup.php';
    if (sps_backup_enabled()) register_shutdown_function('sps_backup_dashboard');
}
$dashboardAlerts=[];
if (function_exists('sps_backup_enabled')&&sps_backup_enabled()&&is_file(sps_data_root().'/logs/backup-retry.dat'))
    $dashboardAlerts[]=['dashboard_backup_failed','backup_files','core.php?view=backup_files'];
if (!is_writable(sps_data_root().'/private')||!is_writable(sps_data_root().'/modules'))
    $dashboardAlerts[]=['dashboard_storage_write',null,null];
if ($Config->errorReporting) $dashboardAlerts[]=['dashboard_logging','settings','setting.php'];
$hasDigest=Module::isAdminPage('news-digest');
// Optional owner dashboard fragment belongs to the selected, registered
// theme. The fixed path must be declared in that theme's file contract.
require_once DR.'/system/site-templates.php';
$dashboardThemeLinks=null;
if (sps_site_template_valid($Config->template??'')) {
    $themeRoot=sps_site_template_root($Config->template);
    if (isset(cms_theme_manifest($themeRoot)['files']['admin/dashboard-links.php']))
        $dashboardThemeLinks=cms_theme_file($themeRoot,'admin/dashboard-links.php');
}
require DR.'/templates/admin/dashboard.php';
foreach(System::listModules() as $id)
    if (Module::isIntegrationAdminIndex($id)) require Module::pathRun($id,'integration_admin');
require DR.'/templates/admin/end.php';
