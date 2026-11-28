<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/site-templates.php';
require_once DR.'/system/site-profile.php';
if (sps_site_is_generic() || sps_site_theme_minimal()) {
    // Preserve explicitly saved values, but do not inject the company's brand,
    // address, verification codes or destination mailbox into a neutral site.
    foreach (['metaY','linkFavicon1','linkFavicon2','linkLogo','headerBanner','titrBanner','txtBtn','imgBanner1','imgBanner2',
        'address','numberPhone','emailAddress','mapsAPI','txtBtn2','blockUp','blockDown'] as $field)
        if (!isset($Config->$field)) $Config->$field='';
    return;
}

if(!isset($Config->metaY)) $Config->metaY = '<meta name="yandex-verification" content="54633c2abb85851b">';
if(!isset($Config->linkFavicon1)) $Config->linkFavicon1 = '/sps-favicon-1.png';
if(!isset($Config->linkFavicon2)) $Config->linkFavicon2 = '/favicon.svg';
if(!isset($Config->linkLogo)) $Config->linkLogo = '/templates/sps-expert/assets/images/sps-logo.webp';
if(!isset($Config->headerBanner)) $Config->headerBanner = 'Ставка на качество.';
if(!isset($Config->titrBanner)) $Config->titrBanner = 'Мы стремимся к высоким<br>стандартам в отрасли';
if(!isset($Config->txtBtn)) $Config->txtBtn = 'Получить консультацию';
if(!isset($Config->imgBanner1)) $Config->imgBanner1 = '/templates/sps-expert/assets/images/bg1.webp';
if(!isset($Config->imgBanner2)) $Config->imgBanner2 = '/templates/sps-expert/assets/images/bg11.webp';
if(!isset($Config->address)) $Config->address = '109028, г. Москва, вн.тер. г. Таганский, пер. Певческий, 4, стр.1, ком. 16 ';
if(!isset($Config->numberPhone)) $Config->numberPhone = '+7 (919) 871-32-96';
if(!isset($Config->emailAddress)) $Config->emailAddress = 'info@sps-expert.com';
if(!isset($Config->mapsAPI)) $Config->mapsAPI = '';
if(!isset($Config->txtBtn2)) $Config->txtBtn2 = 'Написать';
if(!isset($Config->blockUp)) $Config->blockUp = '';
if(!isset($Config->blockDown)) $Config->blockDown = '';

