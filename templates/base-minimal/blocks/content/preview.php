<?php
[$container,$card]=match($preview) {
    'blog'=>['cms-content-list cms-blog-list','cms-blog-preview'],
    'directory'=>['cms-content-list cms-directory','cms-directory-entry'],
    'catalog'=>['cms-content-cards cms-object-catalog','cms-object-card'],
    'feed'=>['cms-content-list cms-news-feed','cms-news-row']
};
?><div data-content-view="<?=$preview?>" class="<?=$container?> cms-content-width-<?=cms_h($layout['card_width'])?><?php if($preview==='catalog'): ?> cms-content-grid-<?=cms_h($layout['grid_columns'])?><?php endif; ?>">
<?php foreach($m['items'] as $item): ?><article class="cms-material <?=$card?> cms-card-image-<?=cms_h($item['image']!==''?$layout['image_position']:'none')?>"><?php if($item['image']!==''): ?><a class="cms-card-picture" href="<?=cms_h($item['href'])?>"><img class="cms-content-image" src="<?=cms_h($item['image'])?>" alt="<?=cms_h($item['title'])?>" loading="lazy" decoding="async"></a><?php endif; ?><div class="cms-card-content"><?php if($preview==='feed') require __DIR__.'/meta.php'; ?><h3 lang="<?=cms_h($item['title_locale']??$item['locale'])?>"><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['title'])?></a></h3><?php if($preview!=='feed') require __DIR__.'/meta.php'; ?><?php if($preview==='catalog') require __DIR__.'/record-fields.php'; ?><?php if($flags['summary']&&$item['summary']!==''): ?><p class="cms-record-summary" lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_h($item['summary'])?></p><?php endif; ?><?php if($preview!=='catalog') require __DIR__.'/record-fields.php'; ?><?php if($preview==='blog'): ?><a href="<?=cms_h($item['href'])?>" class="cms-read-link"><?=cms_h(cms_t('content_read'))?></a><?php endif; ?></div></article><?php endforeach; ?></div>
