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
if($act=='index'){

 
	echo'
	
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список отзывов</td>
    <td class="tables_head" style="text-align: right;">Действия</td>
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
    <td>'.sps_panel_h(sps_text($cfg_file[1])).'</td>
	<td class="sps-action-cell">'.sps_admin_content_actions($MODULE,$i,$arr_file[$i],'module.php?module='.rawurlencode($MODULE).'&act=editor&str='.$i,$i>0,$i+1<$nom).'</td>
    </tr>';
	}
	}
	echo'</table>
    </div>';
	
}

if($act=='add_block'){
	
	echo'
	
    <div class="content">
	<h2>Добавление отзыва</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    <table class="tblform">
	<tr>
    <td>Ссылка на скрин:</td>
    <td>
    <input type="text" name="link_img" value="/modules/'.$MODULE.'/skr.jpg" id="inputimg" data-preset-scope="gratitude"> 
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
	
	try {sps_content_simple_save('gratitude',null,[$name_company,$link_img,$link_file]);} catch (Throwable $error) {http_response_code(422);echo '<p>'.sps_panel_h($error->getMessage()).'</p>';return;}
    echo'<div class="msg">Отзыв успешно добавлен</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
$str=filter_var($_GET['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$arr_file=file(sps_module_data('gratitude').'/list.dat');
if ($str===false || !isset($arr_file[$str])) {http_response_code(404);return;}
$cfg_file=explode('^',$arr_file[$str]);

echo'
	
    <div class="content">
	<h2>Редактирование отзыва <br>"'.htmlspecialchars(html_entity_decode($cfg_file[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().sps_editor_card_revision_input('gratitude',$cfg_file[0]).'
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
	<tr>
    <td>Ссылка на скрин:</td>
    <td>
    <input type="text" name="link_img" value="'.htmlspecialchars(html_entity_decode($cfg_file[2] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" id="inputimg" data-preset-scope="gratitude"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото скрина (297x420):</td>
    <td><img src="'.htmlspecialchars(html_entity_decode($cfg_file[2] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" alt="" id="img" style="width: 297px;"></td>
    </tr>
    <tr>
    <td>Название компании:</td>
    <td><input type="text" name="name_company" value="'.htmlspecialchars(html_entity_decode($cfg_file[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></td>
    </tr>
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value="'.htmlspecialchars(html_entity_decode($cfg_file[3] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></td>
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
	
    $str=filter_var($_POST['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($str===false) {http_response_code(400);return;}
	$id = $_POST['id'];
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}
	$link_img = htmlspecialchars(specfilter($_POST['link_img']));
	$name_company = htmlspecialchars(specfilter($_POST['name_company']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));
	
	try {sps_content_simple_save('gratitude',$id,[$name_company,$link_img,$link_file]);} catch (Throwable $error) {http_response_code(422);echo '<p>'.sps_panel_h($error->getMessage()).'</p>';return;}
    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

// Deletion is handled atomically in system/admin-content.php.

if($act=='cfg'){
	
extract(sps_module_settings('gratitude'));

$check = ($show_section == 1)?' checked':'';	
	
echo'
	
    <div class="content">
	<h2>Настройки</h2>

    <form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addcfg">'.sps_admin_csrf_input().'
	
    <table class="tblform">
	<tr>
    <td>Показывать случайный отзыв на главной:</td>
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

    // Retain old values for compatibility; the retired controls are no longer editable.
    $settings=sps_module_settings('gratitude');
    $name_section=$settings['name_section'];
    $amt_reviews=$settings['amt_reviews'];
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
if(inputimg){var lastinputimg = inputimg.value;
setInterval(function(){
	if (inputimg.value != lastinputimg) {
		document.getElementById('img').src = inputimg.value;
		lastinputimg = inputimg.value;
	}
}, 500);}
</script>