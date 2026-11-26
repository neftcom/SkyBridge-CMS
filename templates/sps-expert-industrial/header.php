<?php
if (!defined('DR')) {http_response_code(403);exit;}
$phone=sps_text($Config->numberPhone ?? '');
$tel=preg_replace('/[^0-9+]/','',$phone);
$email=sps_text($Config->emailAddress ?? '');
$contact=sps_site_page_public('contacts');
$search=!Page::exists('search') || sps_site_page_public('search');
ob_start();$page->get_menu('li');$menu=ob_get_clean();
?>
<a class="sps-skip" href="#sps-page-content">К содержанию</a>
<header class="sps-masthead sps-industrial-header" id="sps-masthead">
    <div class="sps-industrial-top">
        <a class="sps-brand" href="/"><img src="<?=sps_chrome_text($logo)?>" alt="<?=sps_chrome_text($Config->header ?? 'СПС-Экспертиза')?> — главная"></a>
        <span class="sps-industrial-descriptor">Инженерные решения<br>и экспертиза промышленных объектов</span>
        <div class="sps-industrial-contacts">
            <?php if (preg_match('/^\+?[0-9]{5,20}$/D',$tel)): ?>
            <a href="tel:<?=sps_site_h($tel)?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M7 3 4 4c-3 3 1 10 5 14s9 5 11 2l1-3-5-3-2 3c-4-2-6-4-7-7l3-2Z"/></svg><?=sps_site_h($phone)?></a>
            <?php endif;?>
            <?php if (filter_var($email,FILTER_VALIDATE_EMAIL)): ?>
            <a href="mailto:<?=sps_site_h($email)?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3 6 9 7 9-7"/></svg><?=sps_site_h($email)?></a>
            <?php endif;?>
            <?php if ($search): ?><a class="sps-industrial-search" href="/search" aria-label="Поиск"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></a><?php endif;?>
        </div>
        <button type="button" hidden class="sps-menu-button" aria-expanded="false" aria-controls="sps-primary">Меню</button>
    </div>
    <nav class="sps-industrial-nav" id="sps-primary" aria-label="Основное меню"><div class="sps-industrial-nav-row"><ul>
        <?php if (!str_contains($menu,'href="/"')): ?><li><a href="/"<?=$page->id===$Config->indexPage?' class="active" aria-current="page"':''?>>Главная</a></li><?php endif;?>
        <?=$menu?>
        <?php if ($search && !Page::exists('search')): ?><li><a href="/search"<?=$page->id==='search'?' class="active" aria-current="page"':''?>>Поиск</a></li><?php endif;?>
    </ul><?php if ($contact): ?><a class="sps-industrial-request" href="/contacts?topic=consultation">Отправить запрос <span aria-hidden="true">→</span></a><?php endif;?></div></nav>
</header>
<div id="sps-page-content" tabindex="-1"></div>
