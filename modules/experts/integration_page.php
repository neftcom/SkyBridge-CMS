<?php
if (!defined('DR')) {http_response_code(403);exit;}

if (!class_exists('System')) exit; // запрет прямого доступа
 
require_once __DIR__.'/profile.php';
require_once __DIR__.'/publications.php';
extract(sps_module_settings('experts')); 

if (in_array($MODULE_URI, ['/lukyanov-aleksandr-sergeevich','/mityashin-vyacheslav-aleksandrovich'], true)) {
    header('Location: /'.rawurlencode($URI[1]), true, 301); exit;
}
$return = '';
if ($MODULE_URI==='/') {
    $rows=sps_module_display_rows(sps_site_rows('experts'),$people_order);
    $batch=max(1,(int)$amt_experts);
    $columns=max(1,min(4,(int)$position_prev));
    $return='<div class="sps-staff-list" style="--staff-columns:'.$columns.'">'.sps_site_people($page->id,array_slice($rows,0,$batch),true);
    if (count($rows)>$batch) {
        $return.='<details class="sps-fold"><summary>Все специалисты</summary>'.sps_site_people($page->id,array_slice($rows,$batch),true).'</details>';
    }
    $return.='</div>';
} else {
    $id=$URI[2] ?? '';
    $base='/'.rawurlencode($page->id).'/'.rawurlencode($id);
    $documents=$MODULE_URI==='/'.$id.'/documents';
    $row=System::validPath($id)?(sps_site_rows('experts')[$id] ?? []):[];
    $dir=sps_data_root().'/modules/experts/';
    if (!$row || (!$documents && $MODULE_URI!=='/'.$id) || !is_file($dir.'cfg-'.$id.'.dat') || !is_file($dir.'prev-'.$id.'.dat')) {
        http_response_code(404);require DR.'/templates/404.html';exit;
    }
    $cfg=sps_fields($dir.'cfg-'.$id.'.dat',['cfg_file'])['cfg_file'] ?? [];
    $name=sps_text($cfg[1] ?? '');$speciality=sps_text($cfg[2] ?? '');
    $page->clear();
    $page->name=$name;
    $page->title=($documents?'Документы · ':'').$name.'. '.$speciality;
    $page->description=$documents?'Свидетельства и аттестации специалиста '.$name:$name.'. '.$speciality;
    $page->keywords=$name;
    $photo=sps_expert_photo($cfg[3] ?? '',$name,'sps-portrait');
    $return='<article class="sps-profile'.($photo!==''?' with-photo':'').'">'.$photo.'<div class="sps-profile-copy"><nav class="sps-tabs" aria-label="Карточка специалиста"><a href="'.$base.'"'
        .(!$documents?' aria-current="page"':'').'>О специалисте</a><a href="'.$base.'/documents"'
        .($documents?' aria-current="page"':'').'>Документы</a></nav>';
    $return.='<p class="sps-position">'.sps_site_h($speciality).'</p>';
    if ($documents) {
        $return.=sps_expert_document_list(sps_expert_public_documents($row,$cfg));
    } else {
        $return.=sps_publication_local_media_html(sps_competence_public_html(file_get_contents($dir.'prev-'.$id.'.dat')));
        if (($cfg[8] ?? '')==='1') {
            $details='';
            foreach ([4=>'Квалификация',9=>'Должность',5=>'Направление экспертной деятельности'] as $key=>$label) {
                if (trim($cfg[$key] ?? '')!=='') $details.='<dt>'.$label.'</dt><dd>'.sps_site_h(sps_text($cfg[$key])).'</dd>';
            }
            if ($details!=='') $return.='<details class="sps-fold"><summary>Квалификация и направления деятельности</summary><dl>'.$details.'</dl></details>';
        }
        $return.=sps_expert_publications_html($id);
    }
    $return.='</div></article>';
    if ($documents && str_contains($return,'data-scan')) {
        $return.='<section id="expert-preview" class="sps-scan" hidden aria-label="Просмотр документа"></section>';
        if (!sps_site_theme_minimal()) $page->endhtml.='<script defer src="/templates/sps-expert/scan.js?v=20261126-2"></script>';
    }
    $back=sps_site_tab_link('company','specialists') ?: '/'.rawurlencode($page->id);
    $return.='<p><a href="'.$back.'">Все специалисты</a></p>';
}
return $return;
