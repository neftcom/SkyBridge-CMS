<?php
$hostOffer=$candidateHost['offer']??null;
$hostPhase=$candidateHost['phase']??'offline';
?>
<section class="core-field-form" aria-label="<?=$t('up_candidate_host_title')?>">
<h3><?=$t('up_candidate_host_title')?></h3>
<p role="status"><?=$t($candidateHost['label'])?></p>
<?php if(is_array($hostOffer)): ?>
<p><?=cms_h($hostOffer['version'])?> · <?=cms_h($hostOffer['build'])?> · <?=cms_h(number_format($hostOffer['bytes']/1048576,2,'.',' '))?> MiB</p>
<p><?=nl2br(cms_h($hostOffer['changes']))?></p>
<details><summary>SHA-256</summary><code><?=cms_h($hostOffer['sha256'])?></code></details>
<?php if(cms_build_compare($hostOffer['build'],$build)>0&&in_array($hostPhase,['available','failed','prepared'],true)): ?>
<form method="post" action="/vid/update.php"><?=sps_admin_csrf_input()?>
<input type="hidden" name="build" value="<?=cms_h($hostOffer['build'])?>">
<input type="hidden" name="sha" value="<?=cms_h($hostOffer['sha256'])?>">
<?php if($hostPhase==='prepared'): ?><p><?=$t('mt_backup')?></p><?php endif; ?>
<label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="release" value="<?=$hostPhase==='prepared'?'apply_candidate_host':'prepare_candidate_host'?>"><?=$t($hostPhase==='prepared'?'mt_apply':'up_candidate_host_download')?></button>
</form>
<?php endif; endif; ?>
<a class="button" href="/vid/update.php"><?=$t('mt_refresh')?></a>
</section>
