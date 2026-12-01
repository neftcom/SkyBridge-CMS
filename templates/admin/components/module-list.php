<?php $tr='cms_t';$h='cms_h';$listUrl=sps_admin_module_group_url($group); ?>
<form method="get" action="modules.php" class="module-list-filter"><input type="hidden" name="group" value="<?=$h($group)?>">
<label><?=$h($tr('search'))?><input type="search" name="q" value="<?=$h($query)?>"></label>
<label><?=$h($tr('status'))?><select name="state"><?php foreach(['all'=>$tr('all'),'ready'=>$labels['ready'],'off'=>$labels['off'],'problem'=>$tr('settings_check_needed')] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$filter?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<button type="submit"<?=cms_admin_icon_control('search',$tr('find'))?>><?=cms_admin_icon('search')?></button></form>
<?php if(!$modulePage['items']): ?><p><?=$h($tr('empty'))?></p><?php endif; ?>
<?php if($modulePage['items']): ?><div class="table-scroll"><table class="tables module-catalog"><thead><tr><th scope="col"><?=$h($tr('name'))?></th><th scope="col"><?=$h($tr('status'))?></th><th scope="col"><?=$h($tr('actions'))?></th></tr></thead>
<?php foreach($groups as $purpose=>$caption): $items=sps_admin_module_list_rows($modulePage['items'],$purpose);if(!$items)continue; ?>
<tbody class="module-group"><?php if($group==='all'): ?><tr class="module-group-heading"><th scope="rowgroup" colspan="3"><?=$h($caption)?></th></tr><?php endif; ?>
<?php foreach($items as $key=>$row):
    $active=$row['requested']===true;$label=$labels[$row['state']];
    $toggle=$row['optional']&&$row['installed']&&$row['requested']!==null&&($active?empty($row['used_by']):(!$row['missing']&&!$row['extensions']&&empty($row['needs'])&&empty($row['dependency_error'])&&!in_array($row['schema']['status']??'',['update','error'],true)));
    $core=!empty($registry[$key]['core']);
    $info=$core?sps_admin_module_settings_url($key):'modules.php?act=info&module='.rawurlencode($key);
    $return=['return_group'=>$group,'return_state'=>$filter,'return_q'=>$query,'return_p'=>$modulePage['page']];
    $settings=$active?(sps_admin_module_settings_url($key)??$info):$info;
    $removeUrl=sps_admin_module_context_href($info.'&remove=1',$return);
    $info=sps_admin_module_context_href($info,$return);
    $settings=sps_admin_module_context_href($settings,$return);
?>
<tr><th scope="row"><a href="<?=$h($info)?>"><?=$h($row['title'])?></a></th>
<td><span class="module-state-label"><?=$h($label)?></span>
<?php foreach($connections[$key]??[] as $service): ?><div class="module-connection"><a href="<?=$h($service['url'])?>"><?=$h($service['title'])?></a><small><?=$h($service['state'])?></small></div><?php endforeach; ?></td>
<td><div class="module-state">
<?php if(!empty($row['needs'])||!empty($row['used_by'])||!empty($row['dependency_error'])): ?><a href="<?=$h($info)?>"><?=$h($tr($active&&$row['used_by']?'module_used_by':'module_needs'))?></a><?php endif; ?>
<?php if($toggle): ?>
<form method="post" action="<?=$h($listUrl)?>"><?=sps_admin_csrf_input()?><input type="hidden" name="module" value="<?=$h($key)?>"><input type="hidden" name="act" value="switch"><input type="hidden" name="enable" value="<?=$active?'0':'1'?>"><input type="hidden" name="return_group" value="<?=$h($group)?>"><input type="hidden" name="return_state" value="<?=$h($filter)?>"><input type="hidden" name="return_q" value="<?=$h($query)?>"><input type="hidden" name="return_p" value="<?=$h($modulePage['page'])?>"><button type="submit"<?=cms_admin_icon_control('power',$tr($active?'module_disable':'module_enable').' — '.$row['title'])?> aria-pressed="<?=$active?'true':'false'?>"><?=cms_admin_icon('power')?></button></form>
<?php elseif(!$core): ?><button type="button" disabled<?=cms_admin_icon_control('power',$row['optional']?$label:$tr('module_required'))?> aria-pressed="<?=$active?'true':'false'?>"><?=cms_admin_icon('power')?></button><?php endif; ?>
<a href="<?=$h($settings)?>"<?=cms_admin_icon_control('setting',$tr('settings').' — '.$row['title'])?>><?=cms_admin_icon('setting')?></a>
<?php if(!$core): ?><a href="<?=$h($removeUrl)?>"<?=cms_admin_icon_control('trash',$tr('module_remove_package').' — '.$row['title'])?>><?=cms_admin_icon('trash')?></a>
<?php endif; ?></div></td></tr><?php endforeach; ?></tbody><?php endforeach; ?></table></div><?php endif; ?>
<?php if($modulePage['pages']>1): ?><nav class="core-inline" aria-label="<?=$h($tr('pages'))?>"><?php foreach(['previous'=>$modulePage['page']-1,'next'=>$modulePage['page']+1] as $label=>$p): if($p<1||$p>$modulePage['pages'])continue; ?><a href="<?=$h('modules.php?'.http_build_query(['group'=>$group,'state'=>$filter,'q'=>$query,'p'=>$p]))?>"<?=cms_admin_icon_control($label==='previous'?'back':'right',$tr($label))?>><?=cms_admin_icon($label==='previous'?'back':'right')?></a><?php endforeach; ?> <small><?=$modulePage['page']?> / <?=$modulePage['pages']?></small></nav><?php endif; ?>
<p class="comment"><?=$h($tr('module_package_hint'))?></p>
