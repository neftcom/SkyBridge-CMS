<?php
if (!class_exists('System')) exit; // Запрет прямого доступа

?>
<script>
var iframefiles = '<div class="a"><iframe src="iframefiles.php?id=inputimg" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="document.getElementById(\'inputimg\').value = \'/modules/<?php echo $MODULE;?>/default.jpg\';closewindow(\'window\');">Вставить фото по умолчанию</button> '+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';

function dellblock(str){
return '<div class="a">Подтвердите удаление компетенции</div>' +
	'<div class="b">' +
	'<button type="button" onClick="window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=dell&str='+str+'\';">Удалить</button> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div>';
}
</script>
<?php


if($act=='index'){
 
	echo'<div class="header"><h1>Управление модулем "Наши компетенции"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a></div>
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head" colspan="2">Список компетенций</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(DR.'/data/storage/module.advantages/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="3" style="text-align:left;">Список компетенций пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td style="width: 40px;"><img src="'.$cfg_file[2].'" alt="" style="width: 100%;"></td>
    <td>'.strip_tags($cfg_file[1]).'</td>
	<td>
    <a href="module.php?module='.$MODULE.'&act=editor&str='.$i.'">Редактировать</a> &nbsp;
    <a href="javascript:void(0);" onclick="openwindow(\'window\', 650, \'auto\', dellblock(\''.$i.'\'));">Удалить</a>
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';	
	
}

if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Наши компетенции"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление компетенции</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">

    <table class="tblform">
    <tr>
    <td>Текст:</td>
    <td><TEXTAREA NAME="txt_content" ROWS="20" COLS="100" style="width: 780px;height:60px;"></TEXTAREA><br>
	<span class="comment">Текст вводится в одну строку без преносов.</span></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="/modules/'.$MODULE.'/default.jpg" id="inputimg"> 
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
	
    $txt_content = $_POST['txt_content'];
	$link_img = $_POST['link_img'];
	
	if(!trim($_POST['txt_content'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}
	
	$inset = time().'^'.$txt_content.'^'.$link_img.'^';
	
	filefputs(DR.'/data/storage/module.advantages/list.dat', $inset."\n", 'a+');

    echo'<div class="msg">Компетенция успешно добавлена</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

$arr_file = file(DR.'/data/storage/module.advantages/list.dat');	
$cfg_file = explode('^',$arr_file[$str]);

echo'<div class="header"><h1>Управление модулем "Наши компетенции"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование компетенции "'.strip_tags($cfg_file[1]).'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
    <tr>
    <td>Текст:</td>
    <td><TEXTAREA NAME="txt_content" ROWS="20" COLS="100" style="width: 780px;height:60px;">'.$cfg_file[1].'</TEXTAREA><br>
	<span class="comment">Текст вводится в одну строку без преносов.</span></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="'.$cfg_file[2].'" id="inputimg"> 
    <button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles);">Выбрать файл</button>
    </td>
    </tr>
    <tr>
    <td>Фото (92x92):</td>
    <td><img src="'.$cfg_file[2].'" alt="" id="img" style="width: 90px;">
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
	
    $str = $_POST['str'];
	$id = $_POST['id'];
	$txt_content = $_POST['txt_content'];
	$link_img = $_POST['link_img'];
	
	$inset = $id.'^'.$txt_content.'^'.$link_img.'^';
		
	$fopen=file(DR.'/data/storage/module.advantages/list.dat');//открываем файл
    foreach($fopen as $key=>$value){
    if(substr_count($value,$id)){// если нашли
    array_splice($fopen, $key, 1, $inset."\n"); // заменили
    }
    $f=fopen(DR.'/data/storage/module.advantages/list.dat', 'w'); // переписали файл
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
	
if(isset($_GET['str'])){$str = $_GET['str'];}

   $file_list = file(DR.'/data/storage/module.advantages/list.dat');

   $file_cfg = explode('^',$file_list[$str]);

	if(file_exists('..'.$file_cfg[2])){
		
		$arr= explode("/",$file_cfg[2]);
        count($arr);
        $img = $arr[count($arr)-1];
		if($img !== 'avatar.png'){
		unlink('..'.$file_cfg[2]);
		}
	}
		
			//Удаляем из списка
			$nom = count($file_list);
			$f = fopen(DR.'/data/storage/module.advantages/list.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str != $i){
					fputs($f,$file_list[$i]);
				}
			}
			fclose($f);
	

	echo'<div class="msg">Компетенция удалена</div>';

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