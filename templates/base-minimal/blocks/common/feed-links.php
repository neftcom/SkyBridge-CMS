<?php if($m['feeds']??[]): ?><div class="cms-feed-links">
<?php foreach($m['feeds'] as $format=>$href): if(!in_array($format,['rss','json'],true))continue;$label=$format==='rss'?'RSS':'JSON Feed'; ?>
<a class="cms-channel-link" href="<?=cms_h($href)?>" type="<?=$format==='rss'?'application/rss+xml':'application/feed+json'?>" aria-label="<?=$label?>" title="<?=$label?>"><svg aria-hidden="true" focusable="false" width="21" height="21"><use href="/templates/<?=cms_h(basename(dirname(__DIR__,2)))?>/components/icons/channels.svg#<?=$format?>"/></svg></a>
<?php endforeach; ?></div><?php endif; ?>
