<section class="content">
<h3><?=$h($tr('content_presets'))?></h3>
<?php if($vm['created']): $new=$vm['created']; ?>
<p role="status"><a href="<?=$h('core.php?view=content_types&ctype='.rawurlencode($new['type']))?>"><?=$h($tr('content_types'))?></a> ·
<a href="<?=$h('core.php?view=content_records&ctype='.rawurlencode($new['type']).'&cset='.rawurlencode($new['set']))?>"><?=$h($tr('content_new_entry'))?></a></p>
<?php endif; ?>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="create_preset"><input type="hidden" name="page_uid" value="<?=$h($vm['page_uid'])?>">
<label><?=$h($tr('content_presets'))?><select name="preset" required><?php foreach($vm['presets'] as $key=>$preset): ?><option value="<?=$h($key)?>"><?=$h($preset['title'].' · '.$preset['label'])?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_view'))?><select name="view"><option value=""><?=$h($tr('content_auto'))?></option><?php foreach(cms_content_view_labels() as $mode=>$label): ?><option value="<?=$h($mode)?>"><?=$h($tr($label))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('title'))?><input name="title"></label>
<label class="core-inline"><input type="checkbox" name="independent_catalog" checked><?=$h($tr('content_preset_catalog'))?></label>
<label class="core-inline"><input type="checkbox" name="independent_type" checked><?=$h($tr('content_preset_type'))?></label>
<label class="core-inline"><input type="checkbox" name="enabled" checked><?=$h($tr('enabled'))?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('add'))?></button></form>
</section>
