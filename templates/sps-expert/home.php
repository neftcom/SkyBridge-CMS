<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/templates/sps-expert/chrome.php';
require_once DR.'/modules/sps-expert/sections.php';

$record=sps_article_read(sps_data_root().'/pages/page_'.$page->id.'.dat');
$tabs=sps_site_tabs($page->id,$record);
$active=sps_site_selected_tab($tabs);
if ($tabs && !$active) {http_response_code(404);require DR.'/templates/404.html';return;}
$canonical=sps_origin().sps_site_page_path($page->id);
$title=sps_text($page->title ?: $page->name);
if ($active && $active['id']!==$tabs[0]['id']) {
    $canonical.='?tab='.rawurlencode($active['id']);
    $title=$active['title'].' · '.$title;
}
$head=preg_replace('~<link\s+rel="canonical"[^>]*>~i','',$page->headhtml ?? '');
$images='/templates/sps-expert/assets/images/';
$hero=sps_chrome_image($Config->imgBanner1);
if ($hero==='' || $hero===$images.'bg1.webp') $hero=$images.'quarry.webp';
$mobileHero=sps_chrome_image($Config->imgBanner2);
if ($mobileHero==='' || $mobileHero===$images.'bg11.webp') $mobileHero=$hero;
$subtitle=preg_replace('~<br\s*/?>~i',' ',html_entity_decode($Config->titrBanner, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$advantages=file(sps_data_root().'/modules/advantages/list.dat',FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
// These six service anchors belong to the original competencies, independently of their display order.
$serviceLinks=['1708685541'=>1,'1708685878'=>2,'1708686030'=>3,'1708686079'=>4,'1708686124'=>5,'1708686158'=>6];
$reviewCard=sps_site_reviews(true);
// Revalidate a rotating homepage rather than serving a stale card.
if ($reviewCard!=='' && ($status ?? '')!=='admin' && !isset($_COOKIE['sps_admin']) && !isset($_COOKIE['sps_user']))
    header('Cache-Control: no-cache');
$companyVisible=sps_site_page_public('company');
$reviewLink=sps_site_page_public('reviews')?sps_site_page_path('reviews'):'';
ob_start();
$page->get_content();
// The original homepage starts its editable introduction with an H1.
$about=preg_replace('~<(/?)h1(?=[\s>])~i','<$1h2',trim(ob_get_clean()));
?>
<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=sps_chrome_text($title)?></title><link rel="canonical" href="<?=sps_site_h($canonical)?>">
<meta name="description" content="<?=sps_chrome_text($page->description)?>">
<meta name="keywords" content="<?=sps_chrome_text($page->keywords)?>">
<meta property="og:locale" content="ru_RU"><meta property="og:type" content="website">
<meta property="og:title" content="<?=sps_chrome_text($title)?>">
<meta property="og:site_name" content="<?=sps_chrome_text($page->header)?>">
<meta property="og:url" content="<?=sps_site_h($canonical)?>">
<link rel="icon" href="<?=sps_chrome_text(sps_chrome_image($Config->linkFavicon1))?>">
<link rel="icon" href="<?=sps_chrome_text(sps_chrome_image($Config->linkFavicon2))?>">
<?php echo $Config->metaY; echo $head; sps_site_head_assets(); echo $Config->blockUp; ?>
</head><body class="sps-home">
<?php sps_site_header($page,$Config); ?>
<main class="sps-home-main">
    <section class="sps-hero" aria-labelledby="home-hero-title">
        <div class="sps-hero-copy"><div>
            <h1 id="home-hero-title"><?=sps_chrome_text(strip_tags($Config->headerBanner))?></h1>
            <p><?=sps_chrome_text(strip_tags($subtitle))?></p>
            <?php if (sps_site_page_public('contacts')): ?><a class="sps-button" href="/contacts?topic=consultation"><?=sps_chrome_text(strip_tags($Config->txtBtn))?></a><?php endif;?>
        </div></div>
        <picture><source media="(max-width: 700px)" srcset="<?=sps_chrome_text(str_replace(' ','%20',$mobileHero))?>"><img src="<?=sps_chrome_text($hero)?>" alt="" fetchpriority="high"></picture>
    </section>
    <div class="sps-home-panels">
        <section aria-labelledby="sps-skills"><h2 id="sps-skills">Наши компетенции</h2>
            <ul class="sps-skills">
            <?php foreach ($advantages as $row):
                $fields=explode('^',$row);
                if (!sps_content_row_public('advantages',$fields)) continue;
                [$id, $title, $icon]=array_pad($fields,3,'');
                $icon=sps_chrome_image($icon);
                if (trim($title)==='') continue;
                $serviceLink=sps_site_tab_link('company','services',isset($serviceLinks[$id])?'service-'.$serviceLinks[$id]:'');
                if (!$serviceLink && sps_site_page_public('services')) $serviceLink='/services';
                if (!$serviceLink && $companyVisible) $serviceLink='/company';
            ?>
                <li><?php if ($serviceLink): ?><a href="<?=sps_site_h($serviceLink)?>"><?php else: ?><span class="sps-skill-label"><?php endif;?>
                    <?php if ($icon): ?><img src="<?=sps_chrome_text($icon)?>" width="44" height="44" alt=""><?php endif; ?>
                    <span><?=sps_chrome_text(strip_tags($title))?></span>
                <?php if ($serviceLink): ?></a><?php else: ?></span><?php endif;?></li>
            <?php endforeach; ?>
            </ul>
        </section>
        <?php if ($reviewCard!==''): ?>
        <section class="sps-home-reviews" aria-labelledby="sps-reviews"><div class="sps-row-heading">
            <h2 id="sps-reviews">Отзывы заказчиков</h2><?php if ($reviewLink): ?><a href="<?=sps_site_h($reviewLink)?>">Все отзывы</a><?php endif;?>
        </div><?=$reviewCard?></section>
        <?php endif; ?>
    </div>
    <?php if ($active): ?>
    <?=sps_site_tab_panel($page->id,$tabs,$active,$page->content)?>
    <?php elseif ($about!==''): ?>
    <details class="sps-home-more"><summary>О компании</summary><div class="sps-prose"><?=$about?></div></details>
    <?php endif; ?>
    <?php if (!$active) echo sps_site_render_blocks($record['page_blocks'] ?? []); ?>
</main>
<?php sps_site_footer($page); $page->get_endhtml(); echo $Config->blockDown; ?>
</body></html>
