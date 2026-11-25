<?php
if (!defined('DR')) {http_response_code(403);exit;}

require_once dirname(__DIR__).'/site-editor/article.php';
if (!class_exists('System')) exit; // запрет прямого доступа

require_once __DIR__.'/attachments.php';
require_once __DIR__.'/related.php';
require_once dirname(__DIR__).'/publication/catalog.php';
extract(sps_module_settings('newstape'));

$ERROR = 1;
 
$page->headhtml.= '
<link href="/modules/newstape/style.css" rel="stylesheet">
<link href="/templates/sps-expert/assets/jquery.fancybox.min.css" rel="stylesheet">
';

$page->endhtml.= '
<script src="/templates/sps-expert/assets/jquery.fancybox.min.js"></script>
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

require_once dirname(__DIR__).'/news-digest/model.php';
$digest=isset($_GET['id-news']) && !isset($URI[2]) ? [] : sps_digest_read();
if (($URI[2] ?? '')==='topics' && !isset($URI[4])) {
    $topic=$URI[3] ?? null;
    $html=sps_digest_catalog_html($page->id,$topic,$digest);
    if ($html!==null) {
        $page->title=$page->name=$topic===null?'Каталоги по темам':sps_news_h($digest['topics'][$topic]['name']);
        $page->headhtml.='<link rel="canonical" href="'.sps_news_h(sps_origin().'/'.rawurlencode($page->id).'/topics'.($topic!==null?'/'.rawurlencode($topic):'')).'">';
        $page->clear();return '<div class="news_list news_item news-topics">'.$html.'</div>';
    }
}
if(isset($URI[2])){header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	}

if (isset($_GET['id-news']) && !System::validPath($_GET['id-news'])) {
    http_response_code(404);require DR.'/pages/404.html';exit;
}
if(isset($_GET['id-news'])){
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'?id-news='.rawurlencode($_GET['id-news']).'">';
}else{
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'">';	
}

$return = '
<div class="news_list">
';
	
    if(!isset($_GET['id-news']) && sps_digest_catalogs($digest)) $return.='<p><a href="/'.rawurlencode($page->id).'/topics">Каталоги по темам</a></p>';
    $arr_file = file(DR.'/data/storage/module.newstape/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	
	if($nom > 0){
			
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
    $cfg_file[4]=sps_article_video_field($cfg_file[4] ?? '') ?? '';
	
	if($i > $amt_news-1){
		$class = ' hidden';
	}else{
		$class = '';
	}
	
	if(isset($_GET['id-news'])){
		
	if($cfg_file[0] === $_GET['id-news']){

    $page->title = $cfg_file[1];
	
	$article=sps_article_read(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat');
    $content=sps_article_html($article);
    $page->description = htmlspecialchars($article['seo']['description'] ?: sps_article_teaser($article),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    if ($article['seo']['title']!=='') $page->title=htmlspecialchars($article['seo']['title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
	$page->keywords = htmlspecialchars($article['seo']['phrase'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $page->name = $cfg_file[1];

		
	$return .= '
	<div class="news_item sps-news-detail">
		<p class="data">'.$cfg_file[2].'</p>
		<div class="sps-news-text">'.$content.'</div>
		';
		if(trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[4].'"><img src="'.$cfg_file[5].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[4]) && trim($cfg_file[5]) && $cfg_file[5] !== '/modules/newstape/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[5].'" alt=""></p>
		';}
		if(trim($cfg_file[3])){$return .= '<p class="link-file"><a href="'.$cfg_file[3].'" target="_blank">Открыть файл</a> <span>»</span></p>
		';}
		$return .= sps_news_attachment_links($cfg_file);
        $return .= sps_news_related_html($cfg_file,sps_news_index($arr_file),$page->id);
		if(trim($cfg_file[6])){$return .= '<p class="link-source"><a href="'.$cfg_file[6].'" target="_blank">Ссылка</a> <span>»</span></p>
		';}
	$return .= '</div>
	';
    $return .= '<p><a href="/'.rawurlencode($page->id).'">Все новости</a></p>';
    $ERROR = 0;	
	}	
		
	}else{
	
	$article=sps_article_read(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat');
    $return .= '
	<div class="news_item'.$class.'">
		<h2><a style="color:inherit;text-decoration:inherit" href="/'.rawurlencode($page->id).'?id-news='.rawurlencode($cfg_file[0]).'">'.$cfg_file[1].'</a></h2>
		<p class="data">'.$cfg_file[2].'</p>
		<p>'.htmlspecialchars(sps_article_teaser($article),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>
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