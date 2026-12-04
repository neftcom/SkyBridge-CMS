<input type="hidden" name="block_id" value="<?=cms_h($form['id'])?>">
<input type="hidden" name="block_revision" value="<?=cms_h($form['revision'])?>">
<input type="hidden" name="csrf" value="<?=cms_h($form['csrf'])?>">
<input type="hidden" name="ui_language" value="<?=cms_h($form['lang'])?>">
<?php if(!empty($m['personal'])): ?><input type="hidden" name="personal" value="1"><?php endif; ?>
