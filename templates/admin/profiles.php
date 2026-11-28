<?php
$h='cms_h';$tr=static fn($k)=>cms_mt('experts',$k,$k);
$base='module.php?module=experts';$cid=$vm['collection_id']??0;
?>
<section class="content">
<?php if (!empty($vm['notice'])): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if (!isset($vm['csrf'])) return; ?>
<nav class="core-inline"><a href="<?=$h($base)?>"><?=$h($tr('collections'))?></a>
<?php if ($cid): ?><a href="<?=$h($base.'&collection='.$cid)?>"><?=$h($tr('records'))?></a><a href="<?=$h($base.'&act=fields&collection='.$cid)?>"><?=$h($tr('fields'))?></a><a href="<?=$h($base.'&act=profile&collection='.$cid)?>"><?=$h($tr('add_profile'))?></a><?php endif; ?></nav>
<?php if (!$vm['collection']): ?>
<h2><?=$h($tr('collections'))?></h2>
<ul><?php foreach($vm['collections'] as $c): ?><li><a href="<?=$h($base.'&collection='.$c['id'])?>"><?=$h($c['label'])?></a></li><?php endforeach; ?></ul>
<?php $c=['id'=>0,'revision'=>0,'labels'=>[]]; ?>
<h3><?=$h($tr('new_collection'))?></h3>
<?php else: $c=$vm['collection']; ?>
<h2><?=$h($c['label'])?></h2>
<details><summary><?=$h(cms_t('settings'))?></summary>
<?php endif; ?>
<form method="post" action="<?=$h($base)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_collection"><input type="hidden" name="collection" value="<?=$h($c['id'])?>"><input type="hidden" name="revision" value="<?=$h($c['revision'])?>">
<?php $labels=$c['labels']; ?>
<div class="core-grid"><?php foreach($vm['languages'] as $lang=>$name): ?><label><?=$h($name)?><input name="labels[<?=$h($lang)?>]" value="<?=$h($labels[$lang]??'')?>"></label><?php endforeach; ?></div>
<button><?=$h(cms_t('save'))?></button></form>
<?php if ($vm['collection']): ?></details><?php endif; ?>
<?php if (!$vm['collection']) return; ?>
<?php if ($vm['act']==='fields' || $vm['act']==='save_field'): ?>
<h3><?=$h($tr('fields'))?></h3>
<?php $new=['id'=>0,'revision'=>0,'field_key'=>'','field_type'=>'text','labels'=>[],'options'=>[],'position'=>0,'required'=>0,'public'=>0,'archived'=>0,'label'=>$tr('new_field')]; ?>
<?php foreach([...$vm['fields'],$new] as $f): ?>
<details <?=$f['id']?'':'open'?>><summary><?=$h($f['label'])?> <?=$f['archived']?' · '.$h($tr('archived')):''?></summary>
<form method="post" action="<?=$h($base.'&collection='.$cid)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_field"><input type="hidden" name="collection" value="<?=$cid?>"><input type="hidden" name="field" value="<?=$h($f['id'])?>"><input type="hidden" name="revision" value="<?=$h($f['revision'])?>">
<div class="core-grid">
<label><?=$h($tr('field_key'))?><input name="field_key" value="<?=$h($f['field_key'])?>" <?=$f['id']?'readonly':'required pattern="[a-z][a-z0-9_-]{0,62}"'?>></label>
<label><?=$h($tr('field_type'))?><?php if($f['id']): ?><input readonly value="<?=$h($tr('type_'.$f['field_type']))?>"><?php else: ?><select name="field_type"><?php foreach($vm['types'] as $type): ?><option value="<?=$h($type)?>"><?=$h($tr('type_'.$type))?></option><?php endforeach; ?></select><?php endif; ?></label>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="<?=$h($f['position'])?>"></label>
</div>
<div class="core-grid"><?php foreach($vm['languages'] as $lang=>$name): ?><label><?=$h($name)?><input name="labels[<?=$h($lang)?>]" value="<?=$h($f['labels'][$lang]??'')?>"></label><?php endforeach; ?></div>
<label><?=$h($tr('choices'))?><textarea name="options" rows="3"><?=$h(implode("\n",$f['options']))?></textarea></label>
<div class="core-inline"><label><input type="checkbox" name="required" <?=$f['required']?'checked':''?>><?=$h($tr('required'))?></label>
<label><input type="checkbox" name="public" <?=$f['public']?'checked':''?>><?=$h($tr('public'))?></label>
<label><input type="checkbox" name="archived" <?=$f['archived']?'checked':''?>><?=$h($tr('archived'))?></label></div>
<button><?=$h(cms_t('save'))?></button></form></details>
<?php endforeach; ?>
<?php elseif($vm['translation']!==null): require __DIR__.'/components/profile-translation.php'; ?>
<?php elseif($vm['act']==='profile' || $vm['act']==='save_profile'): $p=$vm['profile']??['id'=>0,'revision'=>0,'title'=>'','description'=>'','public'=>0,'values'=>[]]; ?>
<h3><?=$h($tr('records'))?></h3>
<?php if($p['id']): ?><p><a href="<?=$h($base.'&act=translation&collection='.$cid.'&profile='.$p['id'].'&translation_locale='.$vm['locale'])?>"><?=$h(cms_t('translations'))?></a></p><?php endif; ?>
<form method="post" action="<?=$h($base.'&collection='.$cid)?>" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_profile"><input type="hidden" name="collection" value="<?=$cid?>"><input type="hidden" name="profile" value="<?=$h($p['id'])?>"><input type="hidden" name="revision" value="<?=$h($p['revision'])?>"><input type="hidden" name="schema_revision" value="<?=$h($vm['collection']['revision'])?>">
<label><?=$h(cms_t('title'))?><input name="title" value="<?=$h($p['title'])?>" required></label>
<label><?=$h(cms_t('description'))?><textarea name="description" rows="5"><?=$h($p['description'])?></textarea></label>
<?php foreach($vm['fields'] as $f): if ($f['archived']) continue; $name='values['.$f['id'].']';$value=$p['values'][$f['id']]??'';$id='profile-field-'.$f['id']; ?>
<label><?=$h($f['label'])?> <?=$f['required']?'*':''?>
<?php if($f['field_type']==='textarea'): ?><textarea name="<?=$h($name)?>" <?=$f['required']?'required':''?>><?=$h($value)?></textarea>
<?php elseif(in_array($f['field_type'],['boolean','select'],true)): ?><select name="<?=$h($name)?>" <?=$f['required']?'required':''?>><option value=""></option>
<?php foreach($f['field_type']==='boolean'?['0'=>$tr('no'),'1'=>$tr('yes')]:array_combine($f['options'],$f['options']) as $v=>$label): ?><option value="<?=$h($v)?>" <?=(string)$v===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select>
<?php else: ?><input id="<?=$h($id)?>" name="<?=$h($name)?>" value="<?=$h($value)?>" type="<?=$h(match($f['field_type']){'number'=>'number','email'=>'email','date'=>'date','url'=>'url',default=>'text'})?>" <?=$f['field_type']==='number'?'step="any"':''?> <?=$f['required']?'required':''?>>
<?php if(in_array($f['field_type'],['file','image'],true)): ?><button type="button" data-core-file="<?=$h($id)?>" data-kind="<?=$f['field_type']==='image'?'image':'file'?>"><?=$h(cms_t('files'))?></button><?php endif; ?>
<?php endif; ?></label><?php endforeach; ?>
<label class="core-inline"><input type="checkbox" name="public" <?=$p['public']?'checked':''?>><?=$h($tr('public'))?></label><button><?=$h(cms_t('save'))?></button></form>
<script type="module" src="/templates/admin/assets/core-file-fields.js?v=1"></script>
<?php else: ?>
<h3><?=$h($tr('records'))?> (<?=$h($vm['page']['total'])?>)</h3>
<table class="tables"><thead><tr><th><?=$h(cms_t('title'))?></th><th><?=$h($tr('public'))?></th><th></th></tr></thead><tbody>
<?php foreach($vm['page']['items'] as $p): ?><tr><td><a href="<?=$h($base.'&act=profile&collection='.$cid.'&profile='.$p['id'])?>"><?=$h($p['title'])?></a></td><td><?=$h($tr($p['public']?'yes':'no'))?></td><td><form method="post" action="<?=$h($base.'&collection='.$cid)?>"><input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_profile"><input type="hidden" name="collection" value="<?=$cid?>"><input type="hidden" name="profile" value="<?=$h($p['id'])?>"><input type="hidden" name="revision" value="<?=$h($p['revision'])?>"><button><?=$h($tr('delete'))?></button></form></td></tr><?php endforeach; ?>
</tbody></table>
<nav class="core-inline"><?php if($vm['page']['number']>1): ?><a href="<?=$h($base.'&collection='.$cid.'&p='.($vm['page']['number']-1))?>">← <?=$h(cms_t('previous'))?></a><?php endif; ?><?=$h($vm['page']['number'])?> / <?=$h($vm['page']['pages'])?><?php if($vm['page']['number']<$vm['page']['pages']): ?><a href="<?=$h($base.'&collection='.$cid.'&p='.($vm['page']['number']+1))?>"><?=$h(cms_t('next'))?> →</a><?php endif; ?></nav>
<?php endif; ?>
</section>
