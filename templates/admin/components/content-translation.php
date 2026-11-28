<section class="content" id="content-translations">
<h3><?=$h($tr('translations'))?></h3>
<p><?=$h($tr('translation_fallback'))?></p>
<nav class="core-inline"><?php foreach($vm['languages'] as $lang=>$name): if($lang===$e['locale']) continue; ?><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'translation_locale'=>$lang]).'#content-translations')?>" <?=$lang===$c['translation_locale']?'aria-current="page"':''?>><?=$h($name)?></a><?php endforeach; ?></nav>
<?php if($translation=$c['translation']): ?>
<form method="post" class="core-field-form" action="<?=$h($base)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="save_translation"><input type="hidden" name="entry_id" value="<?=$h($e['entry_id'])?>"><input type="hidden" name="revision" value="<?=$h($e['revision'])?>"><input type="hidden" name="type_revision" value="<?=$h($type['revision'])?>"><input type="hidden" name="translation_locale" value="<?=$h($c['translation_locale'])?>"><input type="hidden" name="cset" value="<?=$h($c['group'])?>">
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($translation['title'])?>" placeholder="<?=$h($e['title'])?>"></label>
<label><?=$h($tr('description'))?><textarea name="summary" rows="3" placeholder="<?=$h($e['summary'])?>"><?=$h($translation['summary'])?></textarea></label>
<label><?=$h($tr('body'))?><textarea class="editor" name="body" rows="10"><?=$h($translation['body'])?></textarea></label>
<?php foreach($c['translation_fields'] as $field=>$f): ?><label><?=$h($f['title'])?><textarea name="values[<?=$h($field)?>]" rows="2" placeholder="<?=$h($c['values'][$field]??'')?>"><?=$h($translation['values'][$field]??'')?></textarea></label><?php endforeach; ?>
<label class="core-inline"><input type="checkbox" name="delete_language" value="1"><?=$h($tr('delete'))?> · <?=$h($c['translation_locale'])?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save'))?></button></form>
<?php endif; ?></section>
