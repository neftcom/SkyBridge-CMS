<p><a href="core.php?view=site_builder&amp;structure=%40functions"><?=cms_h(cms_t('structure_functions'))?> · RSS · JSON Feed</a></p>
<h3><?=cms_h(cms_t('j0334'))?></h3>
<p><?=cms_h(cms_t('j0327'))?> <a href="/sitemap.xml" target="_blank" rel="noopener">XML</a></p>
<form method="post" action="core.php?view=sitemap" class="core-field-form">
<input type="hidden" name="act" value="save_sitemap">
<input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<input type="hidden" name="revision" value="<?=cms_h($vm['sitemap']['revision'])?>">
<label><input type="checkbox" name="tabs" value="1" <?=$vm['sitemap']['tabs']?'checked':''?>> <?=cms_h(cms_t('j0325'))?></label>
<?php foreach($vm['sitemap']['rows'] as $row): ?>
<label><input type="checkbox" name="types_off[]" value="<?=cms_h($row['token'])?>" <?=$row['off']?'checked':''?>> <?=cms_h(cms_t('j0326'))?>: <?=cms_h($row['label'])?> <code><?=cms_h($row['module'])?></code></label>
<?php endforeach; ?><button><?=cms_h(cms_t('j0389'))?></button>
</form>
