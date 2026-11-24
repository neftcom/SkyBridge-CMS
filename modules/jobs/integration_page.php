<?php
if (!class_exists('System')) exit; // запрет прямого доступа

extract(sps_fields(__DIR__.'/cfg.dat',['idPage','amt_jobs','name_rss','description_rss','amt_rss']));

$ERROR = 1;
 
$page->headhtml.= '
<link href="/modules/jobs/style.css" rel="stylesheet">
<link href="/modules/sps-expert/jquery.fancybox.min.css" rel="stylesheet">
';

$page->endhtml.= '
<script src="/modules/sps-expert/jquery.fancybox.min.js"></script>
<script>
var more = document.querySelectorAll(\'.button-more\');
var btn=document.getElementById(\'btn\');
for (var i = 0; i < more.length; i++) {
more[i].addEventListener(\'click\', function() {
var showPerClick = '.$amt_jobs.';   
var hidden = document.querySelectorAll(\'div.hidden\');
for (var i = 0; i < Math.min(showPerClick, hidden.length); i++) {
hidden[i].classList.add(\'job_item\');
hidden[i].classList.remove(\'hidden\');
n=i+1;
if (!hidden[n]){btn.style.display = \'none\'; }
}
});
}
</script>';

if(isset($URI[2])){header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	}

if(isset($_GET['id-jobs'])){
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'?id-jobs='.$_GET['id-jobs'].'">';
}else{
$page->headhtml.= '
<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.'/'.$URI[1].'">';	
}

$return = '
<div class="job_list">
';

    $arr_file = file(DR.'/data/storage/module.jobs/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	
	if($nom > 0){
	
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
	
	if($i > $amt_jobs-1){
		$class = ' hidden';
	}else{
		$class = '';
	}
	
	if(isset($_GET['id-jobs'])){
		
	if($cfg_file[0] == $_GET['id-jobs']){
		
	$page->title = $cfg_file[1];
	
	$content = file_get_contents(DR.'/data/storage/module.jobs/txt-'.$cfg_file[0].'.dat');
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
	<div class="job_item">
		<h2>'.$cfg_file[1].'</h2>
        <p class="jobs_descript_full">'.file_get_contents(DR.'/data/storage/module.jobs/txt-'.$cfg_file[0].'.dat').'</p>
		';
		if(trim($cfg_file[2]) && trim($cfg_file[3]) && $cfg_file[3] !== '/modules/jobs/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[2].'"><img src="'.$cfg_file[3].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[2]) && trim($cfg_file[3]) && $cfg_file[3] !== '/modules/jobs/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[3].'" alt=""></p>
		';}
    $return .= '</div>
	';	
	$ERROR = 0;	
	}	
		
	}else{	

    $return .= '
	<div class="job_item'.$class.'">
		<h2>'.$cfg_file[1].'</h2>
        <p class="jobs_descript_full">'.file_get_contents(DR.'/data/storage/module.jobs/txt-'.$cfg_file[0].'.dat').'</p>
		';
		if(trim($cfg_file[2]) && trim($cfg_file[3]) && $cfg_file[3] !== '/modules/jobs/default.jpg'){$return .= '<p class="link-video"><a data-fancybox href="'.$cfg_file[2].'"><img src="'.$cfg_file[3].'" alt=""><span></span></a></p>
		';}
		if(!trim($cfg_file[2]) && trim($cfg_file[3]) && $cfg_file[3] !== '/modules/jobs/default.jpg'){$return .= '<p class="link-video"><img src="'.$cfg_file[3].'" alt=""></p>
		';}
    $return .= '</div>
	';
    }
	}
	$return .= '<div class="button-block">
	';
	if(!isset($_GET['id-jobs'])){
$return .= '
    <div id="btn" class="button-more"'.($nom < $amt_jobs+1?' style="display:none;"':'').'>
		<button class="more">Показать еще</button>
    </div>';
	$ERROR = 0;
    }
	
$return .= '
    <div class="button-presentation">
		<a href="'.$Snippet->referencing.'" target="_blanr">Референс-лист</a>
    </div>
	</div>
	';	
	}else{
if (!isset($_GET['id-jobs'])) $ERROR = 0;
$return .= '<p>Записей нет.</p>';		
	}
	if($ERROR == 1){
    header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();		
	}
$return .= '</div>';	


return $return;
?>