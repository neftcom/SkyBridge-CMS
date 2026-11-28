<?php
require '../system/global.dat';
require_once DR.'/templates/admin/chrome.php';
require_once DR.'/system/admin-settings.php';
require_once DR.'/system/site-templates.php';
$storageView=sps_panel_storage_view($act,$_GET['view'] ?? null,$_SERVER['REQUEST_METHOD'] ?? 'GET');
$notice='';$noticeError=false;
if ($status==='admin') {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $writes=['addsetting','apply-template','addpass'];
    $views=['index','storage','text-files','backups','factor','ai','theme','pass'];
    if (!in_array($act,array_merge($writes,$views),true)) {http_response_code(404);exit('Раздел настроек не найден.');}
    if ($act==='ai' && isset($_GET['view']) && !in_array($_GET['view'],['connections','prompts'],true)) {http_response_code(404);exit('Раздел ИИ не найден.');}
    if ($act==='storage' && $storageView===null) {http_response_code(404);exit('Раздел хранилища не найден.');}
    $owner=sps_admin_settings_owner($act,$_GET['view'] ?? null,$method);
    if ($owner && !Module::exists($owner[0])) {http_response_code(503);exit('Модуль недоступен. Проверьте комплект файлов.');}
    if ($act==='storage' && $method==='POST' && $storageView!=='upload') {header('Allow: GET, HEAD');http_response_code(405);exit('Действие недоступно.');}
    if ((in_array($act,$writes,true) && $method!=='POST') || (!in_array($method,['GET','HEAD','POST'],true))
        || ($method==='POST' && in_array($act,['index','theme','pass'],true))) {
        http_response_code(405);exit('Действие недоступно.');
    }
    if (in_array($act,$writes,true)) {
        sps_admin_post();
        $view=match($act) {'addpass'=>'pass','apply-template'=>'theme',default=>'index'};
        try {
            if ($act==='addpass') {
                if (!sps_admin_password_verify($_POST['current_password'] ?? null,(string)$Config->adminPassword,(string)$Config->salt))
                    throw new InvalidArgumentException('Текущий пароль не подтвержден.');
                if (!sps_admin_password_valid($_POST['new_cfg_password'] ?? null))
                    throw new InvalidArgumentException('Пароль должен содержать от 1 до 72 байт без нулевых символов.');
                if (isset($_POST['confirm_password']) && $_POST['new_cfg_password']!==$_POST['confirm_password'])
                    throw new InvalidArgumentException('Новые пароли не совпадают.');
                $next=clone $Config;
                $next->adminPassword=password_hash($_POST['new_cfg_password'],PASSWORD_DEFAULT);
                $next->adminRecoveryHash='';
                if (!System::saveConfig($next,sps_admin_credential_revision($Config))) throw new RuntimeException('Настройки изменились. Повторите операцию.');
                $Config=$next;sps_admin_login($Config);
                System::notification('Изменен пароль администратора','g');
                $_SESSION['sps_settings_notice']='Пароль изменен.';
            } else {
                if (!is_string($_POST['settings_revision'] ?? null) || !hash_equals(sps_admin_settings_revision($Config),$_POST['settings_revision']))
                    throw new RuntimeException('Настройки изменились. Откройте форму заново.');
                $next=clone $Config;
                if ($act==='apply-template') {
                    $theme=$_POST['template'] ?? null;
                    if (!sps_site_template_valid($theme)) throw new InvalidArgumentException('Выберите установленный шаблон сайта.');
                    $next->template=$theme;
                } else {
                    $post=$_POST;
                    // A previous form may still submit the global template, but
                    // a layout-specific module is never a global theme.
                    $post['template'] ??=sps_site_template_current($Config->template);
                    $values=sps_admin_settings_validate($post,System::getTimeZones(),'sps_site_template_valid',[Module::class,'isWysiwyg'],[Page::class,'exists']);
                    foreach ($values as $key=>$value) $next->$key=$value;
                }
                if (!System::saveConfig($next)) throw new RuntimeException('Не удалось сохранить настройки. Повторите операцию.');
                System::notification($act==='apply-template'?'Применен шаблон сайта':'Изменены настройки сайта','g');
                $_SESSION['sps_settings_notice']=$act==='apply-template'?'Шаблон применен.':'Настройки сохранены.';
            }
            header('Location: setting.php'.($view==='index'?'':'?act='.$view),true,303);exit;
        } catch (InvalidArgumentException|RuntimeException $e) {
            http_response_code($e instanceof InvalidArgumentException?422:409);
            $notice=$e->getMessage();$noticeError=true;$act=$view;
        }
    }
    if ($notice==='' && isset($_SESSION['sps_settings_notice'])) {
        $notice=(string)$_SESSION['sps_settings_notice'];unset($_SESSION['sps_settings_notice']);
    }
}
require DR.'/templates/admin/start.php';
if ($notice!=='') echo '<p role="'.($noticeError?'alert':'status').'">'.sps_panel_h($notice).'</p>';
switch ($act) {
    case 'storage': require DR.'/vid/include/storage.php';break;
    case 'text-files': require DR.'/vid/include/text-files.php';break;
    case 'backups': require DR.'/vid/include/backups.php';break;
    case 'factor': require DR.'/vid/include/factor.php';break;
    case 'ai': require DR.'/modules/site-editor/settings.php';break;
    case 'theme': require DR.'/vid/include/settings-theme.php';break;
    case 'pass': require DR.'/vid/include/settings-password.php';break;
    default: require DR.'/vid/include/settings-main.php';break;
}
require DR.'/templates/admin/end.php';
