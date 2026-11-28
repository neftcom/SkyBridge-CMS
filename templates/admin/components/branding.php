<?php $branding=$vm['branding']; ?>
<p><?=$h($tr('branding_help'))?> <a href="setting.php?act=theme"><?=$h($tr('theme'))?></a> · <a href="core.php?view=components"><?=$h($tr('components'))?></a></p>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="save_branding"><input type="hidden" name="revision" value="<?=$h($branding['revision'])?>">
<?php foreach(['logo','icon'] as $kind): $field=$kind.'_path';$fid='branding-'.$kind; ?>
<label><?=$h($tr('branding_'.$kind))?><input id="<?=$h($fid)?>" name="<?=$h($field)?>" readonly value="<?=$h($branding[$field])?>"></label>
<div class="core-inline"><button type="button" data-branding-pick="<?=$h($fid)?>"><?=$h($tr('files'))?></button><button type="button" data-branding-clear="<?=$h($fid)?>"><?=$h($tr('delete'))?></button></div>
<img data-branding-preview="<?=$h($fid)?>" loading="lazy" decoding="async" <?=$branding[$field]===''?'hidden':'src="'.$h('/vid/media-preview.php?path='.rawurlencode($branding[$field])).'"'?> width="120" alt="">
<?php endforeach; ?>
<?php $feedOptions=cms_branding_feed_options(cms_db()); foreach(['rss','json'] as $format): $field=$format.'_block_id';$selected=$branding[$field]; ?>
<label><?=$h($tr('branding_footer_feed'))?> · <?=$h(strtoupper($format))?><select name="<?=$h($field)?>"><option value="">—</option>
<?php if($selected!==null&&!isset($feedOptions[$format][$selected])): ?><option value="<?=$h($selected)?>" selected><?=$h($tr('unavailable'))?> · #<?=$h($selected)?></option><?php endif; ?>
<?php foreach($feedOptions[$format] as $id=>$name): ?><option value="<?=$h($id)?>" <?=($selected!==null&&(int)$selected===(int)$id)?'selected':''?>><?=$h($name)?></option><?php endforeach; ?>
</select></label><?php endforeach; ?>
<label class="core-inline"><input type="checkbox" name="confirm_public" value="1"><?=$h($tr('branding_confirm'))?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save'))?></button></form>
<script type="module" src="/templates/admin/assets/branding.js?v=1"></script>
