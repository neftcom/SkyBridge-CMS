<?php
if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

require('cfg.dat');

if($act=='index'){
echo'<div class="header"><h1>Генератор карты сайта</h1></div>
<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a> <a class="link" href="module.php?module='.$MODULE.'&amp;act=cfg">Настройки</a> <a class="link" href="module.php?module='.$MODULE.'&amp;act=sorting">Сортировка ссылок</a></div>
<div class="content">';
	
if(file_exists('../sitemap.xml')){
echo'<p>Карта сайта доступна по адресу <a href="'.$protocol.''.SERVER.'/sitemap.xml" target="_blank">'.$protocol.''.SERVER.'/sitemap.xml</a></p>
<form name="settingform" action="module.php?module='.$MODULE.'" method="post">
<INPUT TYPE="hidden" NAME="act" VALUE="addin">
<INPUT TYPE="hidden" NAME="num" VALUE="1">
<input type="submit" name="" value="Обновить файл sitemap.xml">
</form>';
}else{
echo'<p>Файл sitemap.xml карты сайта еще не создан.</p>
<form name="settingform" action="module.php?module='.$MODULE.'" method="post">
<INPUT TYPE="hidden" NAME="act" VALUE="addin">
<INPUT TYPE="hidden" NAME="num" VALUE="0">
<input type="submit" name="" value="Создать файл sitemap.xml">
</form>';
}

echo'</div>';
}

if($act=='addin'){
	
$num = $_POST['num'];	
	
require(DR.'/modules/mod.sitemap/uploadsitemap.php');
	
if($num == 0){	
System::notification('Сгенерирована карта сайта '.$protocol.''.SERVER.'/sitemap.xml', 'g');
echo'<div class="msg">Файл sitemap.xml карты сайта успешно создан</div>';
}elseif($num == 1){
System::notification('Карта сайта '.$protocol.''.SERVER.'/sitemap.xml обновлена', 'g');
echo'<div class="msg">Файл sitemap.xml карты сайта обновлен</div>';	
}		

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php
	
}	

if($act=='cfg'){
	
$checkedx = ($show_style == 1)?'checked':'';

echo'<div class="header"><h1>Генератор карты сайта</h1></div>
<div class="menu_page"><a href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
<div class="content">

<h2>Настройки</h2>

<form action="module.php?module='.$MODULE.'" method="post">
<INPUT TYPE="hidden" NAME="act" VALUE="addcfg">
<table class="tblform">
<tr>
<td>Использовать стили шаблона:</td>
<td class="middle"><input type="checkbox" name="show_style" value="x" '.$checkedx.'></td>
</tr>
<tr>
<td>Список исключаемых страниц:</td>
<td><textarea name="filtr_page" rows="20" cols="100" style="width: 380px;height:70px;">'.$filtr_page.'</textarea><br>
<span class="comment">Вводить через запятую идентификаторы страниц, ссылки <br>на которые нужно исключить из карты сайта.</span>
</td>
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
	
	$filtr_page = htmlspecialchars(specfilter($_POST['filtr_page']));
	$show_style = isset($_POST['show_style']) && $_POST['show_style'] == 'x'?'1':'0';

$inset = '<?php
$filtr_page = \''.$filtr_page.'\';
$show_style = \''.$show_style.'\';
?>';
	
	filefputs(DR.'/modules/'.$MODULE.'/cfg.dat', $inset,'w+');

	echo'<div class="msg">Настройки сохранены</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=cfg\';', 3000);
</script>
<?php
}

if($act=='sorting'){
	
?>
<script>
var info = '<div class="a"><p style="padding-bottom:5px;">Перенос ссылок по строкам внутри списка. Строка 1 – с какой строки идет перенос ссылки. Строка 2 – строка, на которую переносится ссылка.</p>'+
'</div><div class="b" style="clear:both;">'+
'<button type="button" onclick="closewindow(\'window\');">Закрыть</button>'+
'</div>';
</script>
<?php	

echo'<div class="header"><h1>Генератор карты сайта</h1></div>
<div class="menu_page"><a href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
<div class="content">

<h2>Сортировка ссылок</h2>

<form style="margin-bottom:30px;" action="module.php?module='.$MODULE.'" method="post">
<p>Сортировка ссылок (<a href="javascript:void(0);" onclick="openwindow(\'window\', 650, \'auto\', info);">Инфо</a>)</p>
<INPUT TYPE="hidden" NAME="act" VALUE="addsorting">
<input style="width: 70px;" type="text" name="str1" value="" placeholder="Стр. 1">
<input style="width: 70px;" type="text" name="str2" value="" placeholder="Стр. 2">
<button style="min-width: 50px;padding:8px 0;" type="submit" name="btn">&#8594;</button><br>
</form>


<table class="tables" style="width:510px;">
<tr>
<td class="tables_head" style="text-align:left;">URL</td>
</tr>';

$listPages = System::listPages();

$nom = count($listPages);
	
for($i = 0; $i < $nom; ++$i){	
	
$num = $i+1;
	
echo'<tr>
<td style="text-align:left;">'.$num.'. '.$protocol.''.SERVER.'/'.str_replace($Config->indexPage, '', $listPages[$i]).'</td>
</tr>
';	
}	

echo'
</table>
</div>';

}

if($act=='addsorting'){
		
$str1 = htmlspecialchars(specfilter($_POST['str1']));
$str2 = htmlspecialchars(specfilter($_POST['str2']));

if($str1 == '' && $str2 == ''){
echo'<div class="msg">Ошибка! Поля не заполнены</div>';	
}elseif($str1 == ''){
echo'<div class="msg">Ошибка! Поле первой строки не заполнено</div>';	
}elseif($str2 == ''){
echo'<div class="msg">Ошибка! Поле второй строки не заполнено</div>';		
}elseif($str1 == $str2){
echo'<div class="msg">Ошибка! Значения полей не могут быть равны.</div>';	
}else{
	
$listPages = System::listPages();
$nom = count($listPages);
$n1 = $str1-1;
$n2 = $str2-1;

if($str1 > $str2){
$n3 = $n1+1;
}elseif($str1 < $str2){
$n2 = $n2+1;
$n3 = $n1;	
}

array_splice($listPages, $n2, 0, $listPages[$n1]);
unset($listPages[$n3]);
$listPages = array_values($listPages);

if($n1 > 0 && $n2 > 0){
  filefputs(DR.'/data/pages/list.dat', json_encode($listPages),'w+');
  echo'<div class="msg">Строка успешно перенесена</div>';
}else{
  echo'<div class="msg">Строку с индексной страницей переносить нельзя</div>';
}

}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=sorting\';', 3000);
</script>
<?php
}

?>