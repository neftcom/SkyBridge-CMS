<?php
if (!defined('DR')) {http_response_code(403);exit;}

if (!class_exists('System')) exit; // запрет прямого доступа
 
extract(sps_module_settings('experts')); 

if (in_array($MODULE_URI, ['/lukyanov-aleksandr-sergeevich','/mityashin-vyacheslav-aleksandrovich'], true)) {
    header('Location: /'.rawurlencode($URI[1]), true, 301); exit;
}
$page->headhtml.= '
<link href="/modules/experts/style.css" rel="stylesheet">
';

$page->endhtml.= '
<script src="/modules/sps-expert/jquery.fancybox.min.js"></script>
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
n=i+1;
if (!hidden[n]){btn.style.display = \'none\'; }
}
});
}
</script> -->';

$return = '';

if($MODULE_URI == '/'){
	
	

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
			       <img src="'.$cfg_file[3].'" alt="">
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

}elseif(isset($URI[2]) && System::validPath($URI[2]) && $MODULE_URI == '/'.$URI[2]){
	
if(file_exists(DR.'/data/storage/module.experts/cfg-'.$URI[2].'.dat')){	
$cfg_file=sps_fields(DR.'/data/storage/module.experts/cfg-'.$URI[2].'.dat',['cfg_file'])['cfg_file'] ?? [];
}else{
header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	
}		

$page->title = $cfg_file[1].'. '.$cfg_file[2];
$page->name = $cfg_file[1];
$page->description = $cfg_file[1].'. '.$cfg_file[2];
$page->keywords = $cfg_file[1];

$txt = file_get_contents(DR.'/data/storage/module.experts/prev-'.$URI[2].'.dat');
	
	$return .= '<div class="box">
	<div class="item1">
		<div class="avatar">
		    <img src="'.$cfg_file[3].'" alt="">
		</div>
	</div>

    <div class="item2">	
		<div class="experts_item">
            <div class="experts_name">
                <h2>'.$cfg_file[1].'</h2>
				<h3>'.$cfg_file[2].'</h3>
            </div>
			';
            if($cfg_file[8] == 1){
			$return .= '<div class="experts_data">';
				if(trim($cfg_file[4])){			
				$return .= '<div class="data_items">
                    <p class="title_data">Квалификация:</p>
					<p class="description_data">'.$cfg_file[4].'</p>
                </div>
				';
				}
				if(trim($cfg_file[9])){			
				$return .= '<div class="data_items">
                    <p class="title_data">Должность:</p>
					<p class="description_data">'.$cfg_file[9].'</p>
                </div>
				';
				}
				if(trim($cfg_file[5])){
				$return .= '<div class="data_items">
                    <p class="title_data">Направление экспертной деятельности:</p>
                    <p class="description_data">'.$cfg_file[5].'</p>
                </div>
				';
				}
                if(trim($cfg_file[6])){				
				$return .= '<div class="data_items">
                    <p class="title_data">Номер аттестата:</p>
				    <p class="description_data">'.$cfg_file[6].'</p>
                </div>
				';
				}
                if(trim($cfg_file[7])){				
				$return .= '<div class="data_items">
                    <p class="title_data">Период действия:</p>
					<p class="description_data">'.$cfg_file[7].'</p>
                </div>
				';
				}			
            $return .= '</div>
			';
			}
		
		$return .= '</div>
		
	</div>';
	
	
	
	$return .= '</div>
	';

if(trim($txt)){$return .= '<div class="txt-page">'.$txt.'</div>';}
$return .= '<p><a href="/'.$URI[1].'">Вернуться назад</a></p>';	
}

if(isset($URI[3]) || (isset($URI[2]) && !System::validPath($URI[2]))){
header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();
}
return $return;
?>