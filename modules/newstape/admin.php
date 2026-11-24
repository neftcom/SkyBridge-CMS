<?php
if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_fields(__DIR__.'/cfg.dat',['idPage','amt_news','name_rss','description_rss','amt_rss']));
require_once __DIR__.'/storage.php';
if (in_array($act,['up_link','down_link','addblock','edblock','dell'],true)) {
    $newsLock=fopen(DR.'/data/storage/module.newstape/write.lock','c');
    if (!$newsLock || !flock($newsLock,LOCK_EX)) { http_response_code(503); exit('Новость занята.'); }
}


?>
<script>
var iframefiles = '<div class="a"><iframe src="iframefiles.php?id=inputimg" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="document.getElementById(\'inputimg\').value = \'/modules/<?php echo $MODULE;?>/default.jpg\';closewindow(\'window\');">Вставить фото по умолчанию</button> '+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';

function dellblock(str){
return '<div class="a">Подтвердите удаление новости</div>' +
	'<div class="b">' +
	'<button type="button" onClick="window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=dell&str='+str+'\';">Удалить</button> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div>';
}
</script>
<?php

if($act=='index'){
	

    echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module='.$MODULE.'&act=cfg">Настройки</a><a class="link" href="module.php?module='.$MODULE.'&act=info">Информация о RSS-ленте</a></div>
    <div class="content">

	<table class="tables">
    <tr>
    <td class="tables_head">Список новостей</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(DR.'/data/storage/module.newstape/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список новостей пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
	
    $num = $nom-$i-1;	
		
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td style="width:70%;"><b>'.$cfg_file[1].'</b><br><span style="font-size:12px;">Дата публикации: '.$cfg_file[2].'<br>Дата редактирования: '.date("d.m.Y H:i:s", $cfg_file[9]).'</span></td>
	<td>
	<a href="module.php?module='.$MODULE.'&act=up_link&amp;str_file='.$num.'" title="Переместить вверх">Вверх</a> &nbsp; 
	<a href="module.php?module='.$MODULE.'&act=down_link&amp;str_file='.$num.'" title="Переместить вниз">Вниз</a> &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&str='.$num.'">Редактировать</a> &nbsp;
    <a href="javascript:void(0);" onclick="openwindow(\'window\', 650, \'auto\', dellblock(\''.$num.'\'));">Удалить</a>
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';	
	
}

if($act=='down_link'){
$str_file = htmlspecialchars(specfilter($_GET['str_file']));
if(is_numeric($str_file)){
$links_list = file(DR.'/data/storage/module.newstape/list.dat');
$nom = count($links_list);
if($str_file > 0){
$up_str_file = $str_file - 1;
$tmp_str = $links_list[$up_str_file];//Верхнюю строку сохраняем в временную переменную
$links_list[$up_str_file] = $links_list[$str_file];//Верхнюю строку заменяем на нижнюю
$links_list[$str_file] = $tmp_str;//нижнюю заменяем на верхнюю которая была сохранена
//перезаписываем файл
sps_news_atomic(DR.'/data/storage/module.newstape/list.dat',implode('',$links_list));
echo'<div class="msg">Новость успешно перенесена</div>';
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

if($act=='up_link'){
$str_file = htmlspecialchars(specfilter($_GET['str_file']));
if(is_numeric($str_file)){
$links_list = file(DR.'/data/storage/module.newstape/list.dat');
$nom = count($links_list);
if($str_file < ($nom - 1)){
$down_str_file = $str_file + 1;
$tmp_str = $links_list[$down_str_file];//Нижнюю строку сохраняем во временную переменную
$links_list[$down_str_file] = $links_list[$str_file];//Нижнюю строку заменяем на верхнюю
$links_list[$str_file] = $tmp_str;//верхнюю заменяем на нижнюю, которая была сохранена
//перезаписываем файл
sps_news_atomic(DR.'/data/storage/module.newstape/list.dat',implode('',$links_list));
echo'<div class="msg">Новость успешно перенесена</div>';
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

if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление новости</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">
	<input type="hidden" name="data_for_rss" value="'.date("D, d M Y").'">
	<input type="hidden" name="time_for_rss" value="'.date("H:i:s O").'">

    <table class="tblform">
    <tr>
    <td>ID новости:</td>
    <td><input type="text" name="id_news" value="'.time().'"></td>
    </tr>
	<tr>
    <td>Заголовок новости:</td>
    <td><input type="text" name="name_news" value=""></td>
    </tr>
	<tr>
    <td>Содержание новости:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;"></TEXTAREA>
	</div>
	</td>
    </tr>
	<tr>
    <td>Дата публикации новости:</td>
    <td><input type="text" name="data_news" value="'.date("d.m.Y").'"></td>
    </tr>
	<tr>
    <td>Ссылка на ролик:</td>
    <td><input type="text" name="link_video" value=""></td>
    </tr>
	<tr>
    <td>Ссылка на фото превью:</td>
    <td>
	<input type="text" name="link_prev" value="/modules/'.$MODULE.'/default.jpg" id="inputimg">
	<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
	</td>
    </tr>
	<tr>
    <td>Фото (600х336):</td>
    <td><img src="/modules/'.$MODULE.'/default.jpg" alt="" id="img" style="width: 600px;">
    </td>
    </tr>
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value=""></td>
    </tr>
	<tr>
    <td>Ссылка на источник:</td>
    <td><input type="text" name="link_source" value=""></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>
    </form>

    </div>';
	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
}

if($act=='addblock'){
	
    $id = htmlspecialchars(specfilter($_POST['id_news']));
	$name_news = htmlspecialchars(specfilter($_POST['name_news']));
	$content = $_POST['content'];
	$data_news = htmlspecialchars(specfilter($_POST['data_news']));
	$data_for_rss = htmlspecialchars(specfilter($_POST['data_for_rss']));
	$time_for_rss = htmlspecialchars(specfilter($_POST['time_for_rss']));
	$link_video = htmlspecialchars(specfilter($_POST['link_video']));
	$link_prev = htmlspecialchars(specfilter($_POST['link_prev']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));
	$link_source = htmlspecialchars(specfilter($_POST['link_source']));
	$last_edit_date = time();
	
	
	
	if(!trim($_POST['name_news'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}

if(str_starts_with($link_prev,'/files/') && !str_contains($link_prev,'..') && is_file(DR.$link_prev)){
$imagetype = mime_content_type(DR.''.$link_prev);	
$length = filesize(DR.''.$link_prev);
}else{
$imagetype = '';
$length = '';	
}

	
	if (str_contains(implode('',[$name_news,$data_news,$link_file,$link_video,$link_prev,$link_source,$data_for_rss,$time_for_rss]),'^')) {
        echo '<p>Поля новости содержат недопустимый разделитель.</p>'; return;
    }
    $inset = $id.'^'.$name_news.'^'.$data_news.'^'.$link_file.'^'.$link_video.'^'.$link_prev.'^'.$link_source.'^'.$data_for_rss.'^'.$time_for_rss.'^'.$last_edit_date.'^'.$length.'^'.$imagetype.'^';
	
	try {
        sps_news_save(null,$id,$inset,$content);
    } catch (RuntimeException $error) { echo htmlspecialchars($error->getMessage()); return; }
    flock($newsLock,LOCK_UN);
    require_once DR.'/modules/telegram/client.php';
    try {
        if (sps_tg_settings()['auto']) echo '<p>'.htmlspecialchars(sps_tg_publish($id)).'</p>';
    } catch (Throwable $error) { echo '<p>Новость сохранена. Telegram: '.htmlspecialchars($error->getMessage()).'</p>'; }
    echo'<div class="msg">Новость успешно добавлена</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

$arr_file = file(DR.'/data/storage/module.newstape/list.dat');	
$cfg_file = explode('^',$arr_file[$str]);

echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование новости "'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id_old" value="'.$cfg_file[0].'">
	<input type="hidden" name="data_for_rss" value="'.$cfg_file[7].'">
	<input type="hidden" name="time_for_rss" value="'.$cfg_file[8].'">
	<input type="hidden" name="old_link_prev" value="'.$cfg_file[5].'">

    <table class="tblform">
	<tr>
    <td>ID новости:</td>
    <td><input type="text" name="id_news" value="'.$cfg_file[0].'"></td>
    </tr>
    <tr>
    <td>Заголовок новости:</td>
    <td><input type="text" name="name_news" value="'.$cfg_file[1].'"></td>
    </tr>
	<tr>
    <td>Содержание новости:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;">'.htmlspecialchars(file_get_contents(DR.'/data/storage/module.newstape/txt-'.$cfg_file[0].'.dat'), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</TEXTAREA>
	</div>
	</td>
    </tr>
	<tr>
    <td>Дата публикации новости:</td>
    <td><input type="text" name="data_news" value="'.$cfg_file[2].'"></td>
    </tr>
	<tr>
    <td>Ссылка на ролик:</td>
    <td><input type="text" name="link_video" value="'.$cfg_file[4].'"></td>
    </tr>
	<tr>
    <td>Ссылка на фото превью:</td>
    <td>
	<input type="text" name="link_prev" value="'.$cfg_file[5].'" id="inputimg">
	<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
	</td>
    </tr>
	<tr>
    <td>Фото (600х336):</td>
    <td><img src="'.$cfg_file[5].'" alt="" id="img" style="width: 600px;">
    </td>
    </tr>
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value="'.$cfg_file[3].'"></td>
    </tr>
	<tr>
    <td>Ссылка на источник:</td>
    <td><input type="text" name="link_source" value="'.$cfg_file[6].'"></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>	
    </form>

    </div>';	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
}

if($act=='edblock'){
	
    $str = $_POST['str'];
	$id_old = htmlspecialchars(specfilter($_POST['id_old']));
	$id = htmlspecialchars(specfilter($_POST['id_news']));
	$name_news = htmlspecialchars(specfilter($_POST['name_news']));
	$content = $_POST['content'];
	$data_news = htmlspecialchars(specfilter($_POST['data_news']));
	$data_for_rss = htmlspecialchars(specfilter($_POST['data_for_rss']));
	$time_for_rss = htmlspecialchars(specfilter($_POST['time_for_rss']));
	$link_video = htmlspecialchars(specfilter($_POST['link_video']));
	$link_prev = htmlspecialchars(specfilter($_POST['link_prev']));
	$old_link_prev = htmlspecialchars(specfilter($_POST['old_link_prev']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));
	$link_source = htmlspecialchars(specfilter($_POST['link_source']));
	$last_edit_date = time();
	
if(str_starts_with($link_prev,'/files/') && !str_contains($link_prev,'..') && is_file(DR.$link_prev)){
$imagetype = mime_content_type(DR.''.$link_prev);	
$length = filesize(DR.''.$link_prev);
}else{
$imagetype = '';
$length = '';	
}	
	
	if (str_contains(implode('',[$name_news,$data_news,$link_file,$link_video,$link_prev,$link_source,$data_for_rss,$time_for_rss]),'^')) {
        echo '<p>Поля новости содержат недопустимый разделитель.</p>'; return;
    }
    $inset = $id.'^'.$name_news.'^'.$data_news.'^'.$link_file.'^'.$link_video.'^'.$link_prev.'^'.$link_source.'^'.$data_for_rss.'^'.$time_for_rss.'^'.$last_edit_date.'^'.$length.'^'.$imagetype.'^';
		
	try {
        sps_news_save($id_old,$id,$inset,$content);
    } catch (RuntimeException $error) { echo htmlspecialchars($error->getMessage()); return; }
    if($id != $id_old){
    echo'<div class="msg">Изменения сохранены с новым идентификаторм: '.$id.'</div>';
}else{
    echo'<div class="msg">Изменения сохранены</div>';
}	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

if($act=='dell'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

   $file_list = file(DR.'/data/storage/module.newstape/list.dat');

   $file_cfg = explode('^',$file_list[$str]);

	if (!isset($file_list[$str]) || !System::validPath($file_cfg[0])) { http_response_code(404); return; }
    unset($file_list[$str]);
    sps_news_atomic(DR.'/data/storage/module.newstape/list.dat',implode('',$file_list));
    $bodyFile=DR.'/data/storage/module.newstape/txt-'.$file_cfg[0].'.dat';
    if (is_file($bodyFile)) unlink($bodyFile);
    
	




	echo'<div class="msg">Новость удалена</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php
}

if($act=='cfg'){
		
echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Настройки</h2>

    <form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addcfg">
	
    <table class="tblform">
    <tr>
    <td>Идентификатор страницы вывода модуля:</td>
    <td><input type="text" name="idPage" value="'.$idPage.'" size="50"></td>
    </tr>
	<tr>
    <td>Количество новостей в видимом блоке:</td>
    <td><input type="text" name="amt_news" value="'.$amt_news.'" size="50" style="width:45px;"></td>
    </tr>
	<tr>
    <td>Название RSS-ленты:</td>
    <td><input type="text" name="name_rss" value="'.$name_rss.'" size="50"></td>
    </tr>
	<tr>
    <td>Описание RSS-ленты:</td>
    <td><input type="text" name="description_rss" value="'.$description_rss.'" size="50"></td>
    </tr>
	<tr>
    <td>Количество новостей в RSS-ленте:</td>
    <td><input type="text" name="amt_rss" value="'.$amt_rss.'" size="50" style="width:45px;"></td>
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

    $idPage = htmlspecialchars(specfilter($_POST['idPage']));
	$amt_news = htmlspecialchars(specfilter($_POST['amt_news']));
	$name_rss = htmlspecialchars(specfilter($_POST['name_rss']));
	$description_rss = htmlspecialchars(specfilter($_POST['description_rss']));
	$amt_rss = htmlspecialchars(specfilter($_POST['amt_rss']));
	
$inset = '<?php
$idPage="'.$idPage.'";
$amt_news="'.$amt_news.'";
$name_rss="'.$name_rss.'";
$description_rss="'.$description_rss.'";
$amt_rss="'.$amt_rss.'";
?>';	

filefputs(DR.'/modules/'.$MODULE.'/cfg.dat', $inset, 'w+');


	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=cfg\';', 3000);
</script>
<?php
}

if($act=='info'){
	
$arr_file = file(DR.'/data/storage/module.newstape/list.dat');
$nom = count($arr_file);

if($nom == 0){
	
	echo'<div id="header" class="header"><h1>Управление модулем "Новости""</h1></div>
	<div id="menu_page" class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
	<div class="content">
	    <h2>Информация о RSS-ленте</h2>
		<p>Сейчас не создано ни одной новости, ленты RSS и JSON пока пусты.</p>
	</div>';
	}else{
	echo'<div id="header" class="header"><h1>Управление модулем "Новости"</h1></div>
	<div id="menu_page" class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
	<div class="content">
	    <h2>Информация о RSS-ленте</h2>
		<p>RSS-лента: <b>'.$name_rss.'</b></p>
		<p>RSS-лента находится по адресу <a href="'.$protocol.''.SERVER.'/news-rss.xml" target="_blank">'.$protocol.''.SERVER.'/news-rss.xml</a></p>
	</div>';		
	}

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