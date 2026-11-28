<?php $m=$block['data'];$form=$m['form'];$tr=static fn($k)=>cms_mt('forum',$k); ?>
<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['topic']): $t=$m['topic']; ?>
<p><a href="<?=cms_h($m['back'])?>">← <?=cms_h($tr('topics'))?></a></p>
<article class="cms-forum-post" lang="<?=cms_h($t['locale'])?>"><h3><?=cms_h($t['title'])?></h3><small><?=cms_h($t['author']??$tr('deleted_user'))?> · <?=cms_h($t['date'])?></small><p class="cms-preserve"><?=cms_h($t['body'])?></p></article>
<?php foreach($m['items'] as $item): ?><article class="cms-forum-post" id="block-<?=cms_h($block['id'])?>-reply-<?=cms_h($item['id'])?>" lang="<?=cms_h($item['locale'])?>"><small><?=cms_h($item['author']??$tr('deleted_user'))?> · <?=cms_h($item['date'])?></small><p class="cms-preserve"><?=cms_h($item['body'])?></p></article><?php endforeach; ?>
<?php else: ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<ul class="cms-topic-list"><?php foreach($m['items'] as $item): ?><li><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a> <small><?=cms_h($item['author']??$tr('deleted_user'))?> · <?=cms_h($item['date'])?> · <?=cms_h($tr('replies'))?>: <?=cms_h($item['replies'])?></small></li><?php endforeach; ?></ul>
<?php endif; require __DIR__.'/pagination.php'; ?>
<?php if($form['allowed']&&(!$m['topic']||!$m['topic']['closed'])): ?>
<form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?>
<input type="hidden" name="act" value="<?=$m['topic']?'forum_reply':'forum_topic'?>">
<?php if($m['topic']): ?><input type="hidden" name="topic" value="<?=cms_h($m['topic']['id'])?>"><?php else: ?><label><?=cms_h(cms_t('title'))?><input name="title" required maxlength="1024"></label><?php endif; ?>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="4" required maxlength="65536"></textarea></label>
<button><?=cms_h($tr($m['topic']?'reply':'new_topic'))?></button></form>
<?php elseif(!$form['allowed']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p>
<?php else: ?><p><?=cms_h($tr('closed'))?></p><?php endif; ?>
</section>
