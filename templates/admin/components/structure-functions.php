<?php $uiLocale=cms_ui_locale();$texts=[];
// The same labels repeat in every structure column. This render-local memo
// holds only localized strings, never permissions, policy or saved modes.
$tr=static function($key) use($uiLocale,&$texts) {return $texts[$key]??=cms_t($key,$uiLocale);};
$scope=$s['selected']?['section_uid'=>$s['selected']['id']]:[];
// Global discovery settings have one navigation owner. Scoped settings
// remain in the structure's own function matrix.
$visibleFunctions=$scope?$s['functions']:array_diff_key($s['functions'],array_fill_keys(['rss','json','search_index','sitemap','feed_attachments'],true)); ?>
<?php if (!$scope): ?><div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=$h($tr('structure_functions'))?>">
<details <?=!empty($vm['error'])&&($_POST['act']??'')==='save_policy'?'open':''?>><summary><?=$h($tr('admin_site_defaults'))?></summary>
<form method="post" class="core-field-form" action="<?=$h(cms_structure_url('@functions'))?>"><?=sps_admin_csrf_input()?>
<?php $labels=['auto'=>'structure_function_automatic','1'=>'yes','0'=>'no','deny'=>'blocked']; foreach(array_diff_key($visibleFunctions,cms_admin_widget_specs($s['functions'])) as $key=>$spec): if(!$spec['site_modes'])continue; ?>
<label><?=$h($spec['name']??$tr($spec['label']))?><select name="policy[<?=$h($key)?>]">
<?php foreach($spec['site_modes'] as $mode): ?><option value="<?=$h($mode)?>" <?=($s['policy'][$key]??'auto')===$mode?'selected':''?>><?=$h($tr($labels[$mode]))?></option><?php endforeach; ?>
</select></label><?php endforeach; ?>
<?=cms_field_hidden(['act'=>'save_policy','catalog'=>$s['catalog_token'],'complete'=>'1'])?><button><?=$h($tr('save'))?></button>
</form></details>
<details <?=!empty($vm['error'])&&($_POST['act']??'')==='save_policy'?'':'open'?>><summary><?=$h($tr('site_builder_sections').' · '.$tr('structure_functions'))?></summary>
<?php endif; ?>
<?php if (!$s['columns']): ?><p><?=$h($tr('empty'))?></p><?php else: ?>
<div class="structure-table function-matrix" tabindex="0" aria-label="<?=$h($tr('structure_functions'))?>">
<table class="tables"><thead><tr><th scope="col"><?=$h($tr('structure_function'))?></th>
<?php foreach($s['columns'] as $uid=>$column): ?><th scope="col" id="column-<?=$h($uid)?>"><?=$h($column['title'])?><small><?=$h($column['address'])?></small></th><?php endforeach; ?>
</tr></thead><tbody>
<?php foreach($visibleFunctions as $key=>$spec): $label=$spec['name']??$tr($spec['label']);if($spec['kind']==='input') $label=$tr('content_author_input').' · '.$label; ?>
<tr><th scope="row" id="feature-<?=$h($key)?>"><?=$h($label)?></th>
<?php foreach($s['columns'] as $uid=>$column): $on=$column['matrix']['states'][$key];$blocked=$column['matrix']['blocked'][$key]; ?>
<td><?php if($blocked!==null): ?><span><?=$h($tr($blocked))?></span>
<?php elseif(!$spec['section_modes']): ?><span title="<?=$h($tr('structure_function_automatic'))?>"><?=$h($tr($on?'yes':'no'))?></span>
<?php elseif(count($spec['section_modes'])>2): ?>
<?php $labels=['auto'=>'structure_function_automatic','0'=>'no','1'=>'yes','2'=>'content_required'];
$value=$column['matrix']['modes'][$key]; ?>
<select form="features-<?=$h($uid)?>" name="features[<?=$h($key)?>]" aria-labelledby="feature-<?=$h($key)?> column-<?=$h($uid)?>">
<?php foreach($spec['section_modes'] as $mode): ?><option value="<?=$h($mode)?>" <?=(string)$mode===$value?'selected':''?>><?=$h($tr($labels[$mode]))?><?=$mode==='auto'&&$value==='auto'?' · '.$h($tr($on?'yes':'no')):''?></option><?php endforeach; ?></select>
<?php else: ?><input type="hidden" form="features-<?=$h($uid)?>" name="features[<?=$h($key)?>]" value="0">
<input type="checkbox" form="features-<?=$h($uid)?>" name="features[<?=$h($key)?>]" value="1" aria-labelledby="feature-<?=$h($key)?> column-<?=$h($uid)?>"<?=$on?' checked':''?>><?php endif; ?></td>
<?php endforeach; ?></tr><?php endforeach; ?>
</tbody><tfoot><tr><th scope="row"><?=$h($tr('structure_actions'))?></th>
<?php foreach ($s['columns'] as $uid=>$column): ?><td><form method="post" id="features-<?=$h($uid)?>" action="<?=$h(cms_structure_url('@functions',$scope))?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_functions','section_uid'=>$uid,'token'=>$column['token'],'catalog'=>$s['catalog_token'],'complete'=>'1'])?>
<?php if($s['defaults_for']===$uid): ?><p role="status"><?=$h($tr('structure_defaults_preview'))?></p><?php endif; ?>
<button type="submit"><?=$h($tr('save'))?></button></form>
<a href="<?=$h(cms_structure_url('@functions',$scope+['defaults_for'=>$uid]))?>"><?=$h($tr('typical_restore'))?></a></td><?php endforeach; ?>
</tr></tfoot></table></div>

<?php endif; if(!$scope): ?></details></div><?php endif; ?>
