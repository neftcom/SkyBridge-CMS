<?php
require_once dirname(__DIR__).'/sps-expert/sections.php';
require_once dirname(__DIR__,2).'/system/public-media.php';

function sps_expert_documents($row,$cfg) {
    $column=trim($row[7] ?? '');
    if ($column!=='') return json_decode(rawurldecode($column),true,512,JSON_THROW_ON_ERROR);
    $number=sps_text($cfg[6] ?? '');$period=sps_text($cfg[7] ?? '');
    if ($number==='' && $period==='') return [];
    return [['title'=>'Квалификационный аттестат','number'=>$number,'period'=>$period,'file'=>'','visible'=>($cfg[8] ?? '')==='1']];
}

function sps_expert_public_documents($row,$cfg) {
    return array_filter(sps_expert_documents($row,$cfg),static fn($doc)=>$doc['visible']);
}

function sps_expert_photo($value,$name,$class='') {
    $img=sps_site_file_url($value);
    if (str_starts_with($img,'/files/')) $img=sps_public_media_file($img,['jpg','jpeg','png','webp','gif']);
    if ($img==='') return '';
    return '<img class="'.sps_site_h($class).'" src="'.sps_site_h($img).'" alt="'.sps_site_h(sps_text($name)).'" width="300" height="300" loading="lazy">';
}

function sps_expert_document_list($docs) {
    if (!$docs) return '<p>Документы специалиста пока не опубликованы.</p>';
    $html='<ul class="sps-credentials">';
    foreach ($docs as $doc) {
        $html.='<li><strong>'.sps_site_h($doc['title']).'</strong>';
        if ($doc['number']!=='') $html.='<div>Номер документа · '.sps_site_h($doc['number']).'</div>';
        if ($doc['period']!=='') $html.='<div>Срок действия · '.sps_site_h($doc['period']).'</div>';
        $file=sps_public_media_file($doc['file'],['pdf','jpg','jpeg','png','webp','gif']);
        if ($file!=='') $html.='<a data-scan="'.sps_site_h($doc['title']).'" href="'.sps_site_h($file).'">Посмотреть скан</a>';
        $html.='</li>';
    }
    return $html.'</ul>';
}

function sps_expert_revision($id,$row) {
    $dir=sps_data_root().'/modules/experts/';
    return hash('sha256',json_encode([$row,hash_file('sha256',$dir.'cfg-'.$id.'.dat'),
        hash_file('sha256',$dir.'prev-'.$id.'.dat')],JSON_THROW_ON_ERROR));
}
