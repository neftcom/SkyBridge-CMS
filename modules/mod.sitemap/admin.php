<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_module_settings('mod.sitemap'));

if($act=='index'){
echo'

<div class="content">';
	
echo '<p><a href="/sitemap.xml">Открыть карту сайта</a></p><p>Карта формируется из общедоступных страниц и карточек при каждом запросе. В редакторе страницы можно исключить весь раздел. Порядок верхнего меню меняется только в разделе «Меню сайта».</p></div>';
}

if($act=='cfg'){
	
$checkedx = ($show_style == 1)?'checked':'';

echo'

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

// XML sitemap order follows the page registry. It is not a second site-menu editor.
?>
