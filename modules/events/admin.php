<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_module_settings('events'));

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
 
	echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module='.$MODULE.'&act=cfg">Настройки</a><a class="link" href="module.php?module='.$MODULE.'&act=info">Информация о RSS-ленте</a></div>
    <div class="content">

	<table class="tables">
    <tr>
    <td class="tables_head">Список событий</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(DR.'/data/storage/module.events/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список событий пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
	
    $num = $nom-$i-1;	
		
    $nom_file = trim($arr_file[$i]);
    extract(sps_fields(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat',['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss','data_event','last_edit_date','title_event','keywords_event','description_event']));
	
	echo'<tr>
    <td><b>'.$name_event.'</b><br><span style="font-size:12px;">URL: <a href="//'.SERVER.'/'.$idPage.'/'.$nom_file.'" target="_blank">'.SERVER.'/'.$idPage.'/'.$nom_file.'</a></td>
	<td>
	'.sps_admin_row_button($MODULE,'up_link',$num,$arr_file[$i],'Вверх').' &nbsp; 
	'.sps_admin_row_button($MODULE,'down_link',$num,$arr_file[$i],'Вниз').' &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&nom_file='.$nom_file.'">Редактировать</a> &nbsp;
    '.sps_admin_row_button($MODULE,'dell',$num,$arr_file[$i],'Удалить').'
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';	
	
}



if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление события</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'
	<input type="hidden" name="data_for_rss" value="'.date("D, d M Y").'">
	<input type="hidden" name="time_for_rss" value="'.date("H:i:s O").'">
	<input type="hidden" name="last_edit_date" value="'.time().'">
	

    <table class="tblform">
	<tr>
    <td>Заголовок события:</td>
    <td><input type="text" id="header" name="name_event" value=""></td>
    </tr>
	<tr>
    <td>Содержание события:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;"></TEXTAREA>';
	if($Config->wysiwyg){
	    if(Module::isWysiwyg($Config->wysiwyg)){
		    require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	    }
    }
	echo'</div>
	</td>
    </tr>
	<tr>
    <td>Ссылка на фото превью:</td>
    <td>
	<input type="text" name="link_img" value="/modules/'.$MODULE.'/default.jpg" id="inputimg">
	<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
	</td>
    </tr>
	<tr>
    <td>Фото (600х336):</td>
    <td><img src="/modules/'.$MODULE.'/default.jpg" alt="" id="img" style="width: 600px;">
    </td>
    </tr>
	<tr>
    <td>Дата события:</td>
    <td><input type="text" name="data_event" value=""><br><span class="comment">Внимание! Дата должна быть указана в формате D.M.Y,<br>где D - день, M - месяц, Y - год. Пример: 01.01.2024.</span></td>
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
    <td>Титульный заголовок (title):</td>
    <td><input type="text" name="title_event" value=""></td>
    </tr>
	<tr>
    <td>Ключевые слова (keywords):</td>
    <td><textarea name="keywords_event" rows="20" cols="100" style="width:380px;height:70px;"></textarea></td>
    </tr>
    <tr>
    <td>Описание (description):</td>
    <td><textarea name="description_event" rows="20" cols="100" style="width:380px;height:70px;"></textarea></td>
    </tr>
	<tr>
    <td>Идентификатор страницы:</td>
    <td><input type="text" id="id" name="id_event" value="'.uniqid().'"><br><a href="javascript:void(0);" onclick="document.getElementById(\'id\').value = urlRusLat(document.getElementById(\'header\').value)">Сгенерировать из заголовка</a></td>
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
	
if(!trim($_POST['name_event']) || !trim($_POST['data_event'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}	

$name_event = htmlspecialchars(specfilter($_POST['name_event']));
$content = $_POST['content'];
$link_img = htmlspecialchars(specfilter($_POST['link_img']));
$link_file = htmlspecialchars(specfilter($_POST['link_file']));
$link_source = htmlspecialchars(specfilter($_POST['link_source']));
$data_for_rss = htmlspecialchars(specfilter($_POST['data_for_rss']));
$time_for_rss = htmlspecialchars(specfilter($_POST['time_for_rss']));
$data_event = htmlspecialchars(specfilter($_POST['data_event']));
$last_edit_date = htmlspecialchars(specfilter($_POST['last_edit_date']));
$title_event = htmlspecialchars(specfilter($_POST['title_event']));
$keywords_event = htmlspecialchars(specfilter($_POST['keywords_event']));
$description_event = htmlspecialchars(specfilter($_POST['description_event']));	
$id_event = $_POST['id_event'] ?? null;
if (!System::validPath($id_event)) {http_response_code(400); return;}
if (($nom_file ?? null)!==$id_event && is_file(DR.'/data/storage/module.events/cfg_'.$id_event.'.dat')) {http_response_code(409);echo 'Этот ID уже занят.'; return;}

require_once dirname(__DIR__).'/newstape/attachments.php';
[$imagetype,$length]=sps_news_cover_info(html_entity_decode($link_img,ENT_QUOTES,'UTF-8'));

$inset = '<?php
$name_event="'.$name_event.'";
$link_img="'.$link_img.'";
$imagetype="'.$imagetype.'";
$length="'.$length.'";
$link_file="'.$link_file.'";
$link_source="'.$link_source.'";
$data_for_rss="'.$data_for_rss.'";
$time_for_rss="'.$time_for_rss.'";
$data_event="'.$data_event.'";
$last_edit_date="'.$last_edit_date.'";
$title_event="'.$title_event.'";
$keywords_event="'.$keywords_event.'";
$description_event="'.$description_event.'";
?>';

filefputs(DR.'/data/storage/module.events/list.dat', $id_event."\n", 'a+');
filefputs(DR.'/data/storage/module.events/cfg_'.$id_event.'.dat', $inset, 'w+');
filefputs(DR.'/data/storage/module.events/content_'.$id_event.'.dat', $content, 'w+');






    echo'<div class="msg">Событие успешно добавлено</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php

}

if($act=='dell'){
    $str=$selectedRow['row'];
	
$nom_file=$selectedRow['id'];
if (!System::validPath($nom_file)) {http_response_code(400);return;}

    if(file_exists(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat')){extract(sps_fields(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat',['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss','data_event','last_edit_date','title_event','keywords_event','description_event']));}

    if(file_exists(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat')){unlink(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat');}
    if(file_exists(DR.'/data/storage/module.events/content_'.$nom_file.'.dat')){unlink(DR.'/data/storage/module.events/content_'.$nom_file.'.dat');}
			
	//Удаляем из списка
	$file_list = file(DR.'/data/storage/module.events/list.dat');		
	$nom = count($file_list);
	$f = fopen(DR.'/data/storage/module.events/list.dat', 'w+');
		for($i = 0; $i < $nom; ++$i){
			if($str != $i){
				fputs($f,$file_list[$i]);
			}
		}
	fclose($f);
	
	$arr_file = file(DR.'/data/storage/module.events/list.dat');
	$arr_file = array_reverse($arr_file);
    $nom = count($arr_file);
	




echo'<div class="msg">Событие успешно удалено</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php			
			
}

if($act=='cfg'){
		
echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Настройки</h2>

    <form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addcfg">'.sps_admin_csrf_input().'
	
    <table class="tblform">
    <tr>
    <td>Идентификатор страницы вывода модуля:</td>
    <td><input type="text" name="idPage" value="'.$idPage.'" size="50"></td>
    </tr>
	<tr>
    <td>Количество событий в видимом блоке:</td>
    <td><input type="text" name="amt_news" value="'.$amt_events.'" size="50" style="width:45px;"></td>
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
	$amt_events = htmlspecialchars(specfilter($_POST['amt_news']));
	$name_rss = htmlspecialchars(specfilter($_POST['name_rss']));
	$description_rss = htmlspecialchars(specfilter($_POST['description_rss']));
	$amt_rss = htmlspecialchars(specfilter($_POST['amt_rss']));
	
try {sps_module_settings_save($MODULE,compact('idPage','amt_events','name_rss','description_rss','amt_rss'));}
catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_panel_h($e->getMessage()).'</p>';return;}



	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=cfg\';', 3000);
</script>
<?php
}

if($act=='editor'){
	
$nom_file=$_GET['nom_file'] ?? null;
if (!System::validPath($nom_file)) {http_response_code(400); return;}

extract(sps_fields(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat',['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss','data_event','last_edit_date','title_event','keywords_event','description_event']));


	echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование события "'.$name_event.'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().'
	<input type="hidden" name="nom_file" value="'.$nom_file.'">
	<input type="hidden" name="old_link_img" value="'.$link_img.'">
	<input type="hidden" name="data_for_rss" value="'.$data_for_rss.'">
	<input type="hidden" name="time_for_rss" value="'.$time_for_rss.'">
	<input type="hidden" name="last_edit_date" value="'.$last_edit_date.'">

    <table class="tblform">
	<tr>
    <td>Заголовок события:</td>
    <td><input type="text" id="header" name="name_event" value="'.$name_event.'"></td>
    </tr>
	<tr>
    <td>Содержание события:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;">'.htmlspecialchars(file_get_contents(DR.'/data/storage/module.events/content_'.$nom_file.'.dat'), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</TEXTAREA>';
	if($Config->wysiwyg){
	    if(Module::isWysiwyg($Config->wysiwyg)){
		    require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	    }
    }
	echo'</div>
	</td>
    </tr>
	<tr>
    <td>Ссылка на фото превью:</td>
    <td>
	<input type="text" name="link_img" value="'.$link_img.'" id="inputimg">
	<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
	</td>
    </tr>
	<tr>
    <td>Фото (600х336):</td>
    <td><img src="'.$link_img.'" alt="" id="img" style="width: 600px;">
    </td>
    </tr>
	<tr>
    <td>Дата события:</td>
    <td><input type="text" name="data_event" value="'.$data_event.'"><br><span class="comment">Внимание! Дата должна быть указана в формате D.M.Y,<br>где D - день, M - месяц, Y - год. Пример: 01.01.2024.</span></td>
    </tr>	
	<tr>
    <td>Ссылка на файл:</td>
    <td><input type="text" name="link_file" value="'.$link_file.'"></td>
    </tr>
	<tr>
    <td>Ссылка на источник:</td>
    <td><input type="text" name="link_source" value="'.$link_source.'"></td>
    </tr>
	<tr>
    <td>Титульный заголовок (title):</td>
    <td><input type="text" name="title_event" value="'.$title_event.'"></td>
    </tr>
	<tr>
    <td>Ключевые слова (keywords):</td>
    <td><textarea name="keywords_event" rows="20" cols="100" style="width:380px;height:70px;">'.$keywords_event.'</textarea></td>
    </tr>
    <tr>
    <td>Описание (description):</td>
    <td><textarea name="description_event" rows="20" cols="100" style="width:380px;height:70px;">'.$description_event.'</textarea></td>
    </tr>
	<tr>
    <td>Идентификатор страницы:</td>
    <td><input type="text" id="id" name="id_event" value="'.$nom_file.'"><br><a href="javascript:void(0);" onclick="document.getElementById(\'id\').value = urlRusLat(document.getElementById(\'header\').value)">Сгенерировать из заголовка</a></td>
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
	
$nom_file=$_POST['nom_file'] ?? null;
if (!System::validPath($nom_file) || !is_file(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat')) {http_response_code(400); return;}
$id_event = $_POST['id_event'] ?? null;
if (!System::validPath($id_event)) {http_response_code(400); return;}
if (($nom_file ?? null)!==$id_event && is_file(DR.'/data/storage/module.events/cfg_'.$id_event.'.dat')) {http_response_code(409);echo 'Этот ID уже занят.'; return;}
$name_event = htmlspecialchars(specfilter($_POST['name_event']));
$content = $_POST['content'];
$link_img = htmlspecialchars(specfilter($_POST['link_img']));
$link_file = htmlspecialchars(specfilter($_POST['link_file']));
$link_source = htmlspecialchars(specfilter($_POST['link_source']));
$data_advt = htmlspecialchars(specfilter($_POST['data_advt']));
$data_for_rss = htmlspecialchars(specfilter($_POST['data_for_rss']));
$time_for_rss = htmlspecialchars(specfilter($_POST['time_for_rss']));
$data_event = htmlspecialchars(specfilter($_POST['data_event']));
$last_edit_date = htmlspecialchars(specfilter($_POST['last_edit_date']));
$title_event = htmlspecialchars(specfilter($_POST['title_event']));
$keywords_event = htmlspecialchars(specfilter($_POST['keywords_event']));
$description_event = htmlspecialchars(specfilter($_POST['description_event']));	
require_once dirname(__DIR__).'/newstape/attachments.php';
[$imagetype,$length]=sps_news_cover_info(html_entity_decode($link_img,ENT_QUOTES,'UTF-8'));

$inset = '<?php
$name_event="'.$name_event.'";
$link_img="'.$link_img.'";
$imagetype="'.$imagetype.'";
$length="'.$length.'";
$link_file="'.$link_file.'";
$link_source="'.$link_source.'";
$data_for_rss="'.$data_for_rss.'";
$time_for_rss="'.$time_for_rss.'";
$data_event="'.$data_event.'";
$last_edit_date="'.$last_edit_date.'";
$title_event="'.$title_event.'";
$keywords_event="'.$keywords_event.'";
$description_event="'.$description_event.'";
?>';

filefputs(DR.'/data/storage/module.events/cfg_'.$id_event.'.dat', $inset, 'w+');
filefputs(DR.'/data/storage/module.events/content_'.$id_event.'.dat', $content, 'w+');


if($nom_file != $id_event){
	
	$fopen=file(DR.'/data/storage/module.events/list.dat');//открываем файл
    foreach($fopen as $key=>$value){
    if(trim($value)===$nom_file){// если нашли
    array_splice($fopen, $key, 1, $id_event."\n"); // заменили
    }
    $f=fopen(DR.'/data/storage/module.events/list.dat', 'w'); // переписали файл
    for($i=0;$i<count($fopen);$i++){
    fwrite($f,$fopen[$i]);
    }
    fclose($f);
    }
}



if($nom_file != $id_event){	
	if(file_exists(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat')){unlink(DR.'/data/storage/module.events/cfg_'.$nom_file.'.dat');}
	if(file_exists(DR.'/data/storage/module.events/content_'.$nom_file.'.dat')){unlink(DR.'/data/storage/module.events/content_'.$nom_file.'.dat');}
    echo'<div class="msg">Изменения сохранены с новым идентификаторм страницы: '.$id_event.'</div>';
}else{
    echo'<div class="msg">Изменения сохранены</div>';
}	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&nom_file=<?php echo $id_event;?>\';', 3000);
</script>
<?php	
}


if($act=='info'){
	
$arr_file = file(DR.'/data/storage/module.events/list.dat');
$nom = count($arr_file);

if($nom == 0){
	
	echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div id="menu_page" class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
	<div class="content">
	    <h2>Информация о RSS-ленте</h2>
		<p>Сейчас не создано ни одного события, ленты RSS и JSON пока пусты.</p>
	</div>';
	}else{
	echo'<div class="header"><h1>Управление модулем "События"</h1></div>
	<div id="menu_page" class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
	<div class="content">
	    <h2>Информация о RSS-ленте</h2>
		<p>RSS-лента: <b>'.$name_rss.'</b></p>
		<p>RSS-лента находится по адресу <a href="'.$protocol.''.SERVER.'/events-rss.xml" target="_blank">'.$protocol.''.SERVER.'/events-rss.xml</a></p>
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