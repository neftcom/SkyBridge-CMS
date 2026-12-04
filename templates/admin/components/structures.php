<?php $s=$vm['structures'];$tab=$s['tab'];$url=cms_structure_url($tab);$h='cms_h';$tr='cms_t';$blocks=$tab==='@blocks'; ?>
<?php if($s['selected']===null&&empty($vm['structure_tabs_in_chrome'])): ?><nav class="panel-subtabs structure-tabs" aria-label="<?=$h($tr('site_builder_sections'))?>">
<?php foreach($s['tabs'] as $key=>$label): ?><a href="<?=$h(cms_structure_url($key))?>" <?=$key===$tab?'aria-current="page"':''?>><?=$h($label)?></a><?php endforeach; ?>
</nav><?php endif; ?>
<?php if($tab==='@functions'): require __DIR__.'/structure-functions.php';return;endif; ?>
<?php if($s['selected']!==null): ?>
<?php if(empty($vm['structure_tabs_in_chrome'])): ?><p><a href="<?=$h($url)?>"><?=cms_admin_icon('back')?> <?=$h($tr('structure_back'))?></a></p><?php endif; ?>
<?php if(isset($vm['structure_review'])): $review=$vm['structure_review']; ?>
<section aria-live="polite"><p><?=$h($tr('structure_review_ready'))?></p>
<dl><dt><?=$h($tr('title'))?></dt><dd><?=$h($review['title'])?></dd>
<dt><?=$h($tr('structure_address'))?></dt><dd><code><?=$h($review['address'])?></code></dd>
<dt><?=$h($tr('content_view'))?></dt><dd><?=$h($s['editor']['views'][$review['view']])?></dd>
<dt><?=$h($tr('section_access'))?></dt><dd><?=$h($tr('scope_visibility_'.$review['visibility']))?></dd></dl></section>
<?php endif; ?>
<form method="post" action="<?=$h(cms_structure_url($tab,['section_uid'=>$s['selected']['id']]))?>" class="core-field-form">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="save_structure"><input type="hidden" name="section_uid" value="<?=$h($s['selected']['id'])?>">
<div class="structure-actions"><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button> <button type="submit" name="review" value="1"><?=$h($tr('structure_review'))?></button></div>
<?php $vm['builder']=$s['editor'];$vm['builder_single']=true;require __DIR__.'/site-builder.php'; ?>
</form>
<?php if(!empty($s['editor']['source_placements'])): ?>
<details><summary><?=$h($tr('structure_rebind_sources'))?></summary>
<p class="comment"><?=$h($tr('structure_rebind_help'))?></p>
<?php foreach($s['editor']['source_placements'] as $placement): ?>
<form method="post" action="<?=$h(cms_structure_url($tab,['section_uid'=>$s['selected']['id']]))?>" class="core-field-form">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'rebind_structure_sources','section_uid'=>$s['selected']['id'],'token'=>$s['selected']['token'],'block_id'=>$placement['id'],'revision'=>$placement['revision']])?>
<fieldset><legend><?=$h($placement['title'].' · #'.$placement['id'])?></legend>
<label><?=$h($tr('content_types'))?><?=cms_field_select('source_type',$s['sources']['types']+[$placement['type']=>$placement['type']],$placement['type'])?></label>
<label><?=$h($tr('catalog'))?><?=cms_field_select('source_catalog',$s['sources']['catalogs']+[$placement['set']=>$placement['set']],$placement['set'])?></label>
<label class="cms-check"><input type="checkbox" name="confirm" value="1" required> <?=$h($tr('structure_rebind_confirm'))?></label>
<button type="submit"><?=$h($tr('structure_rebind_sources'))?></button></fieldset></form>
<?php endforeach; ?></details><?php endif; ?>
<?php foreach($s['editor']['navigation']['groups']??[] as $g): ?>
<form method="post" id="nav-<?=$h($g['group_id'])?>" action="bloks.php?section_uid=<?=$h($s['selected']['id'])?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_view','group_id'=>$g['group_id'],'revision'=>$g['revision'],'section_uid'=>$s['selected']['id'],'builder'=>'1'])?>
</form><?php endforeach; ?>
<?php if($s['tab']==='forum'): ?>
<form id="forum-block-create" method="post" action="<?=$h(cms_structure_url($s['tab'],['section_uid'=>$s['selected']['id']]))?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'create_forum_block','section_uid'=>$s['selected']['id'],'token'=>$s['selected']['token']])?></form>
<form id="subforum-create" method="post" action="<?=$h(cms_structure_url($s['tab'],['section_uid'=>$s['selected']['id']]))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="create_subforum"><input type="hidden" name="section_uid" value="<?=$h($s['selected']['id'])?>"><input type="hidden" name="token" value="<?=$h($s['selected']['token'])?>"><input type="hidden" name="draft_key" value="sf_<?=bin2hex(random_bytes(16))?>">
</form><?php endif; ?>
<?php return; endif; ?>
<?php if($blocks||$s['draft']!==null): ?>
<p class="comment"><?=$h($tr('structure_create_off'))?></p>
<?php $creating=!empty($vm['error'])&&($_POST['act']??null)===($blocks?'create_structure_block':'create_structure'); ?>
<form method="post" action="<?=$h($url)?>" class="structure-create" data-structure-create<?=$creating?' data-structure-open':''?>>
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$blocks?'create_structure_block':'create_structure'?>">
<div class="structure-draft" id="structure-draft" data-structure-draft>
<label><?=$h($tr('title'))?><input name="title" required maxlength="4096" placeholder="<?=$h($tr('title'))?>" value="<?=$h($creating&&is_string($_POST['title']??null)?$_POST['title']:'')?>"></label>
<?php if($blocks): ?>
<label><?=$h($tr('structure_location'))?><select name="page_uid" required><?php foreach($s['pages'] as $uid=>$page): ?><option value="<?=$h($uid)?>"><?=$h($page['label'])?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('structure_block_kind'))?><select name="module_id"><?php foreach($s['blockTypes'] as $id=>$label): ?><option value="<?=$h($id)?>" <?=$id==='content-blocks'?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<?php else: ?><input type="hidden" name="preset" value="<?=$h($tab)?>">
<label><?=$h($tr('content_types'))?><?=cms_field_select('source_type',[''=>$tr('content_new_type')]+$s['sources']['types'],isset($s['sources']['types'][$tab])?$tab:'')?></label>
<label><?=$h($tr('catalog'))?><?=cms_field_select('source_catalog',[''=>$tr('catalog_new')]+$s['sources']['catalogs'],'')?></label>
<label><?=$h($tr('structure_address'))?><input name="address" required value="<?=$h($creating&&is_string($_POST['address']??null)?$_POST['address']:$s['draft']['address'])?>" placeholder="/community/forum · https://forum.example.test"></label>
<?php endif; ?></div><div class="structure-actions">
<button type="button" data-structure-add hidden aria-controls="structure-draft" aria-expanded="false"<?=cms_admin_icon_control('plus',$tr('structure_create'))?>><?=cms_admin_icon('plus')?></button>
<button type="submit" data-structure-save<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button>
</div></form>
<script type="module" src="/templates/admin/assets/site-builder.js?v=7"></script>
<?php endif; ?>
<div class="structure-table" tabindex="0" role="region" aria-label="<?=$h($s['tabs'][$tab])?>">
<table class="tables"><thead><tr><th scope="col"><?=$h($tr('title'))?></th><th scope="col"><?=$h($tr('structure_location'))?></th><th scope="col"><?=$h($tr('structure_address'))?></th><th scope="col"><?=$h($tr('structure_state'))?></th><th scope="col"><?=$h($tr('structure_actions'))?></th></tr></thead><tbody>
<?php foreach($s['rows'] as $r):
$rowBlock=$blocks||!empty($r['instance_block']);
$active=(bool)($rowBlock?$r['enabled']:$r['active']);$available=$rowBlock?$r['available']:(bool)$r['type_enabled'];
$public=$active&&$available&&($rowBlock?((bool)$r['published']&&(int)$r['access']===1&&($r['visibility']??'public')==='public'&&($r['public_route']??true)):((int)$r['page_access']===1&&$r['visibility']==='public'&&($r['placement_public']??true)));
$settings=$rowBlock?$r['settings_url']:cms_structure_url($tab,['section_uid'=>$r['id']]);
$identity=$rowBlock?['block_id'=>$r['id'],'revision'=>$r['revision']]:['section_uid'=>$r['id'],'token'=>$r['token']]; ?>
<tr><td><?php if($blocks): ?><?=$h($r['title'])?><?php else: ?><a href="<?=$h($settings)?>"><?=$h($r['title'])?></a><?php endif; ?></td><td><?=$h($r['location']??$tr('site'))?></td><td><?php if($public): ?><a href="<?=$h($r['address'])?>" target="_blank" rel="noopener"><?=$h($r['address'])?></a><?php else: ?><?=$h($r['address'])?><?php endif; ?></td>
<td><?=$h($tr($active?'enabled':'structure_off'))?><?php if(!$available): ?><small> · <?=$h($tr($rowBlock?'structure_not_available':'structure_type_disabled'))?></small><?php endif; ?></td>
<td><div class="structure-actions">
<?php if(!$rowBlock||($r['module_id']??'')==='@content'): ?><a href="<?=$h('core.php?view=section_access&placement_id='.(int)($rowBlock?$r['id']:$r['block_id']))?>"><?=$h($tr('placement_access_own'))?></a><?php endif; ?>
<?php if(!$rowBlock||$available): ?><a<?=cms_admin_icon_control('setting',$tr('settings').' — '.$r['title'])?> href="<?=$h($settings)?>"><?=cms_admin_icon('setting')?></a><?php endif; ?>
<form method="post" action="<?=$h($url)?>"><?=sps_admin_csrf_input()?><?php foreach($identity as $key=>$value): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<input type="hidden" name="act" value="<?=$rowBlock?'toggle_structure_block':'toggle_structure'?>"><input type="hidden" name="active" value="<?=$active?'0':'1'?>"><button type="submit"<?=cms_admin_icon_control($active?'eye-off':'eye',$tr($active?'structure_disable':'structure_enable').' — '.$r['title'])?> data-display="<?=$active?'on':'off'?>" <?=$active||$available?'':'disabled'?>><?=cms_admin_icon($active?'eye-off':'eye')?></button></form>
<details class="cms-icon-delete"><summary<?=cms_admin_icon_control('trash',$tr('delete').' — '.$r['title'])?>><?=cms_admin_icon('trash')?></summary><form method="post" action="<?=$h($url)?>"><?=sps_admin_csrf_input()?><?php foreach($identity as $key=>$value): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<input type="hidden" name="act" value="<?=$rowBlock?'delete_structure_block':'delete_structure'?>">
<label><input type="checkbox" name="confirm" value="1" required> <?=$h($tr($rowBlock?'structure_delete_block_confirm':'structure_delete_confirm'))?></label>
<button type="submit"<?=cms_admin_icon_control('check',$tr('delete').' — '.$r['title'])?>><?=cms_admin_icon('check')?></button></form></details>
</div></td></tr><?php endforeach; ?>
<?php if(!$s['rows']): ?><tr><td colspan="5"><?=$h($tr('empty'))?></td></tr><?php endif; ?>
</tbody></table></div>
