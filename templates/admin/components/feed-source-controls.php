<?php
// The saved order is the canonical source list. This component never writes data.
$feedSourceChoices=$feedSourceChoices??[];
foreach(cms_content_feed_source_ids($feedSourceValue) as $sourceId)
    $feedSourceChoices[$sourceId]??='#'.$sourceId.' · '.cms_t('unavailable');
?>
<div data-feed-sources>
<label><?=cms_h(cms_t('content_feed_sources'))?><textarea name="<?=cms_h($feedSourceName)?>" rows="3" data-feed-source-order><?=cms_h($feedSourceValue)?></textarea></label>
<div data-feed-source-tools hidden>
<label><?=cms_h(cms_t('sources'))?><select data-feed-source-choice><option value="">—</option><?php foreach($feedSourceChoices as $sourceId=>$caption): ?><option value="<?=cms_h($sourceId)?>"><?=cms_h($caption)?></option><?php endforeach; ?></select></label>
<button type="button" data-feed-source-action="add"><?=cms_h(cms_t('add'))?></button>
<button type="button" data-feed-source-action="remove"><?=cms_h(cms_t('delete'))?></button>
<button type="button" data-feed-source-action="up"><?=cms_h(cms_t('component_move_up'))?></button>
<button type="button" data-feed-source-action="down"><?=cms_h(cms_t('component_move_down'))?></button>
</div>
<small><?=cms_h(cms_mt('feeds','source_help'))?></small>
</div>
