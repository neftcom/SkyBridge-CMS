<?php $m=$vm['management'];$h='cms_h';$tr='cms_t';if(!$m['types']) return;
require_once dirname(__DIR__).'/components/field-control.php';
$url=static fn(array $p)=>cms_local_path('/account.php?'.http_build_query($p+['manage_type'=>$m['key']],'','&',PHP_QUERY_RFC3986));
?>
<section class="cms-block"><h2><?=$h($tr('scope_manage'))?></h2>
<nav class="base-pager"><?php foreach($m['types'] as $key=>$type): ?><a href="<?=$h($url(['manage_type'=>$key]))?>" <?=$key===$m['key']?'aria-current="page"':''?>><?=$h($type['title'])?></a><?php endforeach; ?></nav>
<?php if($m['key']!==''): ?>
<h3><?=$h($m['title'])?></h3>
<?php if(!empty($_GET['saved'])): ?><p role="status"><?=$h($tr('saved'))?></p><?php endif; ?>
<?php if($type=$m['settings']): ?><details><summary><?=$h($tr('settings'))?></summary><form method="post" action="<?=$h($url([]))?>" class="base-form">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'scope_settings','manage_type'=>$m['key'],'type_revision'=>$type['revision'],'complete'=>'1'])?>
<?php foreach(cms_content_rule_labels() as $key=>$label): ?><label><?=$h($tr($label))?><?=cms_field_control($key,['type'=>'boolean','empty'=>false,'options'=>['0'=>$tr('no'),'1'=>$tr('yes')]],$type[$key]?'1':'0')?></label><?php endforeach; ?>
<?php if($placement=$m['submission_placement']??null): ?>
<?=cms_field_hidden(['block_id'=>$placement['id'],'block_revision'=>$placement['revision']])?>
<label><?=$h($tr('content_submit_here'))?><?=cms_field_control('accept_entries',['type'=>'boolean','empty'=>false,'options'=>['0'=>$tr('no'),'1'=>$tr('yes')]],$placement['accept_entries']?'1':'0')?></label>
<?php endif; ?><button><?=$h($tr('save'))?></button></form></details><?php endif; ?>
<?php endif; ?></section>
