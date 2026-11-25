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
	
echo '<p><a href="/sitemap.xml">Открыть карту сайта</a></p><p>Карта формируется из общедоступных страниц и карточек при каждом запросе. В редакторе страницы можно исключить весь раздел. Порядок верхнего меню меняется только в разделе «Меню сайта».</p></div>';
}

