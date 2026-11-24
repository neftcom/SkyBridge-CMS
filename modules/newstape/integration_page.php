<?php
if (!class_exists('System')) exit; // запрет прямого доступа

require_once __DIR__.'/attachments.php';
extract(sps_fields(__DIR__.'/cfg.dat',['idPage','amt_news','name_rss','description_rss','amt_rss']));

$ERROR = 1;
 
$page->headhtml.= '
<link href="/modules/newstape/style.css" rel="stylesheet">
<link href="/modules/sps-expert/jquery.fancybox.min.css" rel="stylesheet">
';

$page->endhtml.= '
<script src="/modules/sps-expert/jquery.fancybox.min.js"></script>
<script>
var more = document.querySelectorAll(\'.button-more\');
var btn=document.getElementById(\'btn\');
for (var i = 0; i < more.length; i++) {
more[i].addEventListener(\'click\', function() {
var showPerClick = '.$amt_news.';   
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

if(isset($URI[2])){header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	}

if(isset($_GET['id-news'])){
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'?id-news='.$_GET['id-news'].'">';
}else{
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'">';	
}

$return = '
<div class="news_list">
';
	
    $arr_file = file(DR.'/data/storage/module.newstape/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	
	if($nom > 0){
			
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
	
	if($i > $amt_news-1){
		$class = ' hidden';
	}else{
		$class = '';
	}
	
	if(isset($_GET['id-news'])){
		
	if($cfg_file[0] == $_GET['id-news']){

    $page->title = $cfg_file[1];
	
	$content = file_get_contents(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat');
	$description = strip_tags($content);
    $description = trim(preg_replace('/[\r\n]+/m',' ', $description));
    $description = str_replace('&nbsp;', ' ', $description);

    $array = explode(" ", $description);
    $array = array_slice($array, 0, 20);
    $description = implode(' ', $array);	
	
	
    $page->description = $description;
	$page->keywords = '';
    $page->name = $cfg_file[1];

		
	$return .= '
	<div class="news_item">
		<h2>'.$cfg_file[1].'</h2>
		<p class="data">'.$cfg_file[2].'</p>
		<p>'.file_get_contents(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat').'</p>
		';
		if(trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[4].'"><img src="'.$cfg_file[5].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[5].'" alt=""></p>
		';}
		if(trim($cfg_file[3])){$return .= '<p class="link-file"><a href="'.$cfg_file[3].'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
		$return .= sps_news_attachment_links($cfg_file);
		if(trim($cfg_file[6])){$return .= '<p class="link-source"><a href="'.$cfg_file[6].'" target="_blank">Ссылка</a> <span>»</span></p>
		';}
	$return .= '</div>
	';
    $ERROR = 0;	
	}	
		
	}else{
	
	$return .= '
	<div class="news_item'.$class.'">
		<h2>'.$cfg_file[1].'</h2>
		<p class="data">'.$cfg_file[2].'</p>
		<p>'.file_get_contents(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat').'</p>
		';
		if(trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[4].'"><img src="'.$cfg_file[5].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[5].'" alt=""></p>
		';}
		if(trim($cfg_file[3])){$return .= '<p class="link-file"><a href="'.$cfg_file[3].'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
		$return .= sps_news_attachment_links($cfg_file);
		if(trim($cfg_file[6])){$return .= '<p class="link-source"><a href="'.$cfg_file[6].'" target="_blank">Ссылка</a> <span>»</span></p>
		';}
	$return .= '</div>
	';
	}
	}
	if(!isset($_GET['id-news'])){
$return .= '<div id="btn" class="button-more"'.($nom < $amt_news+1?' style="display:none;"':'').'>
    <button class="more">Показать еще</button>
</div>';
    $ERROR = 0;
    }
    }else{
if (!isset($_GET['id-news'])) $ERROR = 0;
$return .= '<p>Записей нет.</p>';		
	}
	if($ERROR == 1){
    header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();		
	}
$return .= '</div>';

return $return;
?>