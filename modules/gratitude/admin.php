<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

?>
<script>
var iframefiles = '<div class="a"><iframe src="iframefiles.php?id=inputimg" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="document.getElementById(\'inputimg\').value = \'/modules/<?php echo $MODULE;?>/skr.jpg\';closewindow(\'window\');">Вставить фото по умолчанию</button> '+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';

</script>
<?php

require_once DR.'/modules/sps-expert/sections.php';
if ($act==='feature') {
    try {
        sps_site_write_picks(['gratitude'=>$_POST['pick'] ?? null],$_POST['revision'] ?? '');
        header('Location: module.php?module=gratitude',true,303);exit;
    } catch (Throwable $e) {http_response_code(409);echo sps_site_h($e->getMessage());return;}
}
if($act=='index'){
    $picks=sps_site_picks();$reviewIds=array_keys(sps_site_rows('gratitude'));
    $featured=(string)($picks['gratitude'] ?? '');
    if ($featured==='' || !in_array($featured,array_map('strval',$reviewIds),true)) $featured=(string)end($reviewIds);

 
	echo'<div class="header"><h1>Управление модулем "Отзывы"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module='.$MODULE.'&act=cfg">Настройки</a></div>
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список отзывов</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(sps_data_root().'/modules/gratitude/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список отзывов пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td>'.$cfg_file[1].' '.($featured===$cfg_file[0]?' · На главной':sps_admin_button('module.php?module=gratitude',
        ['act'=>'feature','pick'=>$cfg_file[0],'revision'=>hash('sha256',json_encode($picks))],'На главную')).'</td>
	<td>
    <a href="module.php?module='.$MODULE.'&act=editor&str='.$i.'">Редактировать</a> &nbsp;
    '.sps_admin_row_button($MODULE,'dell',$i,$arr_file[$i],'Удалить').'
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';
	
}

if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Отзывы"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление отзыва</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    <table class="tblform">
	<tr>
    <td>Ссылка на скрин:</td>
    <td>
    <input type="text" name="link_img" value="/modules/'.$MODULE.'/skr.jpg" id="inputimg"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото скрина (297x420):</td>
    <td><img src="/modules/'.$MODULE.'/skr.jpg" alt="" id="img" style="width: 297px;"></td>
    </tr>
    <tr>
    <td>Название компании:</td>
    <td><input type="text" name="name_company" value=""></td>
    </tr>
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value=""></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>
    </form>

    </div>';	
}

if($act=='addblock'){
	
    $link_img = htmlspecialchars(specfilter($_POST['link_img']));
	$name_company = htmlspecialchars(specfilter($_POST['name_company']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));

	if(!trim($_POST['name_company'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}
	
	$inset = time().'^'.$name_company.'^'.$link_img.'^'.$link_file.'^';
	
	filefputs(sps_data_root().'/modules/gratitude/list.dat', $inset."\n", 'a+');

    echo'<div class="msg">Отзыв успешно добавлен</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

$arr_file = file(sps_data_root().'/modules/gratitude/list.dat');	
$cfg_file = explode('^',$arr_file[$str]);

$check = ($cfg_file[8] == 1)?' checked':'';

echo'<div class="header"><h1>Управление модулем "Отзывы"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование информации о специалисте <br>"'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().'
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
	<tr>
    <td>Ссылка на скрин:</td>
    <td>
    <input type="text" name="link_img" value="'.$cfg_file[2].'" id="inputimg"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото скрина (297x420):</td>
    <td><img src="'.$cfg_file[2].'" alt="" id="img" style="width: 297px;"></td>
    </tr>
    <tr>
    <td>Название компании:</td>
    <td><input type="text" name="name_company" value="'.$cfg_file[1].'"></td>
    </tr>
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value="'.$cfg_file[3].'"></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>	
    </form>

    </div>';	
	
}

if($act=='edblock'){
	
    $str = $_POST['str'];
	$id = $_POST['id'];
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}
	$link_img = htmlspecialchars(specfilter($_POST['link_img']));
	$name_company = htmlspecialchars(specfilter($_POST['name_company']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));
	
	$inset = time().'^'.$name_company.'^'.$link_img.'^'.$link_file.'^';
		
	$fopen=file(sps_data_root().'/modules/gratitude/list.dat');//открываем файл
    foreach($fopen as $key=>$value){
    if(explode('^',rtrim($value),2)[0]===$id){// если нашли
    array_splice($fopen, $key, 1, $inset."\n"); // заменили
    }
    $f=fopen(sps_data_root().'/modules/gratitude/list.dat', 'w'); // переписали файл
    for($i=0;$i<count($fopen);$i++){
    fwrite($f,$fopen[$i]);
    }
    fclose($f);
    }

    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

if($act=='dell'){
    $str=$selectedRow['row'];
	


   $file_list = file(sps_data_root().'/modules/gratitude/list.dat');
		
			//Удаляем из списка
			$nom = count($file_list);
			$f = fopen(sps_data_root().'/modules/gratitude/list.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str != $i){
					fputs($f,$file_list[$i]);
				}
			}
			fclose($f);
	

	echo'<div class="msg">Отзыв удален</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php
}

if($act=='cfg'){
	
extract(sps_module_settings('gratitude'));

$check = ($show_section == 1)?' checked':'';	
	
echo'<div class="header"><h1>Управление модулем "Отзывы"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Настройки</h2>

    <form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addcfg">'.sps_admin_csrf_input().'
	
    <table class="tblform">
	<tr>
    <td>Название раздела:</td>
    <td><input type="text" name="name_section" value="'.$name_section.'"></td>
    </tr>
    <tr>
    <td>Количество превью:</td>
    <td><input type="text" name="amt_reviews" value="'.$amt_reviews.'" size="50" style="width:45px;"></td>
    </tr>
	<tr>
    <td>Включить вывод раздела:</td>
    <td class="middle"><input type="checkbox" value="x" name="show_section"'.$check.'></td>
    </tr>
    <tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>	
    </form>
	
</div>';	
}

if($act=='addcfg'){

    $name_section = htmlspecialchars(specfilter($_POST['name_section']));
	$amt_reviews = htmlspecialchars(specfilter($_POST['amt_reviews']));
	$show_section = isset($_POST['show_section']) && $_POST['show_section'] == 'x'?'1':'0';
	
try {sps_module_settings_save($MODULE,compact('name_section','amt_reviews','show_section'));}
catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_panel_h($e->getMessage()).'</p>';return;}
	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=cfg\';', 3000);
</script>
<?php
}

?>
<script>
var inputimg = document.getElementById('inputimg');
var lastinputimg = inputimg.value;
setInterval(function(){
	if (inputimg.value != lastinputimg) {
		document.getElementById('img').src = inputimg.value;
		lastinputimg = inputimg.value;
	}
}, 500);
</script>