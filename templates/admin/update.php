<?php
$t=static fn(string $id)=>cms_h(cms_t($id));
$agentRegistered=$agentRegistered??false;$agentVerified=$agentVerified??false;$agentStatus=$agentStatus??null;
$agentBusy=$agentRegistered&&!empty($agentStatus['busy']);
?>
<section class="content update-panel" aria-label="<?=$t('mt_update')?>">
<dl class="update-installed">
<div><dt><?=$t('mt_current')?></dt><dd>SkyBridge CMS <?=cms_h(VERSION)?></dd></div>
<div><dt><?=$t('dash_build')?></dt><dd><?=cms_h($build)?></dd></div>
<div><dt><?=$t('module_db_schema')?></dt><dd>SQLite <?=$schema?></dd></div>
</dl>
<?php if($agentRegistered): ?>
<section aria-label="<?=$t('up_agent')?>" data-update-agent data-phase="<?=cms_h($agentStatus['phase'])?>" data-wait="<?=$t('up_agent_wait')?>">
<h2><?=$t('up_agent')?></h2><p role="status" data-agent-message><?=$t($agentStatus['label'])?><?=!empty($agentStatus['build'])?' · '.cms_h($agentStatus['build']):''?></p>
<p><?=$t('up_agent_signed')?></p><a class="button" href="/vid/update.php"><?=$t('mt_refresh')?></a>
</section><script src="/templates/admin/assets/update-agent.js" defer></script>
<?php endif; ?>
<?php if($error): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><button name="release" value="check"<?=($agentBusy||($agentRegistered&&in_array($agentStatus['phase'],['offline','recovery_required'],true)))?' disabled':''?>><?=$t('up_check')?></button></form>
<?php if($offer&&$offer['build']<$build): ?>
<p role="status"><?=$t('up_channel_behind')?> (<?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?>)</p>
<?php elseif($offer): ?>
<h2><?=$t('up_changes')?></h2>
<p><?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?> · <?=cms_h(number_format($offer['bytes']/1048576,2,'.',' '))?> MiB</p><p><?=nl2br(cms_h($offer['changes']))?></p>
<?php if($offer['build']===$build): ?>
<p role="status"><?=$t('up_current')?></p>
<?php else: ?>
<p role="status"><?=$t('up_available')?></p>
<?php if($agentRegistered): ?>
<?php if($agentVerified&&!$agentBusy&&!in_array($agentStatus['phase'],['offline','recovery_required'],true)): ?>
<form method="post" action="/vid/update.php" data-agent-apply><?=sps_admin_csrf_input()?>
<input type="hidden" name="build" value="<?=cms_h($offer['build'])?>"><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>">
<p><?=$t('mt_backup')?></p><label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="release" value="apply_agent"><?=$t('mt_apply')?></button></form>
<?php endif; ?>
<?php else: ?>
<?php if(!$writable): ?><p><?=$t('up_host_install')?></p><?php endif; ?>
<?php if(!$hasInstall&&$writable): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>"><button name="release" value="download"><?=$t('up_download')?></button></form>
<?php elseif(!$writable): ?>
<a class="button" href="<?=cms_h(SPS_RELEASE_SOURCE.rawurlencode($offer['file']))?>"><?=$t('up_device_zip')?></a>
<?php endif; endif; endif; endif; ?>
<?php if(!$agentRegistered): ?>
<?php if($cleared): ?><p role="status"><?=$t('up_folder_cleared')?></p><?php endif; ?>
<?php if($cleanup&&$cleanup['kind']!=='host'): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><input type="hidden" name="package" value="<?=cms_h($cleanup['token'])?>"><button name="release" value="cleanup"><?=$t('up_clean_folder')?></button></form>
<?php endif; ?>
<?php if($cleanup&&$cleanup['kind']==='host'): ?><p role="status"><?=$t('up_cleanup_host')?></p><?php endif; ?>
<?php if($wizard&&!$completed): ?>
<section id="steps">
<h2><?=$t('up_install_folder')?></h2>
<?php if($offer&&$offer['build']>$build): ?><p><?=$t('up_folder_occupied')?></p><?php endif; ?>
<?php if($showSteps): ?>
<iframe class="update-frame" title="<?=$t('up_install_folder')?>" src="/install/?panel=1"></iframe>
<?php else: ?>
<a class="button" href="/vid/update.php?steps=1#steps"><?=$t('up_folder_open')?></a>
<?php endif; ?>
</section>
<?php elseif($hasInstall&&!$wizard): ?><p role="alert"><?=$t('up_existing')?></p><?php endif; ?>
<?php endif; ?>
<nav class="menu_page"><a class="button" href="/vid/"><?=$t('overview')?></a><a class="button" href="/"><?=$t('site_link')?></a></nav></section>
