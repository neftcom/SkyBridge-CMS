<?php 
if (!class_exists('System')) exit; // Запрет прямого доступа

require(DR.'/modules/mod.sitemap/cfg.dat');

if($show_style == 0){
$page->headhtml.= '<style>'.file_get_contents(DR.'/modules/mod.sitemap/style.css').'</style>';
}

$Page->clear(); // Очистили страницу

$return = '<div class="sitemap">';

$listPages = System::listPages();

$filtr_page = explode(',', str_replace(' ', '', $filtr_page));

$listPages = array_diff($listPages, $filtr_page);

$listPages = array_values($listPages);

foreach($listPages as $value){
	
$cfgPage = new Page($value);	

$return.= '
           <p><span class="circle1"></span> <a class="stmp-link" href="/'.str_replace($Config->indexPage, '', $value).'">'.$cfgPage->name.'</a></p>
		  ';

if($cfgPage->module == 'newstape'){			
require(DR.'/modules/newstape/cfg.dat');			
$arr_file = file(DR.'/data/storage/module.newstape/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
$return.= '
		   <p><span class="circle2"></span> <a class="stmp-link" href="/'.$idPage.'?id-news='.$cfg_file[0].'">'.$cfg_file[1].'</a></p>
		  ';
}
}

if($cfgPage->module == 'jobs'){			
require(DR.'/modules/jobs/cfg.dat');
$arr_file = file(DR.'/data/storage/module.jobs/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
$return.= '
		   <p><span class="circle2"></span> <a class="stmp-link" href="/'.$idPage.'?id-jobs='.$cfg_file[0].'">'.$cfg_file[1].'</a></p>
		  ';
}
}

if($cfgPage->module == 'scientific'){			
require(DR.'/modules/scientific/cfg.dat');
$arr_file = file(DR.'/data/storage/module.scientific/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
$return.= '
		   <p><span class="circle2"></span> <a class="stmp-link" href="/'.$idPage.'?id-scientific='.$cfg_file[0].'">'.$cfg_file[1].'</a></p>
		  ';			
}
}	
		  
}

$return .= '</div>';

return $return;
?>