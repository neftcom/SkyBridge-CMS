<?php
if (!defined('DR')) {http_response_code(403);exit;}
// The shared home layout supplies saved branding, banners, competency links,
// editorial tabs and the review. No copied or theme-specific content storage.
$services=sps_site_tab_link('company','services');
if (!$services && sps_site_page_public('services')) $services='/services';
$projects=sps_site_tab_link('publications','jobs');
$works=sps_feed_section('jobs');
if (!$projects && $works) $projects=sps_site_page_path($works->id);
$science=sps_feed_section('scientific');
$staff=sps_site_tab_link('company','specialists');
$staffPage=Page::find(sps_module_settings('experts')['id_page']);
$banner=sps_chrome_image($Config->imgBanner1 ?? '');
$mobileBanner=sps_chrome_image($Config->imgBanner2 ?? '');
$pool=sps_home_hero_custom($banner) || str_ends_with($banner,'?preset=1') || sps_home_hero_custom($mobileBanner) || str_ends_with($mobileBanner,'?preset=1')?[]:sps_home_hero_candidates(DR);
if (!in_array($hero,$pool,true)) $pool=[];
$otherPhotos=array_values(array_filter(sps_home_hero_candidates(DR),static fn($url)=>$url!==$hero));
$cards=[
    [$companyVisible?'/company':'','Компания','Опыт, компетенции, команда','company'],
    [$services,'Услуги','Инженерные и научно-технические решения','services'],
    [$projects,'Проекты','Выполненные работы и результаты','projects'],
    [sps_site_page_public('expertise')?'/expertise':'','Экспертиза','Проверка и обоснование решений','expertise']
];
$icons=[
    'company'=>'<circle cx="9" cy="7" r="3"/><path d="M2 20v-3a7 7 0 0 1 14 0v3M16 4a3 3 0 0 1 0 6m2 3a6 6 0 0 1 4 6v1"/>',
    'services'=>'<path d="M3 8h18M5 8v12m14-12v12M2 20h20M7 3h10v5H7zM10 12h4v8"/>',
    'projects'=>'<path d="m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5"/>',
    'expertise'=>'<path d="M5 3h10l4 4v14H5zM15 3v5h4M8 11h8m-8 4h4m1 3 3 3 6-7"/>'
];
$facts=[];
$recordCount=static function($section): int {
    $n=0;foreach (sps_records($section) as $record) ++$n;return $n;
};
if ($works) $facts[]=[$recordCount($works),'Работ в каталоге',$projects];
if ($science) $facts[]=[$recordCount($science),'Научных материалов',sps_site_tab_link('publications','scientific') ?: sps_site_page_path($science->id)];
if (sps_site_page_available($staffPage) && $staffPage->module==='experts')
    $facts[]=[$recordCount($staffPage),'Специалистов',$staff ?: sps_site_page_path($staffPage->id)];
if ($advantages) $facts[]=[count($advantages),'Компетенций',$services];
$headline=sps_text($Config->headerBanner ?? '');
if (in_array(rtrim($headline,'.'),['','Ставка на качество'],true))
    $headline='Комплексные инженерные решения для промышленных и горных объектов';
?>
<section class="sps-industrial-hero" aria-labelledby="home-hero-title" data-industrial-hero>
    <picture class="sps-industrial-hero-photo"><source media="(max-width: 700px)" srcset="<?=sps_site_h(sps_image_variant_url(str_replace(' ','%20',$mobileHero),'card'))?>"><img src="<?=sps_site_h(sps_image_variant_url($hero,'large'))?>" alt="" fetchpriority="high"></picture>
    <div class="sps-industrial-hero-wrap"><div class="sps-industrial-hero-copy">
        <p class="sps-industrial-kicker">Проектирование · Обследования · Экспертиза</p>
        <h1 id="home-hero-title"><?=sps_site_h($headline)?></h1>
        <p class="sps-industrial-lead"><?=sps_chrome_text(strip_tags($subtitle))?></p>
        <div class="sps-industrial-actions">
            <?php if ($services): ?><a class="sps-industrial-primary" href="<?=sps_site_h($services)?>">Наши услуги <span aria-hidden="true">→</span></a>
            <?php elseif (sps_site_page_public('contacts')): ?><a class="sps-industrial-primary" href="/contacts?topic=consultation"><?=sps_chrome_text(strip_tags($Config->txtBtn))?></a><?php endif;?>
            <?php if ($companyVisible): ?><a class="sps-industrial-secondary" href="/company">Компания</a><?php endif;?>
        </div>
    </div></div>
    <?php if (count($pool)>1): ?>
    <div class="sps-industrial-slide-controls" hidden data-industrial-controls>
        <div class="sps-industrial-slide-dots" role="group" aria-label="Изображения баннера">
            <?php foreach ($pool as $i=>$url): ?><button type="button" data-industrial-slide="<?=sps_site_h($url)?>" aria-label="Изображение <?=$i+1?> из <?=count($pool)?>" aria-pressed="<?=$url===$hero?'true':'false'?>"><span></span></button><?php endforeach;?>
        </div><button type="button" data-industrial-prev aria-label="Предыдущее изображение">‹</button><button type="button" data-industrial-next aria-label="Следующее изображение">›</button>
    </div><script src="/templates/sps-expert-industrial/hero.js?v=20261126-1" defer></script>
    <?php endif;?>
</section>
<div class="sps-industrial-home-body">
    <?php if ($advantages): ?><section aria-label="Наши компетенции" class="sps-industrial-competencies"><ul>
        <?php foreach ($advantages as $fields):
            [$id,$title,$icon]=array_pad($fields,3,'');
            if (trim($title)==='') continue;
            $icon=sps_chrome_image($icon);
            $link=$serviceLinks[sps_competence_anchor($id)] ?? '';
            if (!$link) $link=$services ?: ($companyVisible?'/company':'');
        ?><li><?php if ($link): ?><a href="<?=sps_site_h($link)?>"><?php else: ?><span><?php endif;?>
            <?php if ($icon): ?><img src="<?=sps_site_h(sps_image_variant_url($icon,'thumb'))?>" alt="" width="40" height="40"><?php endif;?>
            <span><?=sps_chrome_text(strip_tags($title))?></span>
        <?php if ($link): ?></a><?php else: ?></span><?php endif;?></li><?php endforeach;?>
    </ul></section><?php endif;?>
    <?php if (array_filter($cards,static fn($card)=>$card[0]!=='')): ?>
    <nav class="sps-industrial-card-grid" aria-label="Ключевые направления">
        <?php foreach ($cards as [$url,$label,$description,$kind]): if (!$url) continue;
            // Use only the dedicated homepage library. Never borrow publication
            // or section covers. The other two cards use line-art textures.
            $photo=$kind==='services'?($otherPhotos[0] ?? ''):($kind==='projects'?($otherPhotos[1] ?? ''):'');
        ?><a class="sps-industrial-card sps-industrial-card-<?=$kind?>" href="<?=sps_site_h($url)?>">
            <?php if ($photo): ?><img class="sps-industrial-card-photo" src="<?=sps_site_h($photo)?>" alt="" loading="lazy" decoding="async"><?php endif;?>
            <span class="sps-industrial-card-content"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?=$icons[$kind]?></svg>
            <strong><?=sps_site_h($label)?></strong><span><?=sps_site_h($description)?></span></span>
            <span class="sps-industrial-card-arrow" aria-hidden="true">→</span>
        </a><?php endforeach;?>
    </nav><?php endif;?>
    <?php if ($facts): ?><section class="sps-industrial-facts" aria-label="Опубликованные материалы и компетенции"><ul>
        <?php foreach ($facts as [$count,$label,$url]): ?><li><?php if ($url): ?><a href="<?=sps_site_h($url)?>"><?php else: ?><span><?php endif;?><strong><?=$count?></strong><span><?=sps_site_h($label)?></span><?php if ($url): ?></a><?php else: ?></span><?php endif;?></li><?php endforeach;?>
    </ul></section><?php endif;?>
    <div class="sps-industrial-terrain" aria-hidden="true"><svg viewBox="0 0 1200 70" preserveAspectRatio="none" fill="none" stroke="currentColor" stroke-width=".65">
        <path d="M0 51 70 31 149 45 230 15 315 29 395 6 480 38 557 23 640 47 735 12 830 37 912 19 1000 46 1090 24 1200 39 M0 58 70 38 149 51 230 24 315 36 395 15 480 45 557 30 640 54 735 22 830 45 912 28 1000 52 1090 32 1200 46 M0 65 70 45 149 58 230 34 315 45 395 25 480 52 557 38 640 61 735 32 830 53 912 38 1000 60 1090 42 1200 53"/>
        <path opacity=".55" d="M70 31 47 70M149 45 130 70M230 15 208 70M315 29 290 70M395 6 368 70M480 38 461 70M557 23 536 70M640 47 619 70M735 12 714 70M830 37 813 70M912 19 892 70M1000 46 978 70M1090 24 1070 70M1200 39 1170 70M0 70 70 31 130 70 230 15 290 70 395 6 461 70 557 23 619 70 735 12 813 70 912 19 978 70 1090 24 1170 70"/>
    </svg></div>
    <?php if ($reviewCard!==''): ?><section class="sps-home-reviews sps-industrial-reviews" aria-labelledby="sps-reviews"><div class="sps-row-heading"><h2 id="sps-reviews"><?=sps_site_h(sps_site_review_heading())?></h2><?php if ($reviewLink): ?><a href="<?=sps_site_h($reviewLink)?>">Все отзывы</a><?php endif;?></div><?=$reviewCard?></section><?php endif;?>
</div>
