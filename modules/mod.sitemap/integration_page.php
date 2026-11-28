<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
if (!defined('DR')) {http_response_code(403);exit;}
 
if (!class_exists('System')) exit; // Запрет прямого доступа

extract(sps_module_settings('mod.sitemap'));

if($show_style == 0){
$page->headhtml.= '<style>'.cms_record_contents(DR.'/modules/mod.sitemap/style.css').'</style>';
}

$Page->clear(); // Очистили страницу

$return = '<div class="sitemap">';

require_once DR.'/modules/publication/catalog.php';
foreach (sps_sitemap_rows() as $entry) {
    $return.='<p><span class="'.($entry['child']?'circle2':'circle1').'"></span> <a class="stmp-link" href="'.sps_xml($entry['url']).'">'.sps_xml($entry['title']).'</a></p>';
}
$return .= '</div>';

return $return;
?>