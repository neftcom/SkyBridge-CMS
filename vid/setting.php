<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/templates/admin/chrome.php';
require_once DR.'/system/admin-settings.php';
require_once DR.'/system/site-templates.php';
$notice='';$noticeError=false;
if ($status==='admin') {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $writeViews=['addsetting'=>'index','addaccess'=>'access','apply-template'=>'theme','addpass'=>'pass'];
    $screens=['index'=>'settings-main.php','access'=>'settings-main.php','theme'=>'settings-theme.php','pass'=>'settings-password.php','factor'=>'factor.php'];
    $write=isset($writeViews[$act]);
    if (!$write&&!isset($screens[$act])) {http_response_code(404);exit;}
    if (!in_array($method,['GET','HEAD','POST'],true)||($write&&$method!=='POST')||
        (!$write&&$method==='POST'&&$act!=='factor')) {http_response_code(405);exit;}
    $owner=sps_admin_settings_owner($act,$_GET['view']??null,$method);
    if ($owner&&!Module::exists($owner[0])) {http_response_code(503);exit('Пакет настроек недоступен.');}
    if ($write) {
        sps_admin_post();
        $return=$writeViews[$act];
        try {
            $replacement=clone $Config;
            $credential=null;
            if ($act==='addpass') {
                $password=$_POST['new_cfg_password']??null;
                if (!sps_admin_password_verify($_POST['current_password']??null,(string)$Config->adminPassword,(string)$Config->salt))
                    throw new InvalidArgumentException('Текущий пароль не подтверждён.');
                if (!sps_admin_password_valid($password)) throw new InvalidArgumentException('Пароль должен содержать от 12 до 4096 байт без NUL.');
                if (array_key_exists('confirm_password',$_POST)&&$_POST['confirm_password']!==$password)
                    throw new InvalidArgumentException('Новые пароли не совпадают.');
                $credential=sps_admin_credential_revision($Config);
                $replacement->adminPassword=cms_account_password($password);
                $replacement->adminRecoveryHash='';
                $success='Пароль изменён.';
            } else {
                $stamp=$_POST['settings_revision']??null;
                if (!is_string($stamp)||!hash_equals(sps_admin_settings_revision($Config),$stamp))
                    throw new DomainException('Настройки изменились. Откройте форму повторно.');
                if ($act==='apply-template') {
                    if (!sps_site_template_valid($_POST['template']??null)) throw new InvalidArgumentException('Выберите установленный шаблон.');
                    $replacement->template=$_POST['template'];$success='Шаблон применён.';
                } else {
                    $scope=$return;
                    $input=sps_admin_settings_input($Config,$_POST,$scope);
                    $values=sps_admin_settings_validate($input,System::getTimeZones(),'sps_site_template_valid',[Page::class,'exists']);
                    foreach(sps_admin_settings_scope($scope) as $field) $replacement->$field=$values[$field];
                    $success='Настройки сохранены.';
                }
            }
            if (!System::saveConfig($replacement,$credential)) throw new DomainException('Настройки не сохранены: изменились данные.');
            $Config=$replacement;
            if ($credential!==null) sps_admin_login($Config);
            System::notification($success);
            $_SESSION['sps_settings_notice']=$success;
            header('Location: setting.php'.($return==='index'?'':'?act='.$return),true,303);exit;
        } catch(InvalidArgumentException|RuntimeException|DomainException $failure) {
            http_response_code($failure instanceof InvalidArgumentException?422:409);
            $notice=$failure->getMessage();$noticeError=true;$act=$return;
        }
    }
    if ($notice==='') $notice=(string)($_SESSION['sps_settings_notice']??'');
    unset($_SESSION['sps_settings_notice']);
}
require DR.'/templates/admin/start.php';
if ($notice!=='') echo '<p role="'.($noticeError?'alert':'status').'">'.cms_h($notice).'</p>';
require DR.'/vid/include/'.$screens[$act];
require DR.'/templates/admin/end.php';
