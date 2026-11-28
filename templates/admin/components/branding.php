<?php $branding=$vm['branding']; ?>
<p><?=$h($tr('branding_help'))?> <a href="setting.php?act=theme"><?=$h($tr('theme'))?></a> · <a href="core.php?view=components"><?=$h($tr('components'))?></a></p>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="save_branding"><input type="hidden" name="revision" value="<?=$h($branding['revision'])?>">
<?php foreach(['logo','icon'] as $kind): $field=$kind.'_path';$fid='branding-'.$kind; ?>
<label><?=$h($tr('branding_'.$kind))?><input id="<?=$h($fid)?>" name="<?=$h($field)?>" readonly value="<?=$h($branding[$field])?>"></label>
<div class="core-inline"><button type="button" data-image-field="<?=$h($fid)?>"><?=$h($tr('files'))?></button><button type="button" data-clear-field="<?=$h($fid)?>"><?=$h($tr('delete'))?></button></div>
<?php if($branding[$field]!==''): ?><img loading="lazy" decoding="async" src="<?=$h('/vid/media-preview.php?path='.rawurlencode($branding[$field]))?>" width="120" alt=""><?php endif; ?>
<?php endforeach; ?>
<label class="core-inline"><input type="checkbox" name="confirm_public" value="1"><?=$h($tr('branding_confirm'))?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save'))?></button></form>
<script type="module" src="/templates/admin/assets/core/file_manager/pick-field.js"></script>
