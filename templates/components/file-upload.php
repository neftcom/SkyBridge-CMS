<?php
if (!isset($upload) || !is_array($upload)) return;
?>
<?php if ($upload['allowed']): ?>
<label><?=cms_h(cms_t('j0427'))?>
<input type="file" id="<?=cms_h($upload['id'])?>" accept="<?=cms_h($upload['accept'])?>" <?php if(isset($upload['name'])): ?>name="<?=cms_h($upload['name'])?>" required<?php endif; ?> <?=$upload['multiple']?'multiple':''?> data-core-upload>
</label>
<?php else: ?>
<p role="status"><?=cms_h(cms_t('j0469'))?></p>
<?php endif; ?>
