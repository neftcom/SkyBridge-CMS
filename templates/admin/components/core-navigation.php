<?php
$heading=cms_t($view);
$context=$panelLayout['context']??[];
$visibleLabels=[$context['title']??null,$context['tabs'][$context['active']??''][0]??null,$context['subtabs'][$context['subactive']??''][0]??null];
if(!in_array($view,['runtime','services','diagnostics','backups','editors','feed_catalog','rss','json_feed','search','sitemap','widgets','blocks'],true)&&!in_array($heading,$visibleLabels,true)): ?><h2><?=cms_h($heading)?></h2><?php endif; ?>
