<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_module_settings('mod.sitemap'));

if($act=='index'){
echo'<div class="header"><h1>Генератор карты сайта</h1></div>
<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a> <a class="link" href="module.php?module='.$MODULE.'&amp;act=cfg">Настройки</a> <a class="link" href="module.php?module='.$MODULE.'&amp;act=sorting">Сортировка ссылок</a></div>
<div class="content">';
	
echo '<p><a href="/sitemap.xml">Открыть карту сайта</a></p><p>Карта формируется из общедоступных страниц и карточек при каждом запросе. В редакторе страницы можно исключить весь раздел.</p></div>';
}

if($act=='cfg'){
	
$checkedx = ($show_style == 1)?'checked':'';

echo'<div class="header"><h1>Генератор карты сайта</h1></div>
<div class="menu_page"><a href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
<div class="content">

<h2>Настройки</h2>

<form action="module.php?module='.$MODULE.'" method="post">
<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf']).'">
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
    sps_admin_post();
	
	$filtr_page = implode(',', array_filter(array_map('trim', explode(',', $_POST['filtr_page'] ?? '')), [System::class, 'validPath']));
	$show_style = isset($_POST['show_style']) && $_POST['show_style'] == 'x'?'1':'0';

try {sps_module_settings_save($MODULE,compact('filtr_page','show_style'));}
catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_panel_h($e->getMessage()).'</p>';return;}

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
<input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf']).'">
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
		
sps_admin_post();
$listPages = System::listPages();
$from = filter_var($_POST['str1'] ?? null, FILTER_VALIDATE_INT);
$to = filter_var($_POST['str2'] ?? null, FILTER_VALIDATE_INT);
if (!$from || !$to || $from < 2 || $to < 2 || $from > count($listPages) || $to > count($listPages) || $from === $to) {
    echo '<div class="msg">Укажите две разные строки со второй до последней.</div>';
} else {
    $moved = array_splice($listPages, $from - 1, 1);
    array_splice($listPages, $to - 1, 0, $moved);
    $saved = filefputs(sps_data_root().'/pages/list.dat', json_encode(array_values($listPages), JSON_FLAGS), 'w+');
    echo '<div class="msg">'.($saved ? 'Строка успешно перенесена' : 'Ошибка сохранения порядка').'</div>';
}

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=sorting\';', 3000);
</script>
<?php
}

?>