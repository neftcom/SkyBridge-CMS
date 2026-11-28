<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit('Требуется вход в панель управления.');}
$MODULE=$_GET['module'] ?? $_POST['module'] ?? null;
require_once DR.'/system/admin-navigation.php';
if ($_SERVER['REQUEST_METHOD']==='POST') $act=sps_admin_legacy_module_action($MODULE,$act,$_POST);
$permission=Module::adminRequest($MODULE,$act,$_SERVER['REQUEST_METHOD']);
if ($permission!==200) {http_response_code($permission);exit('Раздел или действие недоступны.');}
if ($_SERVER['REQUEST_METHOD']==='POST') sps_admin_post();
if (isset(Module::registry()[$MODULE]['capabilities']['catalogs'])&&in_array($act,['catalogs','save_catalog','delete_catalog','classification','metadata','save_category','delete_category','save_material_field','delete_material_field','save_metadata'],true)) {
    require_once DR.'/modules/publication/catalog-admin.php';
    $catalogResult=cms_catalog_admin_controller($MODULE,$act);
    if ($catalogResult!==null) {
        $module=$MODULE;$vm=$catalogResult['vm'];$error=$catalogResult['error'];
        require DR.'/templates/admin/start.php';
        require DR.'/templates/admin/'.match($catalogResult['view']) {
            'classification'=>'catalog-classification.php','metadata'=>'catalog-metadata.php',default=>'catalogs.php'
        };
        require DR.'/templates/admin/end.php';
    }
    return;
}
require DR.'/templates/admin/start.php';
require_once DR.'/system/admin-content.php';
require_once DR.'/system/editor-drafts.php';
$readLock=$_SERVER['REQUEST_METHOD']==='GET'?sps_admin_content_read($MODULE,$act):null;
$selectedRow=sps_admin_content_write($MODULE,$act);
require Module::pathRun($MODULE,'admin');
if ($_SERVER['REQUEST_METHOD']==='GET' && in_array($MODULE,['newstape','jobs','scientific','events'],true)
    && in_array($act,['add_block','editor'],true)) echo '<script src="/templates/admin/assets/core/site-editor/editor-guard.js" defer></script>'.sps_editor_draft_script($MODULE);
require DR.'/templates/admin/end.php';
