<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
require_once DR.'/system/messaging/connections.php';
$notice='';$error=false;$diagnostic=null;$selected=null;
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        $selected=$_POST['provider']??null;$command=$_POST['act']??null;
        if (!is_string($selected)||!is_string($command)) throw new InvalidArgumentException(cms_t('request_rejected'));
        cms_messaging_provider($selected);
        if ($command==='diagnose_network') $diagnostic=sps_bot_network_diagnose($selected);
        elseif (in_array($command,['save_token','remove_token'],true)) {
            require_once DR.'/system/content-backup.php';
            $guard=sps_backup_lock(false);
            try {
                if ($command==='save_token') cms_messaging_connection_save($selected,$_POST['bot_token']??null);
                else cms_messaging_connection_remove($selected);
            } finally {fclose($guard);}
            $notice=cms_t($command==='save_token'?'messaging_token_saved':'messaging_token_removed');
        } else throw new InvalidArgumentException(cms_t('request_rejected'));
    } catch (DomainException|InvalidArgumentException|RuntimeException $e) {$notice=$e->getMessage();$error=true;http_response_code(409);}
    catch (Throwable $e) {$notice=cms_t('settings_save_failed');$error=true;http_response_code(503);error_log('CMS: messaging connection unavailable');}
}
$h=static fn($value)=>cms_h($value);
?>
<section class="content">
<p><?=$h(cms_t('messaging_connections_help'))?></p>
<p><a href="core.php?view=network_connections"><?=$h(cms_t('network_connections'))?></a></p>
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<?php foreach(['telegram','max'] as $provider):
try {$model=cms_messaging_connection_model($provider);}catch(Throwable $e){echo '<p role="alert">'.$h(cms_t('messaging_token_read_failed')).'</p>';continue;} ?>
<fieldset><legend><?=$h($model['label'])?></legend>
<p><?=$h(cms_t($model['configured']?'messaging_bot_token_set':'messaging_bot_token_unset'))?></p>
<form class="settings-fields" method="post" action="core.php?view=messaging_connections">
<?=sps_admin_csrf_input()?><input type="hidden" name="provider" value="<?=$h($provider)?>">
<label><?=$h(cms_t('messaging_publish_token'))?> <input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="<?=$h(cms_t($model['configured']?'messaging_replacement_only':'messaging_paste_token'))?>"></label>
<button name="act" value="save_token"><?=$h(cms_t('messaging_verify_token'))?></button>
</form>
<?php if($model['configured']): ?>
<form method="post" action="core.php?view=messaging_connections" onsubmit="return confirm(<?=$h(json_encode(cms_t('messaging_remove_token_confirm'),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>)">
<?=sps_admin_csrf_input()?><input type="hidden" name="provider" value="<?=$h($provider)?>"><button name="act" value="remove_token"><?=$h(cms_t('messaging_remove_publish_token'))?></button>
</form>
<?php endif; ?>
<form method="post" action="core.php?view=messaging_connections">
<?=sps_admin_csrf_input()?><input type="hidden" name="provider" value="<?=$h($provider)?>"><button name="act" value="diagnose_network"><?=$h(cms_t('messaging_check_api'))?></button>
</form>
<?php if($selected===$provider&&is_array($diagnostic)): ?>
<p>API: <?=$h(sps_bot_network_host($provider))?></p>
<table><thead><tr><th><?=$h(cms_t('messaging_network_mode'))?></th><th><?=$h(cms_t('messaging_network_result'))?></th></tr></thead><tbody>
<?php foreach($diagnostic as $row): ?><tr><td><?=$h($row['family'])?></td><td><?=$h($row['message'])?></td></tr><?php endforeach; ?>
</tbody></table><p><?=$h(cms_t('messaging_http_help'))?></p>
<?php endif; ?>
<?php if($model['publication_active']): ?><p><a href="<?=$h(sps_admin_module_url($provider,'cfg'))?>"><?=$h(cms_t('messaging_publish_channel'))?></a></p><?php endif; ?>
</fieldset>
<?php endforeach; ?>
<?php require_once __DIR__.'/contact-intake.php'; ?>
<fieldset id="intake-settings"><legend><?=$h(cms_t('delivery'))?></legend>
<?php foreach(cms_intake_provider_ids() as $id):
    $entry=Module::registry()[$id]??[];
    if (!Module::isAdminPage($id)) continue;
    $url=sps_admin_module_settings_url($id)??sps_admin_module_url($id);
?><p><a href="<?=$h($url)?>"><?=$h($entry['title']??$id)?></a></p><?php endforeach; ?>
</fieldset>
</section>
