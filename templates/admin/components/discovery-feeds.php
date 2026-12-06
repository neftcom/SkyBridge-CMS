<?php $d=$vm['discovery'];require __DIR__.'/discovery-policy.php';
$selected=$_GET['feed_block']??$_POST['block_id']??null; ?>
<?php if(!$d['feeds']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=cms_h(cms_t('content_feed_both'))?>">
<?php foreach($d['feeds'] as $row): $c=$row['settings']; ?>
<details class="settings-advanced" data-feed-placement="<?=$row['id']?>" <?=is_scalar($selected)&&(string)$selected===(string)$row['id']?'open':''?>>
<summary><?=cms_h($row['title'])?> · #<?=$row['id']?> · <?=cms_h(!$row['public']?cms_t('unavailable'):($row['formats']?implode(' / ',array_map(static fn($format)=>strtoupper($format),$row['formats'])):cms_t('settings_disabled')))?></summary>
<form method="post" action="core.php?view=feed_catalog" class="core-field-form">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_discovery','discovery_action'=>'placement','block_id'=>$row['id'],'revision'=>$row['revision'],'catalog'=>$d['catalog_token']])?>
<!-- Implicit Enter submission saves metadata, never toggles a format. -->
<button type="submit" hidden tabindex="-1" aria-hidden="true"><?=cms_h(cms_t('save'))?></button>
<div class="admin-feed-addresses">
<?php foreach($row['controls'] as $format=>$control):
    $label=strtoupper($format);$address=$row['addresses'][$format]??'';$live=isset($row['urls'][$format]);
    $state=$control['blocked']?cms_t('blocked'):cms_t($control['effective']?'enabled':'settings_disabled');
    $toggle=$label.' · '.$state.' · '.cms_t($control['effective']?'structure_disable':'structure_enable');
    $mode=$control['effective']?'0':'1'; ?>
<div class="admin-feed-address" data-copy-address data-feed-format="<?=cms_h($format)?>">
<strong><?=$label?></strong>
<input type="url" aria-label="<?=cms_h($label.' · '.cms_t('structure_address'))?>" readonly value="<?=cms_h($address)?>" placeholder="<?=cms_h(cms_t('unavailable'))?>">
<button type="button"<?=cms_admin_icon_control('copy',$label.' · '.cms_t('admin_icon_copy'))?> data-copy-url data-success="<?=cms_h(cms_t('admin_copied'))?>" data-failure="<?=cms_h(cms_t('admin_copy_manual'))?>" <?=$address===''?'disabled':''?>><?=cms_admin_icon('copy')?></button>
<button type="submit" name="feed_mode" value="<?=cms_h($format.':'.$mode)?>"<?=cms_admin_icon_control('power',$toggle)?> aria-pressed="<?=$control['effective']?'true':'false'?>" <?=$control['blocked']?'disabled':''?>><?=cms_admin_icon('power')?></button>
<?php if($live): ?><a<?=cms_admin_icon_control('external',$label.' · '.cms_t('site_link'))?> href="<?=cms_h($row['urls'][$format])?>" target="_blank" rel="noopener noreferrer"><?=cms_admin_icon('external')?></a>
<?php else: ?><button type="button"<?=cms_admin_icon_control('external',$label.' · '.cms_t('unavailable'))?> disabled><?=cms_admin_icon('external')?></button><?php endif; ?>
<span role="status" aria-live="polite" class="admin-copy-status"></span>
</div>
<?php endforeach; ?>
</div>
<div class="admin-feed-inheritance">
<?php foreach($row['controls'] as $format=>$control): if($control['blocked'])continue; ?>
<?php if($control['mode']==='auto'): ?><small><?=cms_h(strtoupper($format).' · '.$control['options']['auto'])?></small>
<?php else: ?><button type="submit" name="feed_mode" value="<?=cms_h($format.':auto')?>" class="admin-feed-auto"><?=cms_h(strtoupper($format).' · '.cms_t('content_auto'))?></button><?php endif; ?>
<?php endforeach; ?>
</div>
<strong><?=cms_h(cms_t('settings'))?></strong>
<label><?=cms_h(cms_t('content_feed_title'))?><input name="feed[feed_title]" value="<?=cms_h($c['feed_title'])?>"></label>
<label><?=cms_h(cms_t('content_feed_description'))?><textarea name="feed[feed_description]" rows="2"><?=cms_h($c['feed_description'])?></textarea></label>
<label><?=cms_h(cms_t('content_feed_size'))?><input type="number" min="1" max="200" name="feed[feed_size]" value="<?=$c['feed_size']?>" required></label>
<label><?=cms_h(cms_t('content_feed_text'))?><?=cms_field_select('feed[feed_text]',['summary'=>cms_t('description'),'full'=>cms_t('content_feed_full')],$c['feed_text'])?></label>
<label><?=cms_h(cms_t('content_feed_attachments'))?><?=cms_field_select('feed[feed_attachments]',cms_function_local_options('feed_attachments',(string)$c['feed_attachments'],['0'=>cms_t('no'),'1'=>cms_t('yes')],$d['policy']),(string)$c['feed_attachments'])?></label>
<label><?=cms_h(cms_t('content_feed_order'))?><?=cms_field_select('feed[feed_order]',array_map('cms_t',cms_content_feed_orders()),$c['feed_order'])?></label>
<?php $feedSourceName='feed[feed_sources]';$feedSourceValue=$c['feed_sources'];$feedSourceChoices=$d['feedSourceChoices'];require __DIR__.'/feed-source-controls.php'; ?>
<button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button>
</form></details>
<?php endforeach; ?>
</div>

<script type="module" src="/templates/admin/assets/content-layout.js?v=3"></script>
