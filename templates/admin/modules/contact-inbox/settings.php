<?php if ($view==='cfg'): ?>
<p><a href="core.php?view=messaging_connections"><?=cms_h(cms_t('messaging_connections'))?></a></p>
<form class="settings-fields" method="post" action="<?=cms_h(sps_admin_module_url('contact-inbox','cfg').(($_GET['workspace']??'')==='contacts'?'&workspace=contacts':''))?>"><?=$csrf?><input type="hidden" name="act" value="addcfg"><input type="hidden" name="settings_revision" value="<?=$h($settingsRevision)?>">
<?php foreach ($labels as $key=>$name): ?><fieldset><legend><?=$h($name)?></legend>
<label class="settings-checkbox"><span><input type="checkbox" name="enabled[<?=$key?>]" <?=$cfg[$key]['enabled']?'checked':''?>> <?=cms_h(cms_mt('contact-inbox','use_channel'))?></span></label><div class="settings-grid">
<label><?=cms_h(cms_mt('contact-inbox','recipient'))?> <input name="to[<?=$key?>]" value="<?=$h($cfg[$key]['to']??'')?>" placeholder="<?=$h($hints[$key])?>"></label>
</div></fieldset>
<?php endforeach; ?>
<p><?=cms_h(cms_mt('contact-inbox','delivery_help'))?></p>
<button name="settings"><?=cms_h(cms_mt('contact-inbox','verify_save'))?></button></form>
<?php else: ?>
<form method="post" class="settings-fields" action="<?=cms_h(sps_admin_module_url('contact-inbox','public-contacts'))?>"><?=$csrf?><input type="hidden" name="settings_revision" value="<?=$h($settingsRevision)?>">
<?php foreach(['telegram'=>'Telegram','max'=>'MAX'] as $key=>$name): ?><label><?=$h($name)?><input type="url" name="public_url[<?=$key?>]" value="<?=$h($cfg[$key]['public_url']??'')?>" placeholder="https://<?=$key==='max'?'max.ru':'t.me'?>/…"></label><?php endforeach; ?>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php endif; ?>
