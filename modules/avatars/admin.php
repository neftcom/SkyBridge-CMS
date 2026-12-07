<?php
// SPDX-License-Identifier: MIT
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('avatars')) {http_response_code(403);return;}
require_once __DIR__.'/model.php';
require_once DR.'/system/core/account-avatar.php';
$url=sps_admin_module_url('avatars');$notice='';$error=false;
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        require_once DR.'/system/content-backup.php';
        $lock=sps_backup_lock(false);
        try {cms_avatars_settings_save($_POST['mode']??null,$_POST['revision']??null);}
        finally {fclose($lock);}
        header('Location: '.$url.(str_contains($url,'?')?'&':'?').'saved=1',true,303);exit;
    } catch (DomainException|InvalidArgumentException $e) {$notice=$e->getMessage();$error=true;http_response_code(409);}
    catch (Throwable $e) {$notice=cms_t('settings_save_failed');$error=true;http_response_code(503);error_log('CMS: avatar settings write failed');}
}
try {$settings=cms_avatars_settings();} catch (Throwable $e) {http_response_code(503);echo '<p role="alert">'.cms_h(cms_t('unavailable')).'</p>';return;}
if (!$error&&($_GET['saved']??null)==='1') $notice=cms_t('settings_saved_notice');
$t=static fn(string $key): string=>cms_h(cms_mt('avatars',$key));
?>
<section class="content">
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=cms_h($notice)?></p><?php endif; ?>
<p><?=$t('help')?></p>
<form method="post" action="<?=cms_h($url)?>" class="core-field-form">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="index"><input type="hidden" name="revision" value="<?=$settings['revision']?>">
<label><?=$t('mode')?><select name="mode" required><?php foreach(cms_avatars_modes() as $mode): ?><option value="<?=$mode?>" <?=$settings['mode']===$mode?'selected':''?>><?=$t('mode_'.$mode)?></option><?php endforeach; ?></select></label>
<button type="submit"><?=cms_h(cms_t('save'))?></button>
</form>
<h2><?=$t('preview')?></h2>
<p><?=$t('fallback')?></p>
<div class="admin-avatar-grid"><figure><span class="admin-avatar-sample"><?=cms_account_avatar_neutral()?></span><figcaption><?=$t('mode_neutral')?></figcaption></figure></div>
<?php foreach(cms_avatars_collections() as $mode=>$items): ?>
<h3><?=$t('mode_'.$mode)?></h3>
<?php if($mode==='planet'): ?><p><?=$t('planet_help')?></p><?php endif; ?>
<div class="admin-avatar-grid">
<?php foreach($items as $key=>$label): $svg=cms_avatars_svg((string)$key)??cms_account_avatar_neutral(); ?>
<figure><span class="admin-avatar-sample"><?=$svg?></span><span class="admin-avatar-small"><?=$svg?></span><figcaption><?=$mode==='decade'?cms_h($label):$t($label)?></figcaption></figure>
<?php endforeach; ?>
</div>
<?php endforeach; ?>
</section>
