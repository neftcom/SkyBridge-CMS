<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/modules/sps-expert/sections.php';
if (isset($URI[2])) {http_response_code(404);require DR.'/templates/404.html';exit;}
$group=$_GET['group'] ?? 'all';
if ($group==='all' || $group==='company') {
    $html='<div class="sps-doc-groups"><section><h2>Документы организации</h2>'.sps_site_documents('company').'</section>';
    foreach (['company'=>'Документы НТС, презентация и отзывы','laboratory'=>'Документы лаборатории','expertise'=>'Документы негосэкспертизы'] as $section=>$label)
        if ($link=sps_site_tab_link($section,'documents')) $html.='<p><a href="'.sps_site_h($link).'">'.sps_site_h($label).' →</a></p>';
    return $html.'</div>';
}
$owners=['council'=>'company','laboratory'=>'laboratory','expertise'=>'expertise'];
$owner=is_string($group)?($owners[$group] ?? ''):'';
if ($owner!=='' && sps_site_page_public($owner)) {
    $record=sps_article_read(sps_data_root().'/pages/page_'.$owner.'.dat');
    if (in_array('documents',array_column(sps_site_tabs($owner,$record),'id'),true)) {
        header('Location: /'.$owner.'?tab=documents',true,302);
        exit;
    }
}
http_response_code(404);require DR.'/templates/404.html';exit;
