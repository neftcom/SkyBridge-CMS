<?php
if (!defined('DR')) {http_response_code(403);exit;}

require_once dirname(__DIR__).'/site-editor/article.php';
if (!class_exists('System')) exit; // запрет прямого доступа

extract(sps_module_settings('scientific'));

$ERROR = 1;
 
$page->headhtml.= '
<link href="/modules/scientific/style.css" rel="stylesheet">
<link href="/templates/sps-expert/assets/jquery.fancybox.min.css" rel="stylesheet">
';

$page->endhtml.= '
<script src="/templates/sps-expert/assets/jquery.fancybox.min.js"></script>
<script>
var more = document.querySelectorAll(\'.button-more\');
var btn=document.getElementById(\'btn\');
for (var i = 0; i < more.length; i++) {
more[i].addEventListener(\'click\', function() {
var showPerClick = '.$amt_development.';   
var hidden = document.querySelectorAll(\'div.hidden\');
for (var i = 0; i < Math.min(showPerClick, hidden.length); i++) {
hidden[i].classList.add(\'development_item\');
hidden[i].classList.remove(\'hidden\');
n=i+1;
if (!hidden[n]){btn.style.display = \'none\'; }
}
});
}
</script>';

if(isset($URI[2])){header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	}

if (isset($_GET['id-scientific']) && !System::validPath($_GET['id-scientific'])) {
    http_response_code(404);require DR.'/pages/404.html';exit;
}
if(isset($_GET['id-scientific'])){
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'?id-scientific='.rawurlencode($_GET['id-scientific']).'">';
}else{
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'">';	
}

$return = '
<div class="development_list">
';
	
    $arr_file = file(DR.'/data/storage/module.scientific/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	
	if($nom > 0){
	
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
    $cfg_file[4]=sps_article_video_field($cfg_file[4] ?? '') ?? '';
	
	if($i > $amt_development-1){
		$class = ' hidden';
	}else{
		$class = '';
	}
	
	if(isset($_GET['id-scientific'])){
		
	if($cfg_file[0] === $_GET['id-scientific']){
		
	$page->title = $cfg_file[1];
	
	$article=sps_article_read(DR.'/data/storage/module.scientific/txt-'.$cfg_file[0].'.dat');
    $content=sps_article_html($article);
    $page->description = htmlspecialchars($article['seo']['description'] ?: sps_article_teaser($article),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    if ($article['seo']['title']!=='') $page->title=htmlspecialchars($article['seo']['title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
	$page->keywords = htmlspecialchars($article['seo']['phrase'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $page->name = $cfg_file[1];	
	
    $return .= '
	<div class="development_item">
		<h2>'.$cfg_file[1].'</h2>
		<p class="data">'.$cfg_file[2].'</p>
		<p>'.$content.'</p>
		';
		if(trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/scientific/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[4].'"><img src="'.$cfg_file[5].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/scientific/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[5].'" alt=""></p>
		';}
		if(trim($cfg_file[3])){$return .= '<p class="link-file"><a href="'.$cfg_file[3].'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
	$return .= '</div>
	';	
	$ERROR = 0;		
	}	
		
	}else{	
	
	$article=sps_article_read(DR.'/data/storage/module.scientific/txt-'.$cfg_file[0].'.dat');
    $return .= '
	<div class="development_item'.$class.'">
		<h2><a style="color:inherit;text-decoration:inherit" href="/'.rawurlencode($page->id).'?id-scientific='.rawurlencode($cfg_file[0]).'">'.$cfg_file[1].'</a></h2>
		<p class="data">'.$cfg_file[2].'</p>
		<p>'.htmlspecialchars(sps_article_teaser($article),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>
		';
		if(trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/scientific/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[4].'"><img src="'.$cfg_file[5].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/scientific/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[5].'" alt=""></p>
		';}
		if(trim($cfg_file[3])){$return .= '<p class="link-file"><a href="'.$cfg_file[3].'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
	$return .= '</div>
	';
	}
	}
	if(!isset($_GET['id-scientific'])){
$return .= '
<div id="btn" class="button-more"'.($nom < $amt_development+1?' style="display:none;"':'').'>
    <button class="more">Показать еще</button>
</div>
';
    $ERROR = 0;
    }
    }else{
if (!isset($_GET['id-scientific'])) $ERROR = 0;
$return .= '<p>Записей нет.</p>';		
	}
	if($ERROR == 1){
    header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();		
	}
$return .= '</div>';

return $return;
?>