<?php
$boards=[];$topicGroups=[];$up=null;
foreach($m['subforums']??[] as $node) {
    if($node['parent']) $up=$node;
    elseif($node['kind']==='category') $topicGroups[]=$node;
    else $boards[]=$node;
}
?>
<?php if($up): ?><a class="cms-board-up" href="<?=cms_h($up['href'])?>">↑ <?=cms_h($up['title'])?></a><?php endif; ?>
<?php foreach(['forum_subforums'=>$boards,'forum_topic_groups'=>$topicGroups] as $label=>$nodes): if(!$nodes)continue; ?>
<section class="cms-board" aria-label="<?=cms_h(cms_t($label))?>">
<header class="cms-board-head"><h3><?=cms_h(cms_t($label))?></h3><span><?=cms_h(cms_t('forum_topics_count'))?></span><span><?=cms_h(cms_t('forum_posts_count'))?></span><span><?=cms_h(cms_t('content_last_activity'))?></span></header>
<?php foreach($nodes as $node): ?><article class="cms-board-row">
<div class="cms-board-name"><h4><a href="<?=cms_h($node['href'])?>"><?=cms_h($node['title'])?></a></h4>
<?php if($node['children']): ?><ul><?php foreach($node['children'] as $child): ?><li><a href="<?=cms_h($child['href'])?>"><?=cms_h($child['title'])?></a></li><?php endforeach; ?></ul><?php endif; ?></div>
<div class="cms-board-count"><span><?=cms_h(cms_t('forum_topics_count'))?></span> <?=intval($node['topics'])?></div>
<div class="cms-board-count"><span><?=cms_h(cms_t('forum_posts_count'))?></span> <?=intval($node['posts'])?></div>
<div class="cms-board-latest"><?php if($last=$node['last']): ?><a href="<?=cms_h($last['href'])?>"><?=cms_h($last['title'])?></a><?php if($flags['date']||($flags['author']&&$last['author'])): ?><small><?php if($flags['date']): ?><?=cms_h($last['date'])?><?php endif; ?><?php if($flags['author']&&$last['author']): ?><?=$flags['date']?' · ':''?><?=cms_h($last['author'])?><?php endif; ?></small><?php endif; ?><?php else: ?><span><?=cms_h(cms_t('forum_no_posts'))?></span><?php endif; ?></div>
</article><?php endforeach; ?></section><?php endforeach; ?>
<?php if(!$m['items']): if(!$boards&&!$topicGroups): ?><p><?=cms_h(cms_t('forum_no_topics'))?></p><?php endif; return; endif; ?>
<?php $discuss=cms_content_output_enabled($layout,$m['mode'],'discussion'); ?><div data-content-view="forum" class="cms-content-table cms-forum-index" tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"><table><thead><tr><th scope="col"><?=cms_h(cms_t('content_topic'))?></th><?php if($discuss): ?><th scope="col"><?=cms_h(cms_t('content_replies'))?></th><?php endif; ?><?php if($discuss&&($flags['date']||$flags['author'])): ?><th scope="col"><?=cms_h(cms_t('content_last_activity'))?></th><?php endif; ?></tr></thead><tbody>
<?php foreach($m['items'] as $item): ?><tr><td><a class="cms-topic-title" href="<?=cms_h($item['href'])?>" lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'title')?></a>
<?php if(!empty($item['pinned'])): ?><small class="cms-topic-state"><?=cms_h(cms_t('forum_pinned'))?></small><?php endif; ?><?php if($discuss&&!empty($item['discussion_closed'])): ?><small class="cms-topic-state"><?=cms_h(cms_t('content_closed'))?></small><?php endif; ?>
<?php if($flags['summary']&&$item['summary']!==''): ?><p lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'summary')?></p><?php endif; ?>
<?php require dirname(__DIR__).'/common/meta.php';require dirname(__DIR__).'/common/content-attributes.php'; ?></td><?php if($discuss): ?><td class="cms-topic-count"><span class="cms-forum-label" aria-hidden="true"><?=cms_h(cms_t('content_replies'))?></span><?=cms_theme_field($m,$view,$item,'replies')?></td><?php endif; ?>

<?php if($discuss&&($flags['date']||$flags['author'])): ?><td class="cms-topic-activity"><span class="cms-forum-label" aria-hidden="true"><?=cms_h(cms_t('content_last_activity'))?></span><?php if(!empty($item['last_reply_href'])): ?><a href="<?=cms_h($item['last_reply_href'])?>" aria-label="<?=cms_h(cms_t('content_last_activity').' — '.$item['title'])?>"><?php endif; ?><?php if($flags['date']): ?><small><?=cms_h($item['last_activity']??$item['date'])?></small><?php endif; ?><?php if($flags['author']): ?><small><?=cms_h($item['last_author']??'—')?></small><?php endif; ?><?php if(!empty($item['last_reply_href'])): ?></a><?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
