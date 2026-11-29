<?php $h='cms_h';$base=sps_admin_module_url($module,'catalogs'); ?>
<section class="content">
<?php if($error!==''): ?><p role="alert"><?=$h($error)?></p><?php endif; ?>
<?php if(!$vm) return; ?>
<nav class="core-inline"><a href="<?=$h(sps_admin_module_url($module))?>"><?=$h(cms_t('j0318'))?></a>
<a href="<?=$h(sps_admin_module_url($module,'add_block'))?>"><?=$h(cms_t('j0413'))?></a>
<a href="<?=$h(sps_admin_module_url($module,'classification'))?>"><?=$h(cms_t('j0281'))?></a></nav>
<h2><?=$h(cms_t('j0311'))?></h2>
<?php foreach([...$vm['catalogs'],['scope_key'=>'','title'=>'','public'=>0,'revision'=>0]] as $c): ?>
<details <?=$c['scope_key']===$vm['scope']||$c['scope_key']===''?'open':''?>><summary><?=$h($c['scope_key']!==''?$vm['options'][$c['scope_key']]:cms_t('j0313'))?></summary>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_catalog">
<input type="hidden" name="scope_key" value="<?=$h($c['scope_key'])?>"><input type="hidden" name="revision" value="<?=$h($c['revision'])?>">
<label><?=$h(cms_t('j0454'))?><input name="title" value="<?=$h($c['title'])?>" <?=$c['scope_key']==='catalog'?'':'required'?>></label>
<details><summary><?=$h(cms_t('j0473'))?></summary><div class="core-grid">
<?php foreach($vm['languages'] as $lang=>$name): ?><label><?=$h($name)?><input name="translations[<?=$h($lang)?>]" value="<?=$h($c['translations'][$lang]??'')?>"></label><?php endforeach; ?>
</div></details>
<label class="core-inline"><input type="checkbox" name="public" <?=$c['public']?'checked':''?>><?=$h(cms_t('j0317'))?></label>
<button><?=$h(cms_t('j0389'))?></button></form>
<?php if($c['scope_key']!==''): ?><p><a href="<?=$h($base.'&scope='.rawurlencode($c['scope_key']))?>"><?=$h(cms_t('j0318'))?></a></p><?php endif; ?>
<?php if($c['scope_key']!==''&&$c['scope_key']!=='catalog'): ?><form method="post" action="<?=$h($base)?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_catalog">
<input type="hidden" name="scope_key" value="<?=$h($c['scope_key'])?>"><input type="hidden" name="revision" value="<?=$h($c['revision'])?>">
<button><?=$h(cms_t('j0476'))?></button></form><?php endif; ?></details>
<?php endforeach; ?>
<h3><?=$h($vm['scope']==='unassigned'?cms_t('j0321'):$vm['options'][$vm['scope']])?> · <?=$h($vm['total'])?></h3>
<p><a href="<?=$h($base.'&scope=unassigned')?>"><?=$h(cms_t('j0321'))?></a></p>
<?php if(!$vm['items']): ?><p><?=$h(cms_t('j0396'))?></p><?php endif; ?>
<ul><?php foreach($vm['items'] as $item): ?><li><a href="<?=$h(sps_admin_module_url($module,'editor').'&id='.rawurlencode($item['id']))?>"><?=$h($item['title'])?></a> · <a href="<?=$h(sps_admin_module_url($module,'metadata').'&id='.rawurlencode($item['id']))?>"><?=$h(cms_t('j0282'))?></a></li><?php endforeach; ?></ul>
<nav class="core-inline"><?php if($vm['page']>1): ?><a href="<?=$h($base.'&scope='.$vm['scope'].'&p='.($vm['page']-1))?>">← <?=$h(cms_t('j0444'))?></a><?php endif; ?>
<?=$h($vm['page'])?> / <?=$h($vm['pages'])?>
<?php if($vm['page']<$vm['pages']): ?><a href="<?=$h($base.'&scope='.$vm['scope'].'&p='.($vm['page']+1))?>"><?=$h(cms_t('j0445'))?> →</a><?php endif; ?></nav>
</section>
