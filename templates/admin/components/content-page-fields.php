<?php $pg=$c['page']; ?>
<details <?=$pg['enabled']?'open':''?>><summary><?=$h($tr('content_page_address'))?></summary>
<div class="core-grid">
<input type="hidden" name="page[revision]" value="<?=$h($pg['revision'])?>">
<?php if($pg['revision']): ?><input type="hidden" name="page[enabled]" value="1"><?php else: ?>
<label><?=$h($tr('content_page'))?><select name="page[enabled]"><option value="0" <?=$pg['enabled']?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$pg['enabled']?'selected':''?>><?=$h($tr('yes'))?></option></select></label>
<?php endif; ?>
<label><?=$h($tr('site_builder_slug'))?><input name="page[slug]" value="<?=$h($pg['slug'])?>" placeholder="my-page" pattern="[a-z0-9]+([._-][a-z0-9]+)*"></label>
<label><?=$h($tr('content_view'))?><select name="page[presentation]"><?php foreach(['standard','card'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$pg['presentation']?'selected':''?>><?=$h($tr('content_page_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('access'))?><select name="page[access]"><?php foreach([1,2,0] as $n): ?><option value="<?=$n?>" <?=(int)$pg['access']===$n?'selected':''?>><?=$h($tr('content_page_access_'.$n))?></option><?php endforeach; ?></select></label>
<?php foreach(['published'=>'content_page_visible','sitemap'=>'sitemap','menu'=>'navigation'] as $key=>$label): ?><label><?=$h($tr($label))?><select name="page[<?=$h($key)?>]"><option value="0" <?=$pg[$key]?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$pg[$key]?'selected':''?>><?=$h($tr('yes'))?></option></select></label><?php endforeach; ?>
</div>
<?php if($pg['revision']): ?><p><a target="_blank" rel="noopener" href="<?=$h(sps_site_page_path($pg['slug']))?>">/<?=$h($pg['slug'])?></a></p><?php endif; ?>
</details>
