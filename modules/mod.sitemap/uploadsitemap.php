<?php

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

if (($file = fopen(DR.'/sitemap.xml', 'w+')) != false){
	
require(DR.'/modules/mod.sitemap/cfg.dat');		
	
fwrite($file, '<?xml version="1.0" encoding="UTF-8"?>'."\n");
fwrite($file, '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n");

$listPages = System::listPages();

$filtr_page = explode(',', str_replace(' ', '', $filtr_page));

$listPages = array_diff($listPages, $filtr_page);
// Переиндексировали числовые индексы 
$listPages = array_values($listPages);

foreach($listPages as $value){
			
$Page = new Page($value, $Config);	
			
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.str_replace($Config->indexPage, '', $value).'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $Page->time).'</lastmod>'."\n");	
fwrite($file, '<priority>'.($Config->indexPage == $value?'1.0':'0.9').'</priority>'."\n");
fwrite($file, '</url>'."\n");

if($Page->module == 'experts'){			
require(DR.'/modules/experts/config.dat');			
$arr_file = file(DR.'/data/storage/module.experts/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.$id_page.'/'.$cfg_file[0].'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $cfg_file[4]).'</lastmod>'."\n");
fwrite($file, '<priority>0.8</priority></url>'."\n");
}
}

if($Page->module == 'newstape'){			
require(DR.'/modules/newstape/cfg.dat');			
$arr_file = file(DR.'/data/storage/module.newstape/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.$idPage.'?id-news='.$cfg_file[0].'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $cfg_file[9]).'</lastmod>'."\n");
fwrite($file, '<priority>0.8</priority></url>'."\n");
}
}

if($Page->module == 'jobs'){			
require(DR.'/modules/jobs/cfg.dat');
$arr_file = file(DR.'/data/storage/module.jobs/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.$idPage.'?id-jobs='.$cfg_file[0].'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $cfg_file[6]).'</lastmod>'."\n");
fwrite($file, '<priority>0.8</priority></url>'."\n");
}
}

if($Page->module == 'scientific'){			
require(DR.'/modules/scientific/cfg.dat');
$arr_file = file(DR.'/data/storage/module.scientific/list.dat');
$nom = count($arr_file);
for($i=0;$i<$nom ;$i++){
$cfg_file = explode('^',$arr_file[$i]);	
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.$idPage.'?id-scientific='.$cfg_file[0].'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $cfg_file[8]).'</lastmod>'."\n");
fwrite($file, '<priority>0.8</priority></url>'."\n");			
}
}

if($Page->module == 'events'){			
require(DR.'/modules/events/cfg.dat');
$arr_file = file(DR.'/data/storage/module.events/list.dat');
$nom = count($arr_file);
if($nom > 0){
for($i=0;$i<$nom ;$i++){
$n_file = trim($arr_file[$i]);
require(DR.'/data/storage/module.events/cfg_'.$n_file.'.dat');	
fwrite($file, '<url><loc>'.$protocol.''.SERVER.'/'.$idPage.'/'.$n_file.'</loc>'."\n");
fwrite($file, '<lastmod>'.date('c', $last_edit_date).'</lastmod>'."\n");
fwrite($file, '<priority>0.8</priority></url>'."\n");			
}
}
}
	
}	

fwrite($file, '</urlset>');
fclose($file);
}

?>