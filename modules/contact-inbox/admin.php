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
        $message=$e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException?$e->getMessage():cms_mt('contact-inbox','handle_failed');
    }
}
[$cfg,$settingsRevision]=sps_contact_settings_snapshot();
$csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
$hints=['mail'=>'contact@example.com','telegram'=>cms_mt('contact-inbox','telegram_hint'),'max'=>cms_mt('contact-inbox','max_hint')];
?>
<div class="content">
<?php if ($message): ?><p role="status"><?=$h($message)?></p><?php endif; ?>
<?php if(in_array($view,['cfg','public-contacts'],true)): require DR.'/templates/admin/components/contact-inbox-settings.php'; ?></div><?php return;endif; ?>
<?php
$files=array_filter(cms_store_glob(sps_contact_dir().'/*.dat') ?: [],static fn($f)=>preg_match('/^[a-f0-9]{32}\.dat$/D',basename($f)));
if (!$files) echo '<p>'.$h(cms_mt('contact-inbox','empty_inbox')).'</p>';
foreach ($files as $file) {
    if (!cms_record_is_file($file)) continue;
    try {$r=sps_contact_read($file,sps_contact_default_email($Config),$revision);}
    catch (Throwable $error) {
        if (cms_record_exists($file) || is_link($file)) echo '<p role="alert">'.$h(sprintf(cms_mt('contact-inbox','read_failed'),basename($file,'.dat'))).'</p>';
        continue;
    }
    $id=$h(basename($file,'.dat'));$hidden=$csrf.'<input type="hidden" name="id" value="'.$id.'">'
        .'<input type="hidden" name="delivery_revision" value="'.$h($revision).'">';
    echo '<section><pre>'.$h($r['body']).'</pre>';
    foreach ($r['targets'] as $key=>$target) {
        $blocked=$target['state']!=='sent'&&!sps_contact_recipient_allowed($cfg,$key,$target['to']);
        echo '<p>'.$h($labels[$key]).' · '.$h($target['to']).' · '.$h($states[$target['state']]).'</p>';
        if ($blocked) echo '<p role="status">'.$h(cms_mt('contact-inbox','recipient_revoked')).'</p>';
        if ($target['state']==='sending') echo '<form method="post">'.$hidden.'<input type="hidden" name="channel" value="'.$h($key).'">
            <p>'.$h(sprintf(cms_mt('contact-inbox','reconcile_part'),1+$target['next'])).'</p>
            <button name="action" value="found">'.$h(cms_mt('contact-inbox','received')).'</button> <button name="action" value="missing">'.$h(cms_mt('contact-inbox','resend_missing')).'</button></form>';
    }
    echo '<form method="post">'.$hidden.'<button name="action" value="retry">'.$h(cms_mt('contact-inbox','retry_undelivered')).'</button> <button name="handled" value="'.$id.'">'.$h(cms_mt('contact-inbox','delete_handled')).'</button></form></section>';
}
echo '</div>';
