<?php
// SPDX-License-Identifier: MIT
$fields=static function(array $row)use($h,$t): void {
?>
<input type="hidden" name="service_id" value="<?=$h($row['service_id'])?>">
<input type="hidden" name="revision" value="<?=$h($row['revision'])?>">
<label><?=cms_h(cms_t('title'))?><input name="title" value="<?=$h($row['title'])?>" required maxlength="4096"></label>
<label><?=$t('currency')?><select name="currency"><?php foreach(array_keys(cms_paid_currencies()) as $v): ?><option value="<?=$h($v)?>" <?=$v===$row['currency']?'selected':''?>><?=$h($v)?></option><?php endforeach; ?></select></label>
<label><?=$t('amount')?><input name="amount" inputmode="decimal" value="<?=$h($row['price'])?>" required></label>
<label><?=$t('access_mode')?><select name="access_mode"><?php foreach(cms_paid_modes() as $v): ?><option value="<?=$h($v)?>" <?=$v===$row['access_mode']?'selected':''?>><?=$t('mode.'.$v)?></option><?php endforeach; ?></select></label>
<label><?=$t('duration_seconds')?><input name="duration_seconds" type="number" min="0" value="<?=$h($row['duration_seconds'])?>" required></label>
<label><?=$t('units')?><input name="units" type="number" min="0" value="<?=$h($row['units'])?>" required></label>
<?php };
?>
<section class="content">
<h2><?=$t('title')?></h2><p><?=$t('help')?></p>
<?php if($error): ?><p role="alert"><?=$t('unavailable')?></p><?php endif; ?>
<?php if($notice): ?><p role="status"><?=cms_h(cms_t('saved'))?></p><?php endif; ?>
<?php if($ready): ?>
<p><?=$h($origin)?></p>
<p><a href="<?=$h($url)?>"><?=$t('technical.index')?></a> · <a href="<?=$h(sps_admin_module_url('payments','orders'))?>"><?=$t('technical.orders')?></a></p>
<?php if($view==='catalog'): ?>
<h3><?=$t('new_tariff')?></h3>
<form action="<?=$h($url)?>" method="post" class="core-field-form"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="save_tariff">
<?php $fields(['service_id'=>'','revision'=>0,'title'=>'','currency'=>'RUB','price'=>'','access_mode'=>'once','duration_seconds'=>0,'units'=>1]); ?>
<button><?=$t('save_draft')?></button></form>
<?php foreach($slice['items'] as $row): ?>
<details><summary><?=$h($row['title'])?> — <?=$h($row['price'].' '.$row['currency'])?> · <?=$t('state.'.$row['state'])?></summary>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="save_tariff">
<?php $fields($row); ?><button><?=$t('save_draft')?></button></form>
<?php $a=$row['state']==='available'?'withdraw_tariff':'publish_tariff'; ?>
<form method="post" action="<?=$h($url)?>"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$h($a)?>"><input type="hidden" name="service_id" value="<?=$h($row['service_id'])?>"><input type="hidden" name="revision" value="<?=$h($row['revision'])?>">
<label><input type="checkbox" name="confirm" value="1" required><?=$t($a)?></label><button><?=$t($a)?></button></form>
</details>
<?php endforeach; ?>
<?php else: ?>
<?php foreach($slice['items'] as $row): ?><article><h3><?=$h($row['title'])?></h3><p><?=$h($row['order_id'])?> · <?=$t('state.'.$row['state'])?> · <?=$h($row['price'].' '.$row['currency'])?> · <?=$t('account_label')?> <?=$h($row['account_id']??'—')?></p><p><?=$h(gmdate('Y-m-d H:i:s',(int)$row['created_at']))?> UTC</p></article><?php endforeach; ?>
<?php endif; ?>
<?php if(!$slice['items']): ?><p><?=$t('empty')?></p><?php endif; ?>
<?php $nav=$view==='orders'?sps_admin_module_url('payments','orders'):$url; ?>
<nav><?php if($slice['number']>1): ?><a href="<?=$h($nav.'&p='.($slice['number']-1))?>">‹</a><?php endif; ?> <?=$h($slice['number'].' / '.$slice['pages'])?> <?php if($slice['number']<$slice['pages']): ?><a href="<?=$h($nav.'&p='.($slice['number']+1))?>">›</a><?php endif; ?></nav>
<?php endif; ?>
</section>
