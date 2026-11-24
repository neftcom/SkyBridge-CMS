<?php
if (!class_exists('System')) exit; // Запрет прямого доступа

require('config.dat');

?>
<script>
var iframefiles = '<div class="a"><iframe src="iframefiles.php?id=inputimg" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="document.getElementById(\'inputimg\').value = \'/modules/<?php echo $MODULE;?>/avatar.png\';closewindow(\'window\');">Вставить фото по умолчанию</button> '+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';

function dellblock(str,id){
return '<div class="a">Подтвердите удаление специалиста</div>' +
	'<div class="b">' +
	'<button type="button" onClick="window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=dell&str='+str+'&id='+id+'\';">Удалить</button> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div>';
}
</script>
<?php

if($act=='index'){
 
	echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module='.$MODULE.'&act=settings">Настройки</a></div>
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список специалистов</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(DR.'/data/storage/module.experts/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список специалистов пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td><b>'.$cfg_file[1].'</b><br>'.$cfg_file[2].'</td>
	<td>
	<a href="module.php?module='.$MODULE.'&act=up_link&amp;str_file='.$i.'" title="Переместить вверх">Вверх</a> &nbsp; 
	<a href="module.php?module='.$MODULE.'&act=down_link&amp;str_file='.$i.'" title="Переместить вниз">Вниз</a> &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&id='.$cfg_file[0].'">Редактировать</a> &nbsp;
    <a href="javascript:void(0);" onclick="openwindow(\'window\', 650, \'auto\', dellblock(\''.$i.'\', \''.$cfg_file[0].'\'));">Удалить</a>
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';
	
}

if($act=='up_link'){
$str_file = htmlspecialchars(specfilter($_GET['str_file']));
if(is_numeric($str_file)){
$links_list = file(DR.'/data/storage/module.experts/list.dat');
$nom = count($links_list);
if($str_file > 0){
$up_str_file = $str_file - 1;
$tmp_str = $links_list[$up_str_file];//Верхнюю строку сохраняем в временную переменную
$links_list[$up_str_file] = $links_list[$str_file];//Верхнюю строку заменяем на нижнюю
$links_list[$str_file] = $tmp_str;//нижнюю заменяем на верхнюю которая была сохранена
//перезаписываем файл
$f = fopen(DR.'/data/storage/module.experts/list.dat', 'w+');
for($i = 0; $i < $nom; ++$i){
fputs($f,$links_list[$i]);
}
fclose($f);
echo'<div class="msg">Специалист успешно перенесен</div>';
}else{
echo'<div class="msg">Ошибка</div>';
}
}else{
echo'<div class="msg">Ошибка</div>';
}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 2000);
</script>
<?php
}

if($act=='down_link'){
$str_file = htmlspecialchars(specfilter($_GET['str_file']));
if(is_numeric($str_file)){
$links_list = file(DR.'/data/storage/module.experts/list.dat');
$nom = count($links_list);
if($str_file < ($nom - 1)){
$down_str_file = $str_file + 1;
$tmp_str = $links_list[$down_str_file];//Нижнюю строку сохраняем во временную переменную
$links_list[$down_str_file] = $links_list[$str_file];//Нижнюю строку заменяем на верхнюю
$links_list[$str_file] = $tmp_str;//верхнюю заменяем на нижнюю, которая была сохранена
//перезаписываем файл
$f = fopen(DR.'/data/storage/module.experts/list.dat', 'w+');
for($i = 0; $i < $nom; ++$i){
fputs($f,$links_list[$i]);
}
fclose($f);
echo'<div class="msg">Специалист успешно перенесен</div>';
}else{
echo'<div class="msg">Ошибка</div>';
}
}else{
echo'<div class="msg">Ошибка</div>';
}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 2000);
</script>
<?php
}

if($act=='settings'){
	
   echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	
	<h2>Настройки модуля</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addsettings">
	
	<table class="tblform">
    <tr>
    <td>Идентификатор страницы с модулем:</td>
    <td>
    <input type="text" name="id_page" value="'.$id_page.'" size="50">
    </td>
    </tr>
	<tr>
	<td class="tdleft">Позиционирование превью:</td>
    <td>
    <SELECT NAME="position_prev">';
    echo'<OPTION VALUE="2" '.($position_prev == '2'?'selected':'').'>Две колонки';
    echo'<OPTION VALUE="3" '.($position_prev == '3'?'selected':'').'>Три колонки';
    echo'<OPTION VALUE="4" '.($position_prev == '4'?'selected':'').'>Четыре колонки';
    echo'</SELECT>
    </td>
    </tr>
	<tr>
    <td>Количество специалистов в видимом блоке:</td>
    <td><input type="text" name="amt_experts" value="'.$amt_experts.'" size="50" style="width:45px;"></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>
    </form>

   	
    </div>';
	
}

if($act=='addsettings'){

    $id_page = htmlspecialchars(specfilter($_POST['id_page']));
	$position_prev = htmlspecialchars(specfilter($_POST['position_prev']));
	$amt_experts = htmlspecialchars(specfilter($_POST['amt_experts']));
	
$inset = '<?php
$id_page="'.$id_page.'";
$position_prev="'.$position_prev.'";
$amt_experts="'.$amt_experts.'";
?>';	

filefputs(DR.'/modules/'.$MODULE.'/config.dat', $inset, 'w+');
	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=settings\';', 3000);
</script>
<?php
}

if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление специалиста</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">

    <div style="margin-bottom:5px;">Краткое описание:</div>
	<div style="max-width:800px;margin-bottom:15px;">
	<TEXTAREA NAME="prev_content" ROWS="20" COLS="100" style="height:150px;"></TEXTAREA>
	</div>';    	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
	echo'<table class="tblform">
    <tr>
    <td>Включить вывод описания в превью:</td>
    <td class="middle"><input type="checkbox" value="x" name="show_content"></td>
    </tr>	
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="/modules/'.$MODULE.'/avatar.png" id="inputimg"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото (300x300):</td>
    <td><img src="/modules/'.$MODULE.'/avatar.png" alt="" id="img" style="width: 300px;"></td>
    </tr>
    <tr>
    <td>Ф.И.О.:</td>
    <td><input type="text" name="name_experts" value=""></td>
    </tr>
	<tr>
    <td>Звание / специальность:</td>
    <td><input type="text" name="speciality" value=""></td>
    </tr>
	<tr>
    <td>Квалификация:</td>
    <td><input type="text" name="qualification" value=""></td>
    </tr>
	<tr>
    <td>Должность:</td>
    <td><input type="text" name="job_title" value=""></td>
    </tr>
	<tr>
    <td>Направление экспертной деятельности:</td>
    <td><TEXTAREA NAME="area_activity" ROWS="20" COLS="100" style="width: 380px;height:70px;"></TEXTAREA></td>
    </tr>
	<tr>
    <td>Номер аттестата:</td>
    <td><input type="text" name="certificate_number" value=""></td>
    </tr>
	<tr>
    <td>Период действия:</td>
    <td><input type="text" name="validity" value=""></td>
    </tr>
	<tr>
    <td>Включить вывод полной информации:</td>
    <td class="middle"><input type="checkbox" value="y" name="show_data" checked></td>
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
	
function translit($s) {
  $s = (string) $s; // преобразуем в строковое значение
  $s = trim($s); // убираем пробелы в начале и конце строки
  $s = function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s); // переводим строку в нижний регистр (иногда надо задать локаль)
  $s = strtr($s, array(' '=>'-','а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'j','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'shch','ы'=>'y','э'=>'e','ю'=>'yu','я'=>'ya','ъ'=>'','ь'=>''));
  return $s; // возвращаем результат
}
	
    
	$prev_content = $_POST['prev_content'];
	$link_img = htmlspecialchars(specfilter($_POST['link_img']));
	$name_experts = htmlspecialchars(specfilter($_POST['name_experts']));
	$speciality = htmlspecialchars(specfilter($_POST['speciality']));
	$qualification = htmlspecialchars(specfilter($_POST['qualification']));
	$job_title = htmlspecialchars(specfilter($_POST['job_title']));
	$area_activity = htmlspecialchars(specfilter($_POST['area_activity']));
	$certificate_number = htmlspecialchars(specfilter($_POST['certificate_number']));
	$validity = htmlspecialchars(specfilter($_POST['validity']));
	$show_content = isset($_POST['show_content']) && $_POST['show_content'] == 'x'?'1':'0';
	$show_data = isset($_POST['show_data']) && $_POST['show_data'] == 'y'?'1':'0';
	$last_edit_date = time();
	
	$id = translit($name_experts);

	if(!trim($_POST['name_experts'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}
	
	$inset1 = $id.'^'.$name_experts.'^'.$speciality.'^'.$link_img.'^'.$last_edit_date.'^'.$show_content.'^';
	
	filefputs(DR.'/data/storage/module.experts/list.dat', $inset1."\n", 'a+');
	
$inset2 = '<?php
$cfg_file[1] = \''.$name_experts.'\';
$cfg_file[2] = \''.$speciality.'\';
$cfg_file[3] = \''.$link_img.'\';
$cfg_file[4] = \''.$qualification.'\';
$cfg_file[5] = \''.$area_activity.'\';
$cfg_file[6] = \''.$certificate_number.'\';
$cfg_file[7] = \''.$validity.'\';
$cfg_file[8] = \''.$show_data.'\';
$cfg_file[9] = \''.$job_title.'\';
$cfg_file[10] = \''.$show_content.'\';
?>';

   filefputs(DR.'/data/storage/module.experts/cfg-'.$id.'.dat', $inset2, 'w+');
   filefputs(DR.'/data/storage/module.experts/prev-'.$id.'.dat', $prev_content, 'w+');

   require(DR.'/modules/mod.sitemap/uploadsitemap.php');   

    echo'<div class="msg">Специалист успешно добавлен</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['id'])){$id = $_GET['id'];}

require(DR.'/data/storage/module.experts/cfg-'.$id.'.dat');

$check1 = ($cfg_file[10] == 1)?' checked':'';
$check2 = ($cfg_file[8] == 1)?' checked':'';

echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование информации о специалисте <br>"'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">
	<input type="hidden" name="id" value="'.$id.'">

    <div style="margin-bottom:5px;">Краткое описание:</div>
	<div style="max-width:800px;margin-bottom:15px;">
	<TEXTAREA NAME="prev_content" ROWS="20" COLS="100" style="height:150px;">'.file_get_contents(DR.'/data/storage/module.experts/prev-'.$id.'.dat').'</TEXTAREA>
	</div>';    	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
	echo'<table class="tblform">
	<tr>
    <td>Включить вывод описания в превью:</td>
    <td class="middle"><input type="checkbox" value="x" name="show_content"'.$check1.'></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="'.$cfg_file[3].'" id="inputimg"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото (300x300):</td>
    <td><img src="'.$cfg_file[3].'" alt="" id="img" style="width: 300px;"></td>
    </tr>
    <tr>
    <td>Ф.И.О.:</td>
    <td><input type="text" name="name_experts" value="'.$cfg_file[1].'"></td>
    </tr>
	<tr>
    <td>Звание / специальность:</td>
    <td><input type="text" name="speciality" value="'.$cfg_file[2].'"></td>
    </tr>
	<tr>
    <td>Квалификация:</td>
    <td><input type="text" name="qualification" value="'.$cfg_file[4].'"></td>
    </tr>
	<tr>
    <td>Должность:</td>
    <td><input type="text" name="job_title" value="'.$cfg_file[9].'"></td>
    </tr>
	<tr>
    <td>Направление экспертной деятельности:</td>
    <td><TEXTAREA NAME="area_activity" ROWS="20" COLS="100" style="width: 380px;height:70px;">'.$cfg_file[5].'</TEXTAREA></td>
    </tr>
	<tr>
    <td>Номер аттестата:</td>
    <td><input type="text" name="certificate_number" value="'.$cfg_file[6].'"></td>
    </tr>
	<tr>
    <td>Период действия:</td>
    <td><input type="text" name="validity" value="'.$cfg_file[7].'"></td>
    </tr>
	<tr>
    <td>Включить вывод полной информации:</td>
    <td class="middle"><input type="checkbox" value="y" name="show_data"'.$check2.'></td>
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
	
	$id = htmlspecialchars(specfilter($_POST['id']));
	$prev_content = $_POST['prev_content'];
	$link_img = htmlspecialchars(specfilter($_POST['link_img']));
	$name_experts = htmlspecialchars(specfilter($_POST['name_experts']));
	$speciality = htmlspecialchars(specfilter($_POST['speciality']));
	$qualification = htmlspecialchars(specfilter($_POST['qualification']));
	$job_title = htmlspecialchars(specfilter($_POST['job_title']));
	$area_activity = htmlspecialchars(specfilter($_POST['area_activity']));
	$certificate_number = htmlspecialchars(specfilter($_POST['certificate_number']));
	$validity = htmlspecialchars(specfilter($_POST['validity']));
	$show_content = isset($_POST['show_content']) && $_POST['show_content'] == 'x'?'1':'0';
	$show_data = isset($_POST['show_data']) && $_POST['show_data'] == 'y'?'1':'0';
	$last_edit_date = time();
	
	$inset1 = $id.'^'.$name_experts.'^'.$speciality.'^'.$link_img.'^'.$last_edit_date.'^'.$show_content.'^';
		
	$fopen=file(DR.'/data/storage/module.experts/list.dat');//открываем файл
    foreach($fopen as $key=>$value){
    if(substr_count($value,$id)){// если нашли
    array_splice($fopen, $key, 1, $inset1."\n"); // заменили
    }
    $f=fopen(DR.'/data/storage/module.experts/list.dat', 'w'); // переписали файл
    for($i=0;$i<count($fopen);$i++){
    fwrite($f,$fopen[$i]);
    }
    fclose($f);
    }
	
$inset2 = '<?php
$cfg_file[1] = \''.$name_experts.'\';
$cfg_file[2] = \''.$speciality.'\';
$cfg_file[3] = \''.$link_img.'\';
$cfg_file[4] = \''.$qualification.'\';
$cfg_file[5] = \''.$area_activity.'\';
$cfg_file[6] = \''.$certificate_number.'\';
$cfg_file[7] = \''.$validity.'\';
$cfg_file[8] = \''.$show_data.'\';
$cfg_file[9] = \''.$job_title.'\';
$cfg_file[10] = \''.$show_content.'\';
?>';

   filefputs(DR.'/data/storage/module.experts/cfg-'.$id.'.dat', $inset2, 'w+');
   filefputs(DR.'/data/storage/module.experts/prev-'.$id.'.dat', $prev_content, 'w+');

   require(DR.'/modules/mod.sitemap/uploadsitemap.php');   

    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&id=<?php echo $id;?>\';', 3000);
</script>
<?php	
}

if($act=='dell'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}
if(isset($_GET['id'])){$id = $_GET['id'];}

   $file_list = file(DR.'/data/storage/module.experts/list.dat');

   $file_cfg = explode('^',$file_list[$str]);

	if(file_exists('..'.$file_cfg[3])){
		
		$arr= explode("/",$file_cfg[3]);
        count($arr);
        $img = $arr[count($arr)-1];
		if($img !== 'avatar.png'){
		unlink('..'.$file_cfg[3]);
		}
	}
		
			//Удаляем из списка
			$nom = count($file_list);
			$f = fopen(DR.'/data/storage/module.experts/list.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str != $i){
					fputs($f,$file_list[$i]);
				}
			}
			fclose($f);
			
			unlink(DR.'/data/storage/module.experts/cfg-'.$id.'.dat');
			unlink(DR.'/data/storage/module.experts/prev-'.$id.'.dat');
			
	require(DR.'/modules/mod.sitemap/uploadsitemap.php');		
	

	echo'<div class="msg">Специалист удален</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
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