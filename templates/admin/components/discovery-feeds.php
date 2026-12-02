<?php $d=$vm['discovery'];require_once __DIR__.'/copy-address.php';require __DIR__.'/discovery-policy.php';
$view=$d['view'];$format=$view==='rss'?'rss':($view==='json_feed'?'json':null); ?>
<?php if(!$d['feeds']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=cms_h(cms_t('admin_feed_short'))?>">
<?php foreach($d['feeds'] as $row): ?>
<details class="settings-advanced" <?=$format!==null&&isset($row['urls'][$format])?'open':''?>>
<summary><?=cms_h($row['title'])?> · #<?=$row['id']?> · <?=cms_h(cms_t($row['public']?'schema_ready':'structure_off'))?></summary>
<?php foreach($row['urls'] as $key=>$url): if($format!==null&&$key!==$format)continue; ?>
<div class="admin-address-row"><strong><?=cms_h($key==='rss'?'RSS':'JSON')?></strong><?php cms_admin_copy_address($url); ?></div>
<?php endforeach; ?>
<form method="post" action="core.php?view=<?=cms_h($view)?>" class="core-field-form">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_discovery','discovery_action'=>'placement','block_id'=>$row['id'],'revision'=>$row['revision'],'catalog'=>$d['catalog_token']])?>
<?php if($format===null): $c=$row['settings']; ?>
<label><?=cms_h(cms_t('content_feed_title'))?><input name="feed[feed_title]" value="<?=cms_h($c['feed_title'])?>"></label>
<label><?=cms_h(cms_t('content_feed_description'))?><textarea name="feed[feed_description]" rows="2"><?=cms_h($c['feed_description'])?></textarea></label>
<label><?=cms_h(cms_t('content_feed_size'))?><input type="number" min="1" max="200" name="feed[feed_size]" value="<?=$c['feed_size']?>" required></label>
<label><?=cms_h(cms_t('content_feed_text'))?><?=cms_field_select('feed[feed_text]',['summary'=>cms_t('description'),'full'=>cms_t('content_feed_full')],$c['feed_text'])?></label>
<label><?=cms_h(cms_t('content_feed_attachments'))?><?=cms_field_select('feed[feed_attachments]',['0'=>cms_t('no'),'1'=>cms_t('yes')],(string)$c['feed_attachments'])?></label>
<label><?=cms_h(cms_t('content_feed_order'))?><?=cms_field_select('feed[feed_order]',array_map('cms_t',cms_content_feed_orders()),$c['feed_order'])?></label>
<label><?=cms_h(cms_t('content_feed_sources'))?><textarea name="feed[feed_sources]" rows="2"><?=cms_h($c['feed_sources'])?></textarea></label>
<?php else: $control=$row['controls'][$format];if($control['blocked']): ?><p><?=cms_h(cms_t('blocked'))?></p></form></details><?php continue;endif; ?>
<label><?=cms_h($control['label'])?><?=cms_field_select('feed_mode',$control['options'],$control['mode'])?></label>
<?php endif; ?><button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button></form></details>
<?php endforeach; ?>
</div>
