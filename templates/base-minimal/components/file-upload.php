<?php
if (!isset($upload) || !is_array($upload)) return;
require_once __DIR__.'/field-control.php';
?>
<?php if ($upload['allowed']): ?>
<label><?=cms_h(cms_t('j0427'))?>
<?=cms_file_input(['id'=>$upload['id'],'accept'=>$upload['accept'],'name'=>$upload['name']??null,'required'=>isset($upload['name']),'multiple'=>$upload['multiple'],'mode'=>'core'])?>
</label>
<?php else: ?>
<p role="status"><?=cms_h(cms_t('j0469'))?></p>
<?php endif; ?>
