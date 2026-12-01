<?php if (!$s['columns']): ?><p><?=$h($tr('empty'))?></p><?php return; endif; ?>
<div class="structure-table function-matrix" tabindex="0" aria-label="<?=$h($tr('structure_functions'))?>">
<table class="tables"><thead><tr><th scope="col"><?=$h($tr('structure_function'))?></th>
<?php foreach($s['columns'] as $uid=>$column): ?><th scope="col" id="column-<?=$h($uid)?>"><a href="<?=$h(cms_structure_url($column['preset'],['section_uid'=>$uid]))?>"><?=$h($column['title'])?></a><small><?=$h($column['address'])?></small></th><?php endforeach; ?>
</tr></thead><tbody>
<?php foreach($s['functions'] as $key=>$spec): $label=$spec['name']??$tr($spec['label']);if($spec['kind']==='input') $label=$tr('content_author_input').' · '.$label;$readOnly=in_array($spec['kind'],['required','field'],true); ?>
<tr><th scope="row" id="feature-<?=$h($key)?>"><?=$h($label)?></th>
<?php foreach($s['columns'] as $uid=>$column): $on=$column['states'][$key]; ?>
<td><?php if($readOnly): ?><span title="<?=$h($tr('structure_function_automatic'))?>"><?=$h($tr($on?'yes':'no'))?></span>
<?php elseif($spec['kind']==='input'): ?><select form="features-<?=$h($uid)?>" name="inputs[<?=$h($spec['field'])?>]" aria-labelledby="feature-<?=$h($key)?> column-<?=$h($uid)?>">
<?php foreach(['no','yes','content_required'] as $value=>$text): ?><option value="<?=$value?>" <?=$on===$value?'selected':''?>><?=$h($tr($text))?></option><?php endforeach; ?></select>
<?php else: ?><input type="checkbox"  form="features-<?=$h($uid)?>" name="features[<?=$h($key)?>]" value="1" aria-labelledby="feature-<?=$h($key)?> column-<?=$h($uid)?>"<?=$on?' checked':''?>><?php endif; ?></td>
<?php endforeach; ?></tr><?php endforeach; ?>
</tbody><tfoot><tr><th scope="row"><?=$h($tr('structure_actions'))?></th>
<?php foreach ($s['columns'] as $uid=>$column): ?><td><form method="post" id="features-<?=$h($uid)?>" action="<?=$h(cms_structure_url('@functions'))?>">
<?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'save_functions','section_uid'=>$uid,'token'=>$column['token'],'typical'=>$s['defaults_for']===$uid?'1':'0','complete'=>'1'])?>
<?php if($s['defaults_for']===$uid): ?><p role="status"><?=$h($tr('structure_defaults_preview'))?></p><?php endif; ?>
<button type="submit"><?=$h($tr('save'))?></button></form>
<a href="<?=$h(cms_structure_url('@functions',['defaults_for'=>$uid]))?>"><?=$h($tr('typical_restore'))?></a></td><?php endforeach; ?>
</tr></tfoot></table></div>
