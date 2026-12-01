<?php
$t=static fn(string $id)=>cms_h(cms_t($id));
?>
<section class="content update-panel" aria-label="<?=$t('mt_update')?>">
<dl class="update-installed">
<div><dt><?=$t('mt_current')?></dt><dd>SkyBridge CMS <?=cms_h(VERSION)?></dd></div>
<div><dt><?=$t('dash_build')?></dt><dd><?=cms_h($build)?></dd></div>
<div><dt><?=$t('module_db_schema')?></dt><dd>SQLite <?=$schema?></dd></div>
</dl>
<?php if($error): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post"><?=sps_admin_csrf_input()?><button name="release" value="check"><?=$t('up_check')?></button></form>
<?php if($offer&&$offer['build']<$build): ?><p role="status"><?=$t('up_channel_behind')?> (<?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?>)</p>
<?php elseif($offer): ?><h2><?=$t('up_changes')?></h2>
<p><?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?></p><p><?=nl2br(cms_h($offer['changes']))?></p>
<?php if($offer['build']===$build): ?><p role="status"><?=$t('up_current')?></p>
<?php elseif(!$hasInstall&&$writable): ?><form method="post"><?=sps_admin_csrf_input()?><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>"><button name="release" value="download"><?=$t('up_download')?></button></form>
<?php elseif(!$hasInstall): ?><p role="status"><?=$t('up_storage')?></p><?php endif; endif; ?>
<?php if(!empty($cleanupPending)): ?><form method="post"><?=sps_admin_csrf_input()?><button name="release" value="cleanup"><?=$t('up_clean_folder')?></button></form><?php endif; ?>
<?php if($wizard): ?><section id="steps"><iframe class="update-frame" title="<?=$t('mt_update')?>" src="/install/?panel=1"></iframe></section>
<?php elseif($hasInstall): ?><p role="alert"><?=$t('up_existing')?></p><?php endif; ?>
<nav class="menu_page"><a class="button" href="/vid/"><?=$t('overview')?></a><a class="button" href="/"><?=$t('site_link')?></a></nav></section>
