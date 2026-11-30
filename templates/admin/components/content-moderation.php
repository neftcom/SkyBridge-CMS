<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php'; ?>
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
<?=cms_field_hidden(['entry_id'=>$r['entry_id'],'comment_id'=>$r['comment_id'],'revision'=>$r['revision'],'queue_state'=>$q['state'],'queue_type'=>$q['type'],'queue_page'=>$q['number']])?>
<?=cms_content_moderation_controls($r)?>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save'))?></button></form></article><?php endforeach; ?>
<nav class="core-inline"><?php foreach(['previous'=>$q['number']-1,'next'=>$q['number']+1] as $label=>$n): if($n>=1&&$n<=$q['pages']): ?><a href="<?=$h($url(['p'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
