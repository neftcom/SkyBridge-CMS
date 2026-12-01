<?php
$t=static fn(string $id)=>cms_h(cms_t($id));
?>
<section class="content update-panel" aria-label="<?=$t('mt_update')?>">
<p><?=$t('mt_current')?> <strong><?=cms_h(VERSION)?></strong> · <?=cms_h($build)?> · SQLite <?=$schema?></p>
<?php if($error): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post"><?=sps_admin_csrf_input()?><button name="release" value="check"><?=$t('up_check')?></button></form>
<?php if($offer): ?><h2><?=$t('up_changes')?></h2>
<p><?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?></p><p><?=nl2br(cms_h($offer['changes']))?></p>
<?php if($offer['build']<=$build): ?><p role="status"><?=$t('up_current')?></p>
<?php elseif(!$hasInstall&&$writable): ?><form method="post"><?=sps_admin_csrf_input()?><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>"><button name="release" value="download"><?=$t('up_download')?></button></form>
<?php elseif(!$hasInstall): ?><p role="status"><?=$t('up_storage')?></p><?php endif; endif; ?>
<?php if($wizard): ?><section id="steps"><iframe class="update-frame" title="<?=$t('mt_update')?>" src="/install/?panel=1"></iframe></section>
<?php elseif($hasInstall): ?><p role="alert"><?=$t('up_existing')?></p><?php endif; ?>
<nav class="menu_page"><a class="button" href="/vid/"><?=$t('overview')?></a><a class="button" href="/"><?=$t('site_link')?></a></nav></section>
