<?php $m=$block['data'];if(isset($m['component'])) {require __DIR__.'/component.php';return;}$form=$m['form']; ?>
<section class="cms-block" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['feeds']??[]): ?><p class="cms-feed-links"><?php foreach($m['feeds'] as $format=>$href): ?><a href="<?=cms_h($href)?>" type="<?=$format==='rss'?'application/rss+xml':'application/feed+json'?>"><?=cms_h($format==='rss'?'RSS':'JSON Feed')?></a> <?php endforeach; ?></p><?php endif; ?>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h(cms_t('previous'))?></a></p><?php endif; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php $flags=$m['flags'];$layout=$m['layout'];$scroll=$m['detail']?'pages':$layout['navigation']; ?>
<div class="cms-content-window cms-content-window-<?=cms_h($scroll)?> cms-content-height-<?=cms_h($layout['scroll_height'])?>"<?php if($scroll!=='pages'): ?> tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"<?php endif; ?>>
<?php if(!$m['detail']&&$m['mode']==='table'): ?>
<div class="base-prose cms-content-table" tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"><table><thead><tr><th><?=cms_h(cms_t('title'))?></th><?php foreach(['type'=>'content_types','summary'=>'description','date'=>'material_type_date','author'=>'content_author'] as $flag=>$label): if($flags[$flag]): ?><th><?=cms_h(cms_t($label))?></th><?php endif; endforeach; ?><?php if($m['columns']): foreach($m['columns'] as $label): ?><th><?=cms_h($label)?></th><?php endforeach; elseif($m['group_attributes']): ?><th><?=cms_h(cms_t('material_fields'))?></th><?php endif; ?></tr></thead><tbody>
<?php foreach($m['items'] as $item): ?><tr><td lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a></td><?php if($flags['type']): ?><td><?=cms_h($item['type_label'])?></td><?php endif; ?><?php if($flags['summary']): ?><td lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_h($item['summary'])?></td><?php endif; ?><?php if($flags['date']): ?><td><?=cms_h($item['date'])?></td><?php endif; ?><?php if($flags['author']): ?><td><?=cms_h($item['author']??'—')?></td><?php endif; ?>
<?php if($m['columns']): foreach($m['columns'] as $key=>$label): ?><td><?php if(isset($item['attributes'][$key])): $f=$item['attributes'][$key];require __DIR__.'/content-field-value.php';endif; ?></td><?php endforeach; elseif($m['group_attributes']): ?><td><?php require __DIR__.'/content-attributes.php'; ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php else: ?>
<div class="<?=in_array($m['mode'],['cards','gallery'],true)&&!$m['detail']?'cms-content-cards':'cms-content-list'?> cms-content-width-<?=cms_h($layout['card_width'])?> cms-content-grid-<?=cms_h($layout['grid_columns'])?>">
<?php foreach($m['items'] as $item): ?><article class="cms-material cms-card-image-<?=cms_h($item['image']!==''?$layout['image_position']:'none')?>" lang="<?=cms_h($item['locale'])?>">
<?php if($item['image']!==''): ?><a class="cms-card-picture" href="<?=cms_h($item['href'])?>"><img class="cms-content-image" loading="lazy" decoding="async" src="<?=cms_h($item['image'])?>" alt="<?=cms_h($item['title'])?>"></a><?php endif; ?>
<div class="cms-card-content"><h3 lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?php if($m['detail']): ?><?=cms_h($item['title'])?><?php else: ?><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a><?php endif; ?></h3>
<?php if($flags['type']): ?><p><small><?=cms_h($item['type_label'])?></small></p><?php endif; ?>
<?php if($flags['date']||$flags['author']||$m['mode']==='forum'&&!$m['detail']): ?><p><small><?php if($flags['date']): ?><time datetime="<?=cms_h($item['date'])?>"><?=cms_h($item['date'])?></time> <?php endif; ?><?php if($flags['author']): ?><?=cms_h(cms_t('content_author'))?>: <?=cms_h($item['author']??'—')?> <?php endif; ?><?php if($m['mode']==='forum'&&!$m['detail']): ?><?=cms_h(cms_t('content_replies'))?>: <?=cms_h($item['replies'])?><?php endif; ?></small></p><?php endif; ?>
<?php if($flags['summary']&&$item['summary']!==''): ?><p lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_h($item['summary'])?></p><?php endif; ?>
<?php if($m['detail']): ?><div class="base-prose" lang="<?=cms_h($item['body_locale']??$item['locale'])?>"><?=$item['body']?></div><?php endif; ?>
<?php require __DIR__.'/content-attributes.php'; ?></div></article><?php endforeach; ?></div>
<?php endif; ?></div>
<?php if(!$m['detail']) require __DIR__.'/pagination.php'; ?>
<?php if($m['submission']): $sub=$m['submission']; ?><details><summary><?=cms_h(cms_t('content_new_entry'))?></summary><form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="content_submit"><input type="hidden" name="type_revision" value="<?=cms_h($sub['revision'])?>">
<label><?=cms_h(cms_t('title'))?><input name="title" required></label>
<label><?=cms_h(cms_t('description'))?><textarea name="summary" rows="2"></textarea></label>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="5" required></textarea></label>
<?php foreach($sub['fields'] as $key=>$field): ?><label><?=cms_h($field['title'])?><?=!$sub['pending']&&$field['required']?' *':''?>
<?php if(cms_content_choice_type($field['field_type'])): $choiceField=$field;$choiceKey=$key;$choiceValue='';$choiceLocale=cms_content_locale();require dirname(__DIR__,2).'/components/content-choice-input.php'; ?>
<?php elseif($field['field_type']==='textarea'): ?><textarea name="values[<?=cms_h($key)?>]"></textarea>
<?php elseif($field['field_type']==='boolean'): ?><select name="values[<?=cms_h($key)?>]"><option value="">—</option><option value="1"><?=cms_h(cms_t('yes'))?></option><option value="0"><?=cms_h(cms_t('no'))?></option></select>
<?php else: ?><input name="values[<?=cms_h($key)?>]" type="<?=cms_h(in_array($field['field_type'],['date','url','email'],true)?$field['field_type']:'text')?>">
<?php endif; ?></label><?php endforeach; ?>
<?php if($sub['pending']): ?><p><?=cms_h(cms_t('content_pending'))?></p><?php endif; ?>
<input type="hidden" name="complete" value="1"><button><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>
<?php if($m['login_submit']&&$m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?>
<?php if($m['discussion']): ?><section id="block-<?=cms_h($block['id'])?>-comments">
<h3><?=cms_h(cms_t('content_comments'))?></h3>
<?php foreach($m['comments'] as $comment): ?><article class="cms-forum-post" lang="<?=cms_h($comment['locale'])?>" id="block-<?=cms_h($block['id'])?>-comment-<?=cms_h($comment['id'])?>">
<small><?=cms_h($comment['author']??'—')?> · <?=cms_h($comment['date'])?> · #<?=cms_h($comment['id'])?><?php if($comment['parent_id']!==null): ?> ↳ #<?=cms_h($comment['parent_id'])?><?php endif; ?></small><p class="cms-preserve"><?=cms_h($comment['body'])?></p></article><?php endforeach; ?>
<nav class="base-pager"><?php foreach($m['comment_links'] as $k=>$url): if($url!==null): ?><a href="<?=cms_h($url)?>"><?=cms_h(cms_t($k))?></a><?php endif; endforeach; ?></nav>
<?php if($m['closed']): ?><p><?=cms_h(cms_t('content_closed'))?></p><?php elseif($form['allowed']): ?><form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="content_comment"><input type="hidden" name="entry_id" value="<?=cms_h($m['selected'])?>">
<label><?=cms_h(cms_t('content_reply_to'))?><select name="parent_id"><option value="">—</option><?php foreach($m['comments'] as $comment): ?><option value="<?=cms_h($comment['id'])?>">#<?=cms_h($comment['id'])?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="4" required></textarea></label><button><?=cms_h(cms_t('add'))?></button></form>
<?php elseif($m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?></section><?php endif; ?></section>
