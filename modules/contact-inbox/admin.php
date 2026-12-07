<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once __DIR__.'/delivery.php';
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$labels=['mail'=>cms_mt('contact-inbox','mail'),'max'=>'MAX','telegram'=>'Telegram'];
$states=['ready'=>cms_mt('contact-inbox','waiting'),'sent'=>cms_mt('contact-inbox','delivered'),'failed'=>cms_mt('contact-inbox','rejected'),'sending'=>cms_mt('contact-inbox','reconcile')];
$message='';$view=sps_admin_view_for_action($act);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        if ($act==='addcfg' && isset($_POST['settings'])) {
            sps_contact_configure($_POST,sps_contact_default_email($Config));
            $message=cms_mt('contact-inbox','delivery_saved');
        } elseif ($act==='public-contacts') {
            sps_contact_save_public_links($_POST['public_url']??null,sps_contact_settings_revision_input($_POST['settings_revision']??null));
            $message=cms_t('saved');
        } elseif ($act==='index') {
            $action=isset($_POST['handled'])?'handled':($_POST['action'] ?? '');
            $done=sps_contact_process($_POST['handled'] ?? $_POST['id'] ?? '',sps_contact_default_email($Config),$action,$_POST['channel'] ?? '',
                'sps_contact_send',$_POST['delivery_revision'] ?? '');
            $message=$action==='handled'?cms_mt('contact-inbox','handled'):($done?cms_mt('contact-inbox','all_delivered'):cms_mt('contact-inbox','delivery_updated'));
        }
    } catch (Throwable $e) {
        if ($e instanceof DomainException) http_response_code(409);
        // Keep user-facing validation local; never print database paths,
        // provider responses or raw transport/storage exceptions.
        $message=($e instanceof InvalidArgumentException||$e instanceof DomainException)?$e->getMessage():cms_mt('contact-inbox','handle_failed');
        error_log('CMS: contact inbox action unavailable: '.get_class($e));
    }
}
$cfg=[];$settingsRevision=0;
$csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
$hints=['mail'=>'contact@example.com','telegram'=>cms_mt('contact-inbox','telegram_hint'),'max'=>cms_mt('contact-inbox','max_hint')];
$page=['items'=>[],'total'=>0,'number'=>1,'pages'=>1];
$base=sps_admin_module_url('contact-inbox','index');
if(($_GET['workspace']??'')==='contacts') $base.='&workspace=contacts';
if(in_array($view,['cfg','public-contacts'],true)) {
    [$cfg,$settingsRevision]=sps_contact_settings_snapshot();
} else {
    $number=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    // All bodies and CAS tokens on this page refer to one read snapshot.
    [$cfg,$page]=cms_transaction(cms_db(),static fn(PDO $db)=>[sps_contact_settings(),sps_contact_queue_page($db,$number)]);
}
require DR.'/templates/admin/modules/contact-inbox/panel.php';
