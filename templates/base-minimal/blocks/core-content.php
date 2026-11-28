<?php $m=$block['data'];$form=$m['form']; ?>
<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h(cms_t('previous'))?></a></p><?php endif; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php if(!$m['detail']&&$m['mode']==='table'): ?>
<div class="base-prose"><table><thead><tr><th><?=cms_h(cms_t('title'))?></th><th><?=cms_h(cms_t('content_types'))?></th><th><?=cms_h(cms_t('description'))?></th></tr></thead><tbody>
<?php foreach($m['items'] as $item): ?><tr><td><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a></td><td><?=cms_h($item['type_label'])?></td><td><?=cms_h($item['summary'])?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php else: ?>
<div class="<?=$m['mode']==='cards'&&!$m['detail']?'cms-content-cards':'cms-content-list'?>">
<?php foreach($m['items'] as $item): ?><article class="cms-material" lang="<?=cms_h($item['locale'])?>">
<h3><?php if($m['detail']): ?><?=cms_h($item['title'])?><?php else: ?><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a><?php endif; ?></h3>
<?php if($item['summary']!==''): ?><p><?=cms_h($item['summary'])?></p><?php endif; ?>
<?php if($m['detail']): ?><div class="base-prose"><?=$item['body']?></div>
<?php if($item['attributes']): ?><dl><?php foreach($item['attributes'] as $f): ?><dt><?=cms_h($f['title'])?></dt><dd class="cms-preserve"><?=cms_h($f['value'])?></dd><?php endforeach; ?></dl><?php endif; ?>
<?php endif; ?></article><?php endforeach; ?></div>
<?php endif; ?>
<?php if(!$m['detail']) require __DIR__.'/pagination.php'; ?>
<?php if($m['discussion']): ?><section id="block-<?=cms_h($block['id'])?>-comments">
<h3><?=cms_h(cms_t('content_comments'))?></h3>
<?php foreach($m['comments'] as $comment): ?><article class="cms-forum-post" id="block-<?=cms_h($block['id'])?>-comment-<?=cms_h($comment['id'])?>">
<small><?=cms_h($comment['author']??'—')?> · #<?=cms_h($comment['id'])?><?php if($comment['parent_id']!==null): ?> ↳ #<?=cms_h($comment['parent_id'])?><?php endif; ?></small><p class="cms-preserve"><?=cms_h($comment['body'])?></p></article><?php endforeach; ?>
<nav class="base-pager"><?php foreach($m['comment_links'] as $k=>$url): if($url!==null): ?><a href="<?=cms_h($url)?>"><?=cms_h(cms_t($k))?></a><?php endif; endforeach; ?></nav>
<?php if($form['allowed']): ?><form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="content_comment"><input type="hidden" name="entry_id" value="<?=cms_h($m['selected'])?>">
<label><?=cms_h(cms_t('content_reply_to'))?><select name="parent_id"><option value="">—</option><?php foreach($m['comments'] as $comment): ?><option value="<?=cms_h($comment['id'])?>">#<?=cms_h($comment['id'])?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="4" required></textarea></label><button><?=cms_h(cms_t('add'))?></button></form>
<?php endif; ?></section><?php endif; ?></section>
