<?php $m=$vm['management'];$h='cms_h';$tr='cms_t';if(!$m['types']&&!$m['placements']) return;
require_once dirname(__DIR__).'/components/field-control.php';
$url=static fn(array $p)=>cms_ui_path('/account.php?'.http_build_query(['tab'=>'structures']+$p,'','&',PHP_QUERY_RFC3986));
?>
<section class="cms-block"><h2><?=$h($tr('scope_manage'))?></h2>
<?php if($m['types']): ?><h3><?=$h($tr('content_types'))?></h3>
<nav class="base-pager"><?php foreach($m['types'] as $key=>$type): ?><a href="<?=$h($url(['manage_type'=>$key]))?>" <?=$key===$m['key']?'aria-current="page"':''?>><?=$h($type['title'])?></a><?php endforeach; ?></nav><?php endif; ?>
<?php if($m['placements']): ?><h3><?=$h($tr('admin_placements'))?></h3>
<nav class="base-pager"><?php foreach($m['placements'] as $id=>$p): ?><a href="<?=$h($url(['manage_block'=>$id]))?>" <?=$id===$m['block_id']?'aria-current="page"':''?>><?=$h($p['title'].' — '.$p['address'])?></a><?php endforeach; ?></nav><?php endif; ?>
<?php if($m['key']!==''||$m['block_id']): ?><h3><?=$h($m['title'])?></h3>
<?php if(!empty($_GET['saved'])): ?><p role="status"><?=$h($tr('saved'))?></p><?php endif; ?>
<?php if($type=$m['settings']): ?><form method="post" action="<?=$h($url(['manage_type'=>$m['key']]))?>" class="base-form">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'scope_settings','manage_type'=>$m['key'],'type_revision'=>$type['revision'],'complete'=>'1'])?>
<?php foreach(cms_content_rule_labels() as $key=>$label): ?><label><?=$h($tr($label))?><?=cms_field_control($key,['type'=>'boolean','empty'=>false,'options'=>['0'=>$tr('no'),'1'=>$tr('yes')]],$type[$key]?'1':'0')?></label><?php endforeach; ?>
<button><?=$h($tr('save'))?></button></form>
<?php if(!empty($m['ai_evidence'])): $e=$m['ai_evidence']; ?>
<details><summary><?=$h($tr('ai_selected_evidence'))?></summary>
<p><?=$h($tr('ai_selected_schema_help'))?></p>
<textarea rows="10" readonly aria-label="<?=$h($tr('ai_selected_evidence'))?>"><?=$h(json_encode($e['result'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES))?></textarea>
<label><?=$h($tr('ai_selected_receipt'))?><textarea rows="4" readonly><?=$h(json_encode($e['receipt'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?></textarea></label>
</details><?php endif; ?>
<?php endif; ?>
<?php if($placement=$m['placement']): ?><form method="post" action="<?=$h($url(['manage_block'=>$placement['id']]))?>" class="base-form">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'scope_placement_settings','complete'=>'1','block_id'=>$placement['id'],'block_revision'=>$placement['revision']])?>
<label><?=$h($tr('content_submit_here'))?><?=cms_field_control('accept_entries',['type'=>'boolean','empty'=>false,'options'=>['0'=>$tr('no'),'1'=>$tr('yes')]],$placement['accept_entries']?'1':'0')?></label>
<button><?=$h($tr('save'))?></button></form><?php endif; ?>
<?php endif; ?></section>
