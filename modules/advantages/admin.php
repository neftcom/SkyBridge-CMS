<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа
function sps_advantage_admin_image(string $url): string {
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (str_starts_with($url,'/files/')) $url='/vid/media-preview.php?path='.rawurlencode($url);
    return htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

?>
<script>
var iframefiles = '<div class="a"><iframe src="iframefiles.php?id=inputimg" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="document.getElementById(\'inputimg\').value = \'/modules/<?php echo $MODULE;?>/default.jpg\';closewindow(\'window\');">Вставить фото по умолчанию</button> '+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';

</script>
<?php


if($act=='index'){
 
	echo'
	
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head" colspan="2">Список компетенций</td>
    <td class="tables_head" style="text-align: right;">Действия</td>
    </tr>';
	
	$arr_file = file(sps_data_root().'/modules/advantages/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="3" style="text-align:left;">Список компетенций пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td style="width: 40px;"><img src="'.sps_advantage_admin_image($cfg_file[2]).'" alt="" style="width: 100%;"></td>
    <td>'.strip_tags($cfg_file[1]).sps_content_visibility_label('advantages',$cfg_file).'</td>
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
	<h2>Добавление компетенции</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    <table class="tblform">
    <tr><td>Видимость:</td><td>'.sps_content_visibility_select('advantages',[]).'</td></tr>
    <tr>
    <td>Текст:</td>
    <td><TEXTAREA NAME="txt_content" ROWS="20" COLS="100" style="width: 780px;height:60px;"></TEXTAREA><br>
	<span class="comment">Текст вводится в одну строку без преносов.</span></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="/modules/'.$MODULE.'/default.jpg" id="inputimg" data-preset-scope="advantages"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото (92x92):</td>
    <td><img src="/modules/'.$MODULE.'/default.jpg" alt="" id="img" style="width: 90px;">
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

if($act=='addblock'){
	
    $txt_content = is_string($_POST['txt_content'] ?? null)?htmlspecialchars(trim($_POST['txt_content']),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):'';
	if (!is_string($_POST['link_img'] ?? null) || !is_string($_POST['txt_content'] ?? null)) {http_response_code(422);return;}
    $link_img=htmlspecialchars(trim($_POST['link_img']),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
	
	if(!trim($_POST['txt_content'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}
	
	try {sps_content_simple_save('advantages',null,[$txt_content,$link_img],$_POST['content_visibility'] ?? null);} catch (Throwable $error) {http_response_code(422);echo '<p>'.sps_panel_h($error->getMessage()).'</p>';return;}
    echo'<div class="msg">Компетенция успешно добавлена</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
$str=filter_var($_GET['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);

$arr_file=file(sps_data_root().'/modules/advantages/list.dat');
if ($str===false || !isset($arr_file[$str])) {http_response_code(404);return;}
$cfg_file=explode('^',$arr_file[$str]);

echo'
	
    <div class="content">
	<h2>Редактирование компетенции "'.strip_tags($cfg_file[1]).'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().sps_editor_card_revision_input('advantages',$cfg_file[0]).'
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
    <tr><td>Видимость:</td><td>'.sps_content_visibility_select('advantages',$cfg_file).'</td></tr>
    <tr>
    <td>Текст:</td>
    <td><TEXTAREA NAME="txt_content" ROWS="20" COLS="100" style="width: 780px;height:60px;">'.htmlspecialchars(html_entity_decode($cfg_file[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</TEXTAREA><br>
	<span class="comment">Текст вводится в одну строку без преносов.</span></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="'.htmlspecialchars(html_entity_decode($cfg_file[2] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" id="inputimg" data-preset-scope="advantages"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото (92x92):</td>
    <td><img src="'.sps_advantage_admin_image($cfg_file[2]).'" alt="" id="img" style="width: 90px;">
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

if($act=='edblock'){
	
    $str=filter_var($_POST['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($str===false) {http_response_code(400);return;}
	$id = $_POST['id'];
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}
	$txt_content = is_string($_POST['txt_content'] ?? null)?htmlspecialchars(trim($_POST['txt_content']),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):'';
	if (!is_string($_POST['link_img'] ?? null) || !is_string($_POST['txt_content'] ?? null)) {http_response_code(422);return;}
    $link_img=htmlspecialchars(trim($_POST['link_img']),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
	
	try {sps_content_simple_save('advantages',$id,[$txt_content,$link_img],$_POST['content_visibility'] ?? null);} catch (Throwable $error) {http_response_code(422);echo '<p>'.sps_panel_h($error->getMessage()).'</p>';return;}
    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

// Deletion is handled atomically in system/admin-content.php.
?>
<script>
var inputimg = document.getElementById('inputimg');
if(inputimg){var lastinputimg = inputimg.value;
setInterval(function(){
	if (inputimg.value != lastinputimg) {
		const path=inputimg.value.trim();
		document.getElementById('img').src = path.startsWith('/files/')?'/vid/media-preview.php?path='+encodeURIComponent(path):path;
		lastinputimg = inputimg.value;
	}
}, 500);}
</script>