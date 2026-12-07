<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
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
<div class="admin-avatar-grid"><figure><span class="admin-avatar-sample"><?=$neutral?></span><figcaption><?=$t('mode_neutral')?></figcaption></figure></div>
<?php foreach($collections as $mode=>$items): ?>
<h3><?=$t('mode_'.$mode)?></h3>
<?php if($mode==='planet'): ?><p><?=$t('planet_help')?></p><?php endif; ?>
<div class="admin-avatar-grid">
<?php foreach($items as $key=>$label): $svg=$images[$key]??$neutral; ?>
<figure><span class="admin-avatar-sample"><?=$svg?></span><span class="admin-avatar-small"><?=$svg?></span><figcaption><?=$mode==='decade'?cms_h($label):$t($label)?></figcaption></figure>
<?php endforeach; ?>
</div>
<?php endforeach; ?>
</section>
