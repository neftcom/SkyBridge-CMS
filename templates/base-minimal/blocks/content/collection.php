<div class="<?=in_array($presentation,['cards','gallery'],true)?'cms-content-cards':'cms-content-list'?> cms-content-width-<?=cms_h($layout['card_width'])?> cms-content-grid-<?=cms_h($layout['grid_columns'])?>" data-content-view="<?=cms_h($presentation)?>">
<?php foreach($m['items'] as $item) require __DIR__.'/item.php'; ?>
</div>
