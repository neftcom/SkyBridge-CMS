<?php if($m['discussion']): ?><section id="block-<?=cms_h($block['id'])?>-comments">
<h3><?=cms_h(cms_t($m['mode']==='forum'?'content_replies':'content_comments'))?></h3>
<?php foreach($m['comments'] as $comment): ?><article class="<?=$m['mode']==='forum'?'cms-forum-post cms-thread-post':'cms-forum-post'?>" lang="<?=cms_h($comment['locale'])?>" id="block-<?=cms_h($block['id'])?>-comment-<?=cms_h($comment['id'])?>">
<header class="cms-post-meta"><strong><?=cms_h($comment['author']??'—')?></strong><small><?=cms_h($comment['date'])?> · #<?=cms_h($comment['id'])?><?php if($comment['parent_id']!==null): ?> ↳ #<?=cms_h($comment['parent_id'])?><?php endif; ?></small></header><div class="cms-post-body">
<?php if(($comment['quote_body']??null)!==null): ?><blockquote lang="<?=cms_h($comment['quote_locale'])?>"><small><?=cms_h($comment['quote_author']??'—')?> · #<?=cms_h($comment['parent_id'])?></small><p class="cms-preserve"><?=cms_h($comment['quote_body'])?></p></blockquote><?php endif; ?>
<p class="cms-preserve"><?=cms_h($comment['body'])?></p></div></article><?php endforeach; ?>
<nav class="base-pager"><?php foreach($m['comment_links'] as $k=>$url): if($url!==null): ?><a href="<?=cms_h($url)?>"><?=cms_h(cms_t($k))?></a><?php endif; endforeach; ?></nav>
<?php if($m['closed']): ?><p><?=cms_h(cms_t('content_closed'))?></p><?php elseif($form['allowed']): ?><form action="/block-action.php" method="post" class="base-form">
<?php require dirname(__DIR__).'/action-fields.php'; ?><input type="hidden" name="act" value="content_comment"><input type="hidden" name="entry_id" value="<?=cms_h($m['selected'])?>">
<label><?=cms_h(cms_t('content_reply_to'))?><select name="parent_id"><option value="">—</option><?php foreach($m['comments'] as $comment): ?><option value="<?=cms_h($comment['id'])?>">#<?=cms_h($comment['id'])?></option><?php endforeach; ?></select></label>
<?php require_once dirname(__DIR__,3).'/components/field-control.php';$replyFields=cms_content_input_fields(4);$replyFields['body']['rows']=4;echo cms_content_input_controls($replyFields); ?><button><?=cms_h(cms_t($m['mode']==='forum'?'content_reply':'add'))?></button></form>
<?php elseif($m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?></section><?php endif; ?>
