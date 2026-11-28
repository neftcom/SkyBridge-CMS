<?php $h='cms_h';$tr=static fn($k)=>cms_mt('gallery',$k);$base='module.php?module=gallery'; ?>
<section class="content">
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!isset($vm['csrf'])) return; ?>
<nav class="core-inline"><a href="<?=$h($base)?>"><?=$h($tr('albums'))?></a> · <a href="core.php?view=blocks"><?=cms_h(cms_t('blocks'))?></a></nav>
<?php if(!$vm['selected']): ?>
<h2><?=$h($tr('albums'))?></h2>
<ul><?php foreach($vm['albums'] as $a): ?><li><a href="<?=$h($base.'&album='.$a['id'])?>"><?=$h($a['title'])?></a></li><?php endforeach; ?></ul>
<?php endif; $a=$vm['selected']??['id'=>0,'title'=>'','revision'=>0]; ?>
<form class="core-field-form" method="post" action="<?=$h($base)?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_album"><input type="hidden" name="album" value="<?=$h($a['id'])?>"><input type="hidden" name="revision" value="<?=$h($a['revision'])?>">
<label><?=$h($a['id']?cms_t('title'):$tr('new_album'))?><input name="title" value="<?=$h($a['title'])?>" required></label>
<details><summary><?=$h(cms_t('translations'))?></summary><p><?=$h(cms_t('translation_fallback'))?></p>
<div class="core-grid"><?php foreach($vm['languages'] as $lang=>$name): ?><label><?=$h($name)?><input name="translations[<?=$h($lang)?>]" value="<?=$h($a['translations'][$lang]??'')?>"></label><?php endforeach; ?></div></details><button><?=$h(cms_t('save'))?></button></form>
<?php if(!$vm['selected']) return; ?>
<?php foreach([...$vm['page']['items'],['id'=>0,'revision'=>0,'image_url'=>'','url'=>'','caption'=>'','locale'=>$vm['locale'],'position'=>0,'public'=>0]] as $item): $field='gallery-file-'.$item['id']; ?>
<details <?=$item['id']?'':'open'?>><summary><?=$h($item['id']?($item['caption']?:$item['image_url']):$tr('add_image'))?></summary>
<form method="post" class="core-field-form" action="<?=$h($base.'&album='.$a['id'])?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_item"><input type="hidden" name="album" value="<?=$h($a['id'])?>"><input type="hidden" name="item" value="<?=$h($item['id'])?>"><input type="hidden" name="revision" value="<?=$h($item['revision'])?>">
<label><?=$h($tr('image'))?><input id="<?=$h($field)?>" name="image_url" required readonly value="<?=$h($item['image_url'])?>"><button type="button" data-core-file="<?=$h($field)?>" data-kind="image"><?=$h(cms_t('files'))?></button></label>
<?php if($item['url']!==''): ?><img loading="lazy" src="<?=$h('/vid/media-preview.php?path='.rawurlencode($item['url']))?>" alt="" width="160"><?php endif; ?>
<label><?=$h($tr('caption'))?><textarea name="caption" rows="3"><?=$h($item['caption'])?></textarea></label>
<label><?=$h(cms_t('source_language'))?><select name="locale"><?php foreach($vm['languages'] as $lang=>$name): ?><option value="<?=$h($lang)?>" <?=$lang===$item['locale']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<details><summary><?=$h(cms_t('translations'))?></summary><p><?=$h(cms_t('translation_fallback'))?> <?=$h(cms_t('translation_source_caption'))?></p>
<?php foreach($vm['languages'] as $lang=>$name): ?><label><?=$h($name)?><textarea name="translations[<?=$h($lang)?>]" rows="2"><?=$h($item['translations'][$lang]??'')?></textarea></label><?php endforeach; ?></details>
<label><?=$h(cms_t('position'))?><input name="position" type="number" min="0" value="<?=$h($item['position'])?>"></label>
<label><input name="public" type="checkbox" <?=$item['public']?'checked':''?>><?=$h($tr('public'))?></label>
<button><?=$h(cms_t('save'))?></button></form>
<?php if($item['id']): ?><form method="post" action="<?=$h($base.'&album='.$a['id'])?>"><input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_item"><input type="hidden" name="album" value="<?=$h($a['id'])?>"><input type="hidden" name="item" value="<?=$h($item['id'])?>"><input type="hidden" name="revision" value="<?=$h($item['revision'])?>"><button><?=$h(cms_t('delete'))?></button></form><?php endif; ?></details>
<?php endforeach; ?>
<nav class="core-inline"><?php if($vm['page']['number']>1): ?><a href="<?=$h($base.'&album='.$a['id'].'&g0='.($vm['page']['number']-1))?>">← <?=$h(cms_t('previous'))?></a><?php endif; ?><?=$h($vm['page']['number'])?> / <?=$h($vm['page']['pages'])?><?php if($vm['page']['number']<$vm['page']['pages']): ?><a href="<?=$h($base.'&album='.$a['id'].'&g0='.($vm['page']['number']+1))?>"><?=$h(cms_t('next'))?> →</a><?php endif; ?></nav>
<script type="module" src="/templates/admin/assets/core-file-fields.js?v=1"></script>
</section>
