<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
if (in_array($act,['cfg','addcfg'],true)) {
    require_once DR.'/system/admin-module-settings.php';
    sps_admin_module_settings_screen('mod.sitemap',$act);return;
}

if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_module_settings('mod.sitemap'));

if($act=='index'){
echo'

<div class="content">';
	
require_once DR.'/modules/publication/catalog.php';
$pages=0;$children=0;
foreach (sps_sitemap_rows() as $row) {if ($row['child']) ++$children;else ++$pages;}
echo '<h2>Состояние карты сайта</h2><p>Страниц: '.$pages.' · Вкладок и карточек: '.$children.' · Всего адресов: '.($pages+$children).'</p>';
echo '<p><a href="/sitemap.xml" target="_blank" rel="noopener">Открыть XML-карту сайта</a> · <a href="module.php?module=mod.sitemap&amp;act=cfg">Настроить состав</a></p><p>Карта формируется из доступных страниц и включенных категорий материалов. Исключение из карты не удаляет материал и не закрывает страницу. Порядок верхнего меню меняется в разделе «Меню сайта».</p></div>';
}

