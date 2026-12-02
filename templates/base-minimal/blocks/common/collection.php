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
$lead=$view==='feed'&&($m['number']??1)===1;
foreach($m['items'] as $item) {
    $title=cms_theme_field($m,$view,$item,'title');$href=cms_h($item['href']);$image=cms_theme_field($m,$view,$item,'image');
    echo '<article class="cms-material '.($card===''?'':$card.' ').($lead?'cms-news-lead ':'').'cms-card-image-'.cms_h($image!==''?$layout['image_position']:'none').'"'.($plain?' lang="'.cms_h($item['locale'])."\">\n":'>');
    $lead=false;
    if ($image!=='') echo '<a class="cms-card-picture" href="'.$href.'">'.$image.'</a>';
    echo '<div class="cms-card-content">';
    if (in_array($view,['feed','blog'],true)) require __DIR__.'/meta.php';
    echo '<h3 lang="'.cms_h($item['title_locale']??$item['locale']).'"><a href="'.$href.'">'.$title.'</a></h3>';
    if ($plain) {
        echo "\n";
    }
    if (!in_array($view,['feed','blog'],true)) require __DIR__.'/meta.php';
    if ($view==='catalog') require __DIR__.'/content-attributes.php';
    if ($flags['summary']&&$item['summary']!=='') echo '<p'.($plain?'':' class="cms-record-summary"').' lang="'.cms_h($item['summary_locale']??$item['locale']).'">'.cms_theme_field($m,$view,$item,'summary').'</p>';
    if ($view!=='catalog') require __DIR__.'/content-attributes.php';
    if ($view==='blog') echo '<a href="'.$href.'" class="cms-read-link" aria-label="'.cms_h(cms_t('content_read').' — '.$item['title']).'">'.cms_h(cms_t('content_read')).'</a>';
    if ($view==='blog'&&isset($item['comments_href'])&&cms_content_output_enabled($layout,'blog','discussion'))
        echo ' <a class="cms-blog-comments" href="'.cms_h($item['comments_href']).'">'.cms_h(cms_t('content_comments')).' ('.(int)$item['comment_count'].')</a>';
    echo '</div></article>'.($plain?"\n":'');
}
echo "</div>\n";
