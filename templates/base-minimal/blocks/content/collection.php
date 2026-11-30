<?php
// One collection renderer; the view selects presentation, never data access.
$plain=in_array($view,['list','cards'],true);
[$container,$card]=match($view) {
    'list'=>['cms-content-list',''], 'cards'=>['cms-content-cards',''],
    'blog'=>['cms-content-list cms-blog-list','cms-blog-preview'],
    'directory'=>['cms-content-list cms-directory','cms-directory-entry'],
    'catalog'=>['cms-content-cards cms-object-catalog','cms-object-card'],
    'feed'=>['cms-content-list cms-news-feed','cms-news-row']
};
$container.=' cms-content-width-'.cms_h($layout['card_width']);
if ($plain||$view==='catalog') $container.=' cms-content-grid-'.cms_h($layout['grid_columns']);
$kind=' data-content-view="'.cms_h($view).'"';$class=' class="'.$container.'"';
echo '<div'.($plain?$class.$kind:$kind.$class).">\n";
foreach($m['items'] as $item) {
    $title=cms_h($item['title']);$href=cms_h($item['href']);
    echo '<article class="cms-material '.($card===''?'':$card.' ').'cms-card-image-'.cms_h($item['image']!==''?$layout['image_position']:'none').'"'.($plain?' lang="'.cms_h($item['locale'])."\">\n":'>');
    if ($item['image']!=='') {
        $lazy=' loading="lazy" decoding="async"';
        echo '<a class="cms-card-picture" href="'.$href.'"><img class="cms-content-image"'.($plain?$lazy:'').' src="'.cms_h($item['image']).'" alt="'.$title.'"'.($plain?'':$lazy).'></a>';
    }
    echo '<div class="cms-card-content">';
    if ($view==='feed') require __DIR__.'/meta.php';
    echo '<h3 lang="'.cms_h($item['title_locale']??$item['locale']).'"><a href="'.$href.'">'.$title.'</a></h3>';
    if ($plain) {
        echo "\n";
        if ($flags['type']) echo '<p><small>'.cms_h($item['type_label']).'</small></p>';
        if ($flags['date']||$flags['author']) {
            echo '<p><small>';
            if ($flags['date']) echo '<time datetime="'.cms_h($item['date']).'">'.cms_h($item['date']).'</time> ';
            if ($flags['author']) echo cms_h(cms_t('content_author')).': '.cms_h($item['author']??'—').' ';
            echo '</small></p>';
        }
    } elseif ($view!=='feed') require __DIR__.'/meta.php';
    if ($view==='catalog') require __DIR__.'/record-fields.php';
    if ($flags['summary']&&$item['summary']!=='') echo '<p'.($plain?'':' class="cms-record-summary"').' lang="'.cms_h($item['summary_locale']??$item['locale']).'">'.cms_h($item['summary']).'</p>';
    if ($view!=='catalog') require __DIR__.'/record-fields.php';
    if ($view==='blog') echo '<a href="'.$href.'" class="cms-read-link">'.cms_h(cms_t('content_read')).'</a>';
    echo '</div></article>'.($plain?"\n":'');
}
echo "</div>\n";
