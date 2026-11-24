<?php
if (!class_exists('System')) exit; // запрет прямого доступа

$MODULE = basename(__DIR__);

extract(sps_fields(__DIR__.'/cfg.dat',['idPage','amt_events','name_rss','description_rss','amt_rss']));

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

if($MODULE_URI == '/'){
	
$page->headhtml.= '
<link href="/modules/'.$MODULE.'/style.css" rel="stylesheet">
<link rel="canonical" href="'.$protocol.'://'.SERVER.'/'.$URI[1].'">
';

$page->endhtml.= '
<script>
var more = document.querySelectorAll(\'.button-more\');
var btn=document.getElementById(\'btn\');
for (var i = 0; i < more.length; i++) {
more[i].addEventListener(\'click\', function() {
var showPerClick = '.$amt_events.';   
var hidden = document.querySelectorAll(\'div.hidden\');
for (var i = 0; i < Math.min(showPerClick, hidden.length); i++) {
hidden[i].classList.add(\'news_item\');
hidden[i].classList.remove(\'hidden\');
n=i+1;
if (!hidden[n]){btn.style.display = \'none\'; }
}
});
}
</script>';	


$return = '
<div class="events_list">
';
	
    $arr_file = file(DR.'/data/storage/module.events/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	
	if($nom > 0){
	
	for($i=0;$i<$nom ;$i++){
    $nom_file = trim($arr_file[$i]);
    extract(sps_fields(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat',['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss','data_event','last_edit_date','title_event','keywords_event','description_event']));
	
	if($i > $amt_events-1){
		$class = ' hidden';
	}else{
		$class = '';
	}


    $return .= '
	<div class="events_item'.$class.'">
		<h2>'.$name_event.'</h2>';
		if(trim($link_img) && $link_img !== '/modules/events/default.jpg'){$return .= '<p class="prev-img"><img src="'.$link_img.'" alt=""></p>
		';}
		$return .= '
		<p>'.file_get_contents(DR.'/data/storage/module.events/content_'.$nom_file.'.dat').'</p>
		';
		if(trim($link_file)){$return .= '<p class="link-file"><a href="'.$link_file.'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
		if(trim($link_source)){$return .= '<p class="link-source"><a href="'.$link_source.'" target="_blank">Ссылка</a> <span>»</span></p>
		';}
	$return .= '</div>';

    }
$return .= '
<div id="btn" class="button-more"'.($nom < $amt_events+1?' style="display:none;"':'').'>
    <button class="more">Показать еще</button>
</div>
';
    }else{
$return .= '<p>Записей нет.</p>';		
	}

$return .= '</div>';	
	
}elseif(isset($URI[2]) && System::validPath($URI[2]) && $MODULE_URI == '/'.$URI[2]){
	
if(file_exists(DR.'/data/storage/module.events/cfg_'.$URI[2].'.dat')){	
extract(sps_fields(DR.'/data/storage/module.events/cfg_'.$URI[2].'.dat',['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss','data_event','last_edit_date','title_event','keywords_event','description_event']));	
}else{
header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	
}

$page->headhtml.= '
<link href="/modules/'.$MODULE.'/style.css" rel="stylesheet">
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'/'.$URI[2].'">';

if(isset($URI[2])){$page->clear();}

$page->title = trim($title_event) !== '' ? $title_event : $name_event;
$page->name = $name_event;
$page->description = $description_event;
$page->keywords = $keywords_event;


$return .= '<div class="events_page">
        <h2>'.$name_event.'</h2>
        <p class="img"><img src="'.$link_img.'" alt=""></p>
		<p>'.file_get_contents(DR.'/data/storage/module.events/content_'.$URI[2].'.dat').'</p>
		';	
        if(trim($link_file)){$return .= '<p class="link-file"><a href="'.$link_file.'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
		if(trim($link_source)){$return .= '<p class="link-source"><a href="'.$link_source.'" target="_blank">Ссылка</a> <span>»</span></p>'
		;}
$return .= '</div>';
}

if(isset($URI[3]) || (isset($URI[2]) && !System::validPath($URI[2]))){
header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();
}	

return $return;
?>