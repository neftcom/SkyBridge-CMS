<?php $lib=$vm['component_library'];$options=cms_component_options();$placedPage=$_GET['page_uid']??''; ?>
<p><?=$h($tr('component_library_help'))?> <a href="core.php?view=content_records"><?=$h($tr('content_records'))?></a> · <a href="core.php?view=content_types"><?=$h($tr('content_types'))?></a></p>
<form method="get" class="core-inline"><input type="hidden" name="view" value="components"><label><?=$h($tr('find'))?><input type="search" name="q" value="<?=$h($lib['q'])?>"></label><button><?=$h($tr('find'))?></button></form>
<?php if(!$lib['items']): ?><p><?=$h($tr('empty'))?></p><?php endif; ?>
<?php if(isset($_GET['placed'])&&is_string($placedPage)&&isset($vm['pages'][$placedPage])): ?>
<p><a href="<?=$h('core.php?'.http_build_query(['view'=>'blocks','page_uid'=>$placedPage],'','&',PHP_QUERY_RFC3986))?>"><?=$h($tr('blocks'))?></a></p>
<?php endif; ?>
<?php foreach($lib['items'] as $row): ?>
<details>
<summary><?=$h($row['title'])?> · <?=$h($tr('content_'.$row['state']))?> · <?=$h($tr('component_placements'))?>: <?=$h($row['placements'])?></summary>
<p><code><?=$h($row['entry_id'])?></code> · <a href="<?=$h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$row['type_key'],'entry_id'=>$row['entry_id']],'','&',PHP_QUERY_RFC3986))?>"><?=$h($tr('edit'))?></a></p>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="place_component"><input type="hidden" name="entry_id" value="<?=$h($row['entry_id'])?>"><input type="hidden" name="revision" value="<?=$h($row['revision'])?>">
<label><?=$h($tr('choose_page'))?><select name="page_uid" required><option value=""></option><?php foreach($vm['pages'] as $uid=>$page): ?><option value="<?=$h($uid)?>"><?=$h($page['label'])?></option><?php endforeach; ?></select></label>
<div class="component-editor-options">
<?php foreach(['direction','align','gap','variant','size'] as $setting): ?>
<label><?=$h($tr('component_'.$setting))?><select name="component_<?=$h($setting)?>"><option value=""><?=$h($tr('component_inherit'))?></option>
<?php foreach($options[$setting] as $choice): ?><option value="<?=$h($choice)?>"><?=$h($tr('component_value_'.$choice))?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<label><?=$h($tr('component_color'))?><input name="component_color" placeholder="<?=$h($tr('component_inherit'))?>" pattern="#[a-fA-F0-9]{6}" maxlength="7"></label>
</div>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('component_place'))?></button></form>
</details>
<?php endforeach; ?>
<nav class="core-inline"><?php foreach(['previous'=>$lib['number']-1,'next'=>$lib['number']+1] as $label=>$n): if($n>=1&&$n<=$lib['pages']): ?><a href="<?=$h('core.php?'.http_build_query(['view'=>'components','q'=>$lib['q'],'p'=>$n],'','&',PHP_QUERY_RFC3986))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
