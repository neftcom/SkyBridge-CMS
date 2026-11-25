<?php
if (!defined('DR')) {http_response_code(403);exit;}

if (!class_exists('System')) exit; // запрет прямого доступа
 
require_once __DIR__.'/profile.php';
require_once __DIR__.'/publications.php';
extract(sps_module_settings('experts')); 

if (in_array($MODULE_URI, ['/lukyanov-aleksandr-sergeevich','/mityashin-vyacheslav-aleksandrovich'], true)) {
    header('Location: /'.rawurlencode($URI[1]), true, 301); exit;
}
$page->headhtml.= '
<link href="/modules/experts/style.css" rel="stylesheet">
';

$return = '';

if($MODULE_URI == '/'){
$page->endhtml.= '
<script>
var more = document.querySelectorAll(\'.button-more\');
var btn=document.getElementById(\'btn\');
for (var i = 0; i < more.length; i++) {
more[i].addEventListener(\'click\', function() {
var showPerClick = '.$amt_experts.';   
var hidden = document.querySelectorAll(\'div.hidden\');
for (var i = 0; i < Math.min(showPerClick, hidden.length); i++) {
hidden[i].classList.add(\'item-'.$position_prev.'\');
hidden[i].classList.remove(\'hidden\');
var n=i+1;
if (!hidden[n]){btn.style.display = \'none\'; }
}
});
}
</script>';


	
	

$return .= '
<div class="list-experts">';
	
	$arr_file = file(DR.'/data/storage/module.experts/list.dat');
    $nom = count($arr_file);
	
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
	
	if($i > $amt_experts-1){
		$class = ' hidden';
	}else{
		$class = '';
	}
	
	$txt = file_get_contents(DR.'/data/storage/module.experts/prev-'.$cfg_file[0].'.dat');
	
	$return .= '
    <div class="item-'.$position_prev.''.$class.'">
        <div class="prev-block">
            
			    <a href="/'.$URI[1].'/'.$cfg_file[0].'">
			       '.sps_expert_photo($cfg_file[3],$cfg_file[1],'sps-list-portrait').'
                   <h3>'.$cfg_file[1].'</h3>
				   <h4>'.$cfg_file[2].'</h4>
				   ';
				   if($cfg_file[5] == 1){
					   $return .= '
					   <div class="txt">
					   '.$txt.'
					   </div>';}
			    $return .= '</a>
			
        </div>
    </div>
	';
    }
$return .= '
</div>
';

$return .= '<div id="btn" class="button-more"'.($nom < $amt_experts+1?' style="display:none;"':'').'>
    <button class="more">Показать еще</button>
</div>';

} else {
    $id=$URI[2] ?? '';
    $base='/'.rawurlencode($page->id).'/'.rawurlencode($id);
    $documents=$MODULE_URI==='/'.$id.'/documents';
    $row=System::validPath($id)?(sps_site_rows('experts')[$id] ?? []):[];
    $dir=DR.'/data/storage/module.experts/';
    if (!$row || (!$documents && $MODULE_URI!=='/'.$id) || !is_file($dir.'cfg-'.$id.'.dat')) {
        http_response_code(404);require DR.'/pages/404.html';exit;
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
        $return.=file_get_contents($dir.'prev-'.$id.'.dat');
        if (($cfg[8] ?? '')==='1') {
            $details='';
            foreach ([4=>'Квалификация',9=>'Должность',5=>'Направление экспертной деятельности'] as $key=>$label) {
                if (trim($cfg[$key] ?? '')!=='') $details.='<dt>'.$label.'</dt><dd>'.sps_site_h(sps_text($cfg[$key])).'</dd>';
            }
            if ($details!=='') $return.='<dl>'.$details.'</dl>';
        }
        $return.=sps_expert_publications_html($id);
    }
    $return.='</div></article>';
    if ($documents && str_contains($return,'data-scan')) {
        $return.='<section id="expert-preview" class="sps-scan" hidden aria-label="Просмотр документа"></section>';
        $page->endhtml.='<script defer src="/templates/sps-expert/scan.js"></script>';
    }
    $back=Page::menuPageVisible('company')?'/company?tab=specialists':'/'.rawurlencode($page->id);
    $return.='<p><a href="'.$back.'">Все специалисты</a></p>';
}
return $return;
