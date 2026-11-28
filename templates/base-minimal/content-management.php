<?php $m=$vm['management'];$h='cms_h';$tr='cms_t';if(!$m['types']) return;
$url=static fn(array $p)=>cms_local_path('/account.php?'.http_build_query($p+['manage_type'=>$m['key']],'','&',PHP_QUERY_RFC3986));
?>
<section class="cms-block"><h2><?=$h($tr('scope_manage'))?></h2>
<nav class="base-pager"><?php foreach($m['types'] as $key=>$type): ?><a href="<?=$h($url(['manage_type'=>$key]))?>" <?=$key===$m['key']?'aria-current="page"':''?>><?=$h($type['title'])?></a><?php endforeach; ?></nav>
<?php if($m['key']!==''): ?>
<h3><?=$h($m['title'])?></h3>
<?php if(!empty($_GET['saved'])): ?><p role="status"><?=$h($tr('saved'))?></p><?php endif; ?>
<?php if($type=$m['settings']): ?><details><summary><?=$h($tr('settings'))?></summary><form method="post" action="<?=$h($url([]))?>" class="base-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="scope_settings"><input type="hidden" name="manage_type" value="<?=$h($m['key'])?>"><input type="hidden" name="type_revision" value="<?=$h($type['revision'])?>"><input type="hidden" name="complete" value="1">
<?php foreach(['comments'=>'content_comments','moderated'=>'content_moderated','allow_create'=>'content_allow_create','submit_moderated'=>'content_submit_moderated'] as $key=>$label): ?><label><?=$h($tr($label))?><select name="<?=$h($key)?>"><option value="0" <?=$type[$key]?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$type[$key]?'selected':''?>><?=$h($tr('yes'))?></option></select></label><?php endforeach; ?><button><?=$h($tr('save'))?></button></form></details><?php endif; ?>
<?php if($q=$m['queue']): ?>
<h3><?=$h($tr('content_moderation'))?> · <?=$h($q['total'])?></h3>
<nav class="base-pager"><?php foreach(['pending','published','hidden'] as $state): ?><a href="<?=$h($url(['state'=>$state]))?>"><?=$h($tr('content_'.$state))?></a><?php endforeach; ?></nav>
<?php foreach($q['items'] as $r): ?><article class="cms-forum-post"><h4><?=$h($r['title'])?></h4><small><?=$h($r['author']??'—')?> · <?=$h($tr($r['kind']==='entry'?'content_records':'content_comments'))?></small><p class="cms-preserve"><?=$h($r['preview'])?></p>
<form class="base-form" method="post" action="<?=$h($url(['state'=>$q['state']]))?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="<?=$r['kind']==='entry'?'scope_moderate_entry':'scope_moderate_comment'?>"><input type="hidden" name="manage_type" value="<?=$h($m['key'])?>"><input type="hidden" name="entry_id" value="<?=$h($r['entry_id'])?>"><input type="hidden" name="comment_id" value="<?=$h($r['comment_id'])?>"><input type="hidden" name="revision" value="<?=$h($r['revision'])?>"><input type="hidden" name="queue_state" value="<?=$h($q['state'])?>"><input type="hidden" name="complete" value="1">
<label><?=$h($tr('status'))?><select name="state"><?php foreach(['pending','published','hidden'] as $s): ?><option value="<?=$h($s)?>" <?=($r['state']===$s||$r['state']==='archived'&&$s==='hidden')?'selected':''?>><?=$h($tr('content_'.$s))?></option><?php endforeach; ?></select></label>
<?php if($r['kind']==='entry'): ?><label><input type="checkbox" name="discussion_closed" <?=$r['discussion_closed']?'checked':''?>><?=$h($tr('content_closed'))?></label><?php endif; ?><button><?=$h($tr('save'))?></button></form></article><?php endforeach; ?>
<nav class="base-pager"><?php foreach(['previous'=>$q['number']-1,'next'=>$q['number']+1] as $label=>$n): if($n>=1&&$n<=$q['pages']): ?><a href="<?=$h($url(['state'=>$q['state'],'p'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
<?php endif; ?>
<?php if($entries=$m['entries']): ?><h3><?=$h($tr('content_records'))?> · <?=$h($entries['total'])?></h3>
<ul><?php foreach($entries['items'] as $r): ?><li><a href="<?=$h($url(['entry_id'=>$r['entry_id']]))?>"><?=$h($r['title'])?></a> · <?=$h($tr('content_'.$r['state']))?></li><?php endforeach; ?></ul>
<nav class="base-pager"><?php foreach(['previous'=>$entries['number']-1,'next'=>$entries['number']+1] as $label=>$n): if($n>=1&&$n<=$entries['pages']): ?><a href="<?=$h($url(['p'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
<?php if($e=$m['entry']): ?><form action="<?=$h($url(['entry_id'=>$e['entry_id']]))?>" method="post" class="base-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="scope_edit_entry"><input type="hidden" name="manage_type" value="<?=$h($m['key'])?>"><input type="hidden" name="entry_id" value="<?=$h($e['entry_id'])?>"><input type="hidden" name="revision" value="<?=$h($e['revision'])?>"><input type="hidden" name="type_revision" value="<?=$h($m['type_revision'])?>"><input type="hidden" name="complete" value="1">
<label><?=$h($tr('title'))?><input name="title" required value="<?=$h($e['title'])?>"></label><label><?=$h($tr('description'))?><textarea name="summary"><?=$h($e['summary'])?></textarea></label><label><?=$h($tr('body'))?> (HTML)<textarea name="body" rows="10"><?=$h($e['body'])?></textarea></label>
<?php foreach($m['fields'] as $key=>$f): ?><label><?=$h($f['title'])?><?php if(cms_content_choice_type($f['field_type'])): $choiceField=$f;$choiceKey=$key;$choiceValue=$m['values'][$key]??'';$choiceLocale=cms_content_locale();require dirname(__DIR__).'/components/content-choice-input.php';else: ?><textarea name="values[<?=$h($key)?>]" rows="2"><?=$h($m['values'][$key]??'')?></textarea><?php endif; ?></label><?php endforeach; ?>
<button><?=$h($tr('save'))?></button></form><?php endif; endif; ?>
<?php endif; ?></section>
