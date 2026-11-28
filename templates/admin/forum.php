<?php $h='cms_h';$tr=static fn($k)=>cms_mt('forum',$k);$base='module.php?module=forum'; ?>
<section class="content"><h2><?=$h($tr('moderation'))?></h2>
<?php if($vm['notice']!==''): ?><p role="alert"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!isset($vm['csrf'])) return; ?>
<nav class="core-inline"><?php foreach(['pending','public','hidden'] as $state): ?><a href="<?=$h($base.'&state='.$state)?>" <?=$state===$vm['state']?'aria-current="page"':''?>><?=$h($tr($state))?></a><?php endforeach; ?> · <a href="core.php?view=blocks"><?=cms_h(cms_t('blocks'))?></a></nav>
<?php if(!$vm['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php foreach($vm['items'] as $item): ?><article class="cms-forum-post"><h3><?=$h($item['title'])?></h3><small><?=$h($item['board_key'])?> · <?=$h($item['author']??$tr('deleted_user'))?> · <?=$h($tr($item['kind']))?></small>
<p class="cms-preserve" lang="<?=$h($item['locale'])?>"><?=$h($item['body'])?></p>
<form class="core-inline" method="post" action="<?=$h($base.'&state='.$vm['state'])?>">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="moderate"><input type="hidden" name="kind" value="<?=$h($item['kind'])?>"><input type="hidden" name="record" value="<?=$h($item['id'])?>"><input type="hidden" name="revision" value="<?=$h($item['revision'])?>">
<select name="state"><?php foreach(['pending','public','hidden'] as $state): ?><option value="<?=$h($state)?>" <?=$state===$item['state']?'selected':''?>><?=$h($tr($state))?></option><?php endforeach; ?></select>
<?php if($item['kind']==='topic'): ?><label><input type="checkbox" name="closed" <?=$item['closed']?'checked':''?>><?=$h($tr('closed'))?></label><?php endif; ?><button><?=$h(cms_t('save'))?></button></form></article><?php endforeach; ?>
<nav class="core-inline"><?php if($vm['number']>1): ?><a href="<?=$h($base.'&state='.$vm['state'].'&p='.($vm['number']-1))?>">← <?=$h(cms_t('previous'))?></a><?php endif; ?><?=$h($vm['number'])?> / <?=$h($vm['pages'])?><?php if($vm['number']<$vm['pages']): ?><a href="<?=$h($base.'&state='.$vm['state'].'&p='.($vm['number']+1))?>"><?=$h(cms_t('next'))?> →</a><?php endif; ?></nav>
</section>
