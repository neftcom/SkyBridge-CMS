<?php $uiLocale=cms_ui_locale();$tr=static fn($key)=>cms_t($key,$uiLocale);
$scope=$s['selected']?['section_uid'=>$s['selected']['id']]:[];?>
<?php if (!$scope): ?><details><summary><?=$h($tr('site').' · '.$tr('structure_functions'))?></summary>
<form method="post" class="core-field-form" action="<?=$h(cms_structure_url('@functions'))?>"><?=sps_admin_csrf_input()?>
<?php $labels=['auto'=>'structure_function_automatic','1'=>'yes','0'=>'no','deny'=>'blocked']; foreach($s['functions'] as $key=>$spec): if(!$spec['site_modes'])continue; ?>
<label><?=$h($spec['name']??$tr($spec['label']))?><select name="policy[<?=$h($key)?>]">
<?php foreach($spec['site_modes'] as $mode): ?><option value="<?=$h($mode)?>" <?=($s['policy'][$key]??'auto')===$mode?'selected':''?>><?=$h($tr($labels[$mode]))?></option><?php endforeach; ?>
</select></label><?php endforeach; ?>
<?=cms_field_hidden(['act'=>'save_policy','catalog'=>$s['catalog_token'],'complete'=>'1'])?><button><?=$h($tr('save'))?></button>
</form></details><?php endif; ?>
<?php if (!$s['columns']): ?><p><?=$h($tr('empty'))?></p><?php return; endif; ?>
<div class="structure-table function-matrix" tabindex="0" aria-label="<?=$h($tr('structure_functions'))?>">
<table class="tables"><thead><tr><th scope="col"><?=$h($tr('structure_function'))?></th>
<?php foreach($s['columns'] as $uid=>$column): ?><th scope="col" id="column-<?=$h($uid)?>"><a href="<?=$h(cms_structure_url($column['preset'],['section_uid'=>$uid]))?>"><?=$h($column['title'])?></a><small><?=$h($column['address'])?></small></th><?php endforeach; ?>
</tr></thead><tbody>
<?php foreach($s['functions'] as $key=>$spec): $label=$spec['name']??$tr($spec['label']);if($spec['kind']==='input') $label=$tr('content_author_input').' · '.$label; ?>
<tr><th scope="row" id="feature-<?=$h($key)?>"><?=$h($label)?></th>
<?php foreach($s['columns'] as $uid=>$column): $on=$column['states'][$key];$blocked=cms_structure_function_blocked($key,$spec,$column,$s['policy']); ?>
<td><?php if($blocked!==null): ?><span><?=$h($tr($blocked))?></span>
<?php elseif(!$spec['section_modes']): ?><span title="<?=$h($tr('structure_function_automatic'))?>"><?=$h($tr($on?'yes':'no'))?></span>
<?php elseif(count($spec['section_modes'])>2): ?>
<?php $labels=['auto'=>'structure_function_automatic','0'=>'no','1'=>'yes','2'=>'content_required'];
$value=match(true) {
    $spec['kind']==='input'=>(string)$on,
    $s['defaults_for']===$uid=>'auto',
    $spec['kind']==='feed'=>cms_content_feed_local_modes($column)[$key],
    in_array($spec['kind'],['module','provider'],true)=>$column['module_output'][$key]??'auto',
    default=>$column[$key]??'auto'
}; ?>
<select form="features-<?=$h($uid)?>" name="features[<?=$h($key)?>]" aria-labelledby="feature-<?=$h($key)?> column-<?=$h($uid)?>">
<?php foreach($spec['section_modes'] as $mode): ?><option value="<?=$h($mode)?>" <?=(string)$mode===$value?'selected':''?>><?=$h($tr($labels[$mode]))?></option><?php endforeach; ?></select>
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
