<?php $trn=$vm['translation'];$lang=$vm['translation_locale']; ?>
<h3><?=$h(cms_t('translations'))?> · <?=$h($trn['original_title'])?></h3>
<nav class="core-inline">
<a href="<?=$h($base.'&act=profile&collection='.$cid.'&profile='.$trn['id'])?>"><?=$h(cms_t('edit'))?></a>
<?php foreach($vm['languages'] as $code=>$name): ?><a href="<?=$h($base.'&act=translation&collection='.$cid.'&profile='.$trn['id'].'&translation_locale='.$code)?>" <?=$code===$lang?'aria-current="page"':''?>><?=$h($name)?></a><?php endforeach; ?>
</nav>
<p><?=$h(cms_t('translation_fallback'))?></p>
<form method="post" action="<?=$h($base.'&collection='.$cid.'&profile='.$trn['id'].'&translation_locale='.$lang)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_translation">
<input type="hidden" name="collection" value="<?=$h($cid)?>"><input type="hidden" name="profile" value="<?=$h($trn['id'])?>">
<input type="hidden" name="revision" value="<?=$h($trn['revision'])?>"><input type="hidden" name="schema_revision" value="<?=$h($vm['collection']['revision'])?>">
<input type="hidden" name="translation_locale" value="<?=$h($lang)?>">
<label><?=$h(cms_t('title'))?> — <?=$h($trn['original_title'])?><input name="title" value="<?=$h($trn['title'])?>"></label>
<label><?=$h(cms_t('description'))?><span class="comment"><?=$h($trn['original_description'])?></span><textarea name="description" rows="5"><?=$h($trn['description'])?></textarea></label>
<?php foreach($trn['fields'] as $f): ?><label><?=$h($f['label'])?> <span class="comment"><?=$h($f['value'])?></span>
<?php if($f['field_type']==='textarea'): ?><textarea name="values[<?=$h($f['field_id'])?>]" rows="4"><?=$h($f['translation'])?></textarea>
<?php else: ?><input name="values[<?=$h($f['field_id'])?>]" value="<?=$h($f['translation'])?>"><?php endif; ?></label><?php endforeach; ?>
<button><?=$h(cms_t('save'))?></button></form>
