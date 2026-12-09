<?php
$t=static fn(string $id)=>cms_h(cms_t($id));
$agentRegistered=$agentRegistered??false;$agentVerified=$agentVerified??false;$agentStatus=$agentStatus??null;
$agentBusy=$agentRegistered&&!empty($agentStatus['busy']);
$candidate=$candidate??null;$candidateError=$candidateError??false;$folderPin=$folderPin??null;
?>
<section class="content update-panel" aria-label="<?=$t('mt_update')?>">
<dl class="update-installed">
<div><dt><?=$t('module_db_schema')?></dt><dd>SQLite <?=$schema?></dd></div>
</dl>
<?php if($agentRegistered): ?>
<section aria-label="<?=$t('up_agent')?>" data-update-agent data-phase="<?=cms_h($agentStatus['phase'])?>" data-wait="<?=$t('up_agent_wait')?>">
<h2><?=$t('up_agent')?></h2><p role="status" data-agent-message><?=$t($agentStatus['label'])?><?=!empty($agentStatus['build'])?' · '.cms_h($agentStatus['build']):''?></p>
<p><?=$t('up_agent_signed')?></p><a class="button" href="/vid/update.php"><?=$t('mt_refresh')?></a>
</section><script src="/templates/admin/assets/update-agent.js?v=2" defer></script>
<?php endif; ?>
<?php if($error): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><button name="release" value="check"<?=($agentBusy||($agentRegistered&&in_array($agentStatus['phase'],['offline','recovery_required'],true)))?' disabled':''?>><?=$t('up_check')?></button></form>
<?php if($offer&&cms_build_compare($offer['build'],$build)<0): ?>
<p role="status"><?=$t('up_channel_behind')?> (<?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?>)</p>
<?php elseif($offer): ?>
<h2><?=$t('up_changes')?></h2>
<p><?=cms_h($offer['version'])?> · <?=cms_h($offer['build'])?> · <?=cms_h(number_format($offer['bytes']/1048576,2,'.',' '))?> MiB</p><p><?=nl2br(cms_h($offer['changes']))?></p>
<?php $transition=$offer['transition']??null;
$transitionCompatible=sps_release_transition_compatible($offer,$build,$schema); ?>
<?php if($agentVerified&&$agentRegistered): ?>
<p data-update-kind="<?=cms_h($transition['kind']??'legacy')?>"><?=$t(match($transition['kind']??null) {
    'file-patch'=>'up_kind_file_patch','database-update'=>'up_kind_database_update',default=>'up_kind_legacy'
})?><?php if($transition!==null): ?> · <?=$t('module_db_schema')?> <?php if($transition['kind']==='database-update'): ?><?=cms_h($transition['base_schema'])?> → <?php endif; ?><?=cms_h($transition['schema'])?><?php endif; ?><?php if(($transition['kind']??null)==='file-patch'): ?> · <?=cms_h($transition['base_build'])?> → <?=cms_h($offer['build'])?><?php endif; ?></p>
<?php endif; ?>
<?php if(cms_build_compare($offer['build'],$build)===0): ?>
<p role="status"><?=$t('up_current')?></p>
<?php else: ?>
<p role="status"><?=$t('up_available')?></p>
<?php if($agentRegistered): ?>
<?php if($agentVerified&&!$transitionCompatible): ?><p role="alert"><?=$t(($transition['kind']??null)==='file-patch'?'up_patch_incompatible':'up_agent_rejected')?></p><?php endif; ?>
<?php if($agentVerified&&$transitionCompatible&&!$agentBusy&&!in_array($agentStatus['phase'],['offline','recovery_required'],true)): ?>
<form method="post" action="/vid/update.php" data-agent-apply><?=sps_admin_csrf_input()?>
<input type="hidden" name="build" value="<?=cms_h($offer['build'])?>"><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>">
<p><?=$t('mt_backup')?></p><label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="release" value="apply_agent"><?=$t('mt_apply')?></button></form>
<?php endif; ?>
<?php else: ?>
<?php if($transition!==null): ?><p role="alert"><?=$t('up_typed_requires_agent')?></p>
<?php else: ?>
<?php if(!$writable): ?><p><?=$t('up_host_install')?></p><?php endif; ?>
<?php if(!$hasInstall&&$writable): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><input type="hidden" name="sha" value="<?=cms_h($offer['sha256'])?>"><button name="release" value="download"><?=$t('up_download')?></button></form>
<?php elseif(!$writable): ?>
<a class="button" href="<?=cms_h(SPS_RELEASE_SOURCE.rawurlencode($offer['file']))?>"><?=$t('up_device_zip')?></a>
<?php endif; endif; endif; endif; endif; ?>
<section class="core-field-form" aria-label="<?=$t('up_candidate') ?>">
<h2><?=$t('up_candidate')?></h2>
<p><?=$t('up_candidate_help')?></p>
<?php if(!empty($candidateHostEnabled)&&!$agentRegistered): require __DIR__.'/components/candidate-host.php'; endif; ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><button name="release" value="check_candidate"><?=$t('up_check')?></button></form>
<?php if($candidateError): ?><p role="alert"><?=$t('up_offline')?></p><?php endif; ?>
<?php if(is_array($candidate)): ?>
<p><?=cms_h($candidate['version'])?> · <?=cms_h($candidate['build'])?> · <?=cms_h(number_format($candidate['bytes']/1048576,2,'.',' '))?> MiB</p>
<p><?=nl2br(cms_h($candidate['changes']))?></p>
<p><a href="<?=cms_h(sps_release_source_url($candidate['file']))?>" rel="noreferrer"><?=$t('up_device_zip')?></a></p>
<details><summary>SHA-256</summary><code><?=cms_h($candidate['sha256'])?></code></details>
<?php if(!$agentRegistered&&$writable&&!$hasInstall&&$folderPin===$candidate['sha256']&&cms_build_compare($candidate['build'],$build)>0): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><input type="hidden" name="sha" value="<?=cms_h($candidate['sha256'])?>">
<label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="release" value="download_candidate"><?=$t('up_download')?></button></form>
<?php endif; endif; ?>
</section>
<?php if(!$agentRegistered): ?>
<section class="core-field-form"><h2><?=$t('up_folder_upload')?></h2><p><?=$t('up_folder_pin_help')?></p>
<?php if($writable&&!$hasInstall&&$folderPin!==null): ?>
<form method="post" enctype="multipart/form-data" action="/vid/update.php"><?=sps_admin_csrf_input()?>
<label>ZIP <input type="file" name="package" accept=".zip,application/zip" required></label>
<label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="release" value="upload_folder"><?=$t('up_folder_upload')?></button></form>
<?php endif; ?></section>
<?php if($cleared): ?><p role="status"><?=$t('up_folder_cleared')?></p><?php endif; ?>
<?php if($cleanup&&$cleanup['kind']!=='host'): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?><input type="hidden" name="package" value="<?=cms_h($cleanup['token'])?>"><button name="release" value="cleanup"><?=$t('up_clean_folder')?></button></form>
<?php endif; ?>
<?php if($cleanup&&$cleanup['kind']==='host'): ?><p role="status"><?=$t('up_cleanup_host')?></p><?php endif; ?>
<?php if($wizard&&!$completed): ?>
<section id="steps">
<h2><?=$t('up_install_folder')?></h2>
<?php if($offer&&cms_build_compare($offer['build'],$build)>0): ?><p><?=$t('up_folder_occupied')?></p><?php endif; ?>
<?php if($showSteps): ?>
<iframe class="update-frame" title="<?=$t('up_install_folder')?>" src="/install/?panel=1"></iframe>
<?php else: ?>
<a class="button" href="/vid/update.php?steps=1#steps"><?=$t('up_folder_open')?></a>
<?php endif; ?>
</section>
<?php elseif($hasInstall&&!$wizard): ?><p role="alert"><?=$t('up_existing')?></p><?php endif; ?>
<?php endif; ?>
</section>
