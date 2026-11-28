<?php $c=$vm['content_model'];$q=$c['queue'];$url=static fn(array $p)=>$base.'&'.http_build_query($p+['ctype'=>$q['type'],'state'=>$q['state']],'','&',PHP_QUERY_RFC3986); ?>
<h3><?=$h($tr('content_moderation'))?> · <?=$h($q['total'])?></h3>
<form method="get" class="core-inline"><input type="hidden" name="view" value="content_moderation">
<label><?=$h($tr('content_types'))?><select name="ctype"><option value=""><?=$h($tr('all'))?></option><?php foreach($c['types'] as $k=>$t): ?><option value="<?=$h($k)?>" <?=$k===$q['type']?'selected':''?>><?=$h(cms_content_type_title($t))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('status'))?><select name="state"><?php foreach(['pending','published','hidden'] as $s): ?><option value="<?=$h($s)?>" <?=$s===$q['state']?'selected':''?>><?=$h($tr('content_'.$s))?></option><?php endforeach; ?></select></label><button><?=$h($tr('find'))?></button></form>
<?php if(!$q['items']): ?><p><?=$h($tr('empty'))?></p><?php endif; ?>
<?php foreach($q['items'] as $r): ?><article class="cms-forum-post">
<h4><a href="<?=$h($r['href'])?>"><?=$h($r['title'])?></a></h4>
<small><?=$h(cms_content_type_title($c['types'][$r['type_key']]))?> · <?=$h($tr($r['kind']==='entry'?'content_records':'content_comments'))?> · <?=$h($r['author']??'—')?> · <?=$h($r['date'])?></small>
<p class="cms-preserve" lang="<?=$h($r['locale'])?>"><?=$h($r['preview'])?></p>
<form method="post" class="core-inline" action="<?=$h($base)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="<?=$r['kind']==='entry'?'moderate_entry':'moderate_comment'?>">
<input type="hidden" name="entry_id" value="<?=$h($r['entry_id'])?>"><input type="hidden" name="comment_id" value="<?=$h($r['comment_id'])?>"><input type="hidden" name="revision" value="<?=$h($r['revision'])?>">
<input type="hidden" name="queue_state" value="<?=$h($q['state'])?>"><input type="hidden" name="queue_type" value="<?=$h($q['type'])?>"><input type="hidden" name="queue_page" value="<?=$h($q['number'])?>">
<label><?=$h($tr('status'))?><select name="state"><?php foreach(['pending','published','hidden'] as $s): ?><option value="<?=$h($s)?>" <?=($r['state']===$s||$r['state']==='archived'&&$s==='hidden')?'selected':''?>><?=$h($tr('content_'.$s))?></option><?php endforeach; ?></select></label>
<?php if($r['kind']==='entry'): ?><label><input type="checkbox" name="discussion_closed" <?=$r['discussion_closed']?'checked':''?>><?=$h($tr('content_closed'))?></label><?php endif; ?>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save'))?></button></form></article><?php endforeach; ?>
<nav class="core-inline"><?php foreach(['previous'=>$q['number']-1,'next'=>$q['number']+1] as $label=>$n): if($n>=1&&$n<=$q['pages']): ?><a href="<?=$h($url(['p'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
