<?php
include('../../system/global.dat');
$info = Module::info('file_manager');
$file_size = $info['file_size'];

if($status == 'admin'){
header('Content-type: text/html; charset=utf-8');
header('X-XSS-Protection: 0');
header('Expires: Mon, 11 Jul 1991 03:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
function is_img($fname){
	$f = explode(".",$fname);
	$f = strtolower($f[count($f) - 1]);
	return 
	$f == 'gif'||
	$f == 'jpg'||
	$f == 'jpeg'||
	$f == 'png'||
	$f == 'webp'||
	$f == 'ico'?true:false;
}

$pap=explode('/',REFERER);
if(isset($_COOKIE['alias'])){
$alias = $_COOKIE['alias'];
}else{
setcookie('alias',$pap[3],0,'/');
$alias = $pap[3];
}
?>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=1300">
<title>Панель управления</title>
<link rel="StyleSheet" type="text/css" href="../../<?php echo $alias;?>/include/style.min.css">
<style>
.tables td.tables_head{font-size:16px;}
.tables td,.tables td a{font-size:14px;}
.notice {
display:inline-block;
padding:10px 15px;
background:#6AD275;
border:1px solid #5FBE68;
color:#fff;
-webkit-border-radius: 3px; 
-moz-border-radius: 3px; 
border-radius: 3px;
}
.notice-error {
display:inline-block;
padding:10px 15px;
background:#E35757;
border:1px solid #f00;
color:#fff;
-webkit-border-radius: 3px; 
-moz-border-radius: 3px; 
border-radius: 3px;
}
.btn-up {
display:inline-block;
width:165px;
padding:15px 0;
font-size:14px;
text-align:center;
border:1px solid #0278b8;
background-color:#0288d1;
border-radius:2px;
color:#fff;
cursor:pointer;
}
.btn-up:hover {
border:1px solid #0288d1;
background-color:#0298ea;;
}
.message{
width:150px;
padding:6px 8px;
font-size:12px;
text-align:center;
background:#f5f5f5;
border:1px solid #ddd;
color:#666;
border-radius:2px;
}
.msg-success{position:absolute;bottom:23px;left:20px;padding:0;color:#f00;}
</style>
<link rel="shortcut icon" href="../../<?php echo $alias;?>/include/favicon.ico" type="image/x-icon">
<script type="text/javascript" src="../../<?php echo $alias;?>/include/windows/windows.js"></script>
<link rel="StyleSheet" type="text/css" href="../../<?php echo $alias;?>/include/windows/windows.css">
<script type="text/javascript" src="/modules/sps-expert/jquery-3.6.0.min.js"></script>
<script type="text/javascript" src="../../modules/file_manager/clipboard.min.js"></script>
</head>
<body>
<?php

$dir = '';
	
	if(isset($_GET['dir'])){$dir = htmlspecialchars($_GET['dir']);}
	if(isset($_POST['dir'])){$dir = htmlspecialchars($_POST['dir']);}
	if(isset($_GET['file'])){$file = htmlspecialchars($_GET['file']);}
	if(isset($_POST['file'])){$file = htmlspecialchars($_POST['file']);}
	
	$direct = '  /'.str_replace('../','',$dir);
	
	$link = explode('/',$dir);
    	
	if(empty($dir)){ $dir='../../files'; }
    require_once DR.'/system/media-scope.php';
    sps_media_path($dir);
?>
<script type="text/javascript">
function infofile(file){
var imge = is_img(file)?'<div style="height: 150px; background-color:#000; padding: 20px; text-align: center;"><img style="max-width: 100%;max-height: 150px;"  src="'+file+'" alt=""></div>': ''; 
var style = is_img(file)?' style=" background-color:#000; color:#aaa; text-align: center;"': ''; 
return '<div class="a"'+ style +'>'+ imge +
	'Путь к файлу: ' +
	'<a id="copyme" href="'+file+'">'+ file.substr(2, file.length)+'</a><br>' +
	'</div>' +
	'<div class="b">'+
	'<div id="success"></div>'+
	'<button type="button" class="btn" data-clipboard-action="copy" data-clipboard-target="#copyme">Копировать ссылку</button> '+
	'<button type="button" onclick="closewindow(\'window\');">Закрыть</button>'+
	'</div>';
}
function is_img(file){
var a = file.split('.');  
var ext = a[a.length-1]; 
var r = (ext == 'gif' ||
	ext == 'GIF' ||
	ext == 'jpg' ||
	ext == 'JPG' ||
	ext == 'jpeg'||
	ext == 'JPEG'||
	ext == 'ico'||
	ext == 'webp'||
	ext == 'WEBP'||
	ext == 'png' ||
	ext == 'PNG')? true: false;
return r;
}
</script>
<?php
		echo'<div class="content">
		';
		
		
		if(file_exists($dir))
		{
			if(is_dir($dir))
			{
				$dir_array = scandir($dir);
				$param = array();
				foreach($dir_array as $file_name){
					if(( $file_name != '.')&&($file_name != '..')&& ($file_name != 'Thumbs.db')){
						$param[$file_name] = filectime($dir.'/'.$file_name);
					}
				}
				unset($dir_array);
				arsort($param);
				
				
				$nom = count($param);
				if($nom <= 1000 || isset($_GET['showdir'])){
					
										
					
						
					if(isset($link[6])){
					$folder = $link[3].'/'.$link[4].'/'.$link[5].'/'.$link[6];
					$folders = '../../files/'.$link[3].'/'.$link[4].'/'.$link[5];
					}elseif(isset($link[5])){
					$folder = $link[3].'/'.$link[4].'/'.$link[5];
					$folders = '../../files/'.$link[3].'/'.$link[4];
					}elseif(isset($link[4])){
					$folder = $link[3].'/'.$link[4];
					$folders = '../../files/'.$link[3];
					}elseif(isset($link[3])){
                    $folder = $link[3];
					$folders = '../../files/';
                    }
                    if(isset($link[4]) || isset($link[5]) || isset($link[6])){					
					$act = $folder;
					$path = 'dir=../../files/'.$folder.'';
					echo'<b>Открыта папка: '.$folder.'</b> | <a href="index.php?dir='.$folders.'">Вернуться назад</a>';
                    }elseif(isset($link[3])){
					$act = $folder;
					$path = 'dir=../../files/'.$folder.'';
					echo'<b>Открыта папка: '.$folder.'</b> | <a href="index.php">Вернуться назад</a>';		
					}else{
					$act = 'files';
					$path = '';
					$direct = '  /'.str_replace('../','',$dir);	
					}
					echo'
					
					<form style="padding:10px 0;" action="" enctype="multipart/form-data" method="POST">
                    <input type="hidden" id="act" value="'.$act.'">
                    <label for="userfile" class="btn-up">Загрузить файлы</label>
                    <input style="opacity: 0; z-index: -1;" id="userfile" type="file" multiple="multiple" name="userfile[]">
                    </form>
					
					<div class="messages"><div class="message">Суммарный объем загружаемых файлов не блоее '.$file_size.'Мб</div></div>
					
					<table class="tables">
					<tr>
						<td class="tables_head">&nbsp;</td>
						<td class="tables_head">Имя</td>
						<td class="tables_head">Размер</td>
						<td class="tables_head">Дата создания</td>
					</tr>';
					
					if(!$nom)
					{
						echo'<tr>
						<td class="img">&nbsp;</td>
						<td>Папка пуста</td>
						<td>---</td>
						<td>---</td>
						</tr>';
					}
					$countDir = 0;
					$countFile = 0;
					$countSize = 0;
					foreach($param as $key => $value)
					{
							if(is_dir($dir.'/'.$key))
							{
								++$countDir;
								echo'<tr>
								<td class="img" style="text-align:center;"><a href="index.php?dir='.$dir.'/'.$key.'"><img style="margin:10px 0;" src="../../modules/file_manager/dir.svg" alt=""></a></td>
								<td><a href="index.php?dir='.$dir.'/'.$key.'">'.$key.'</a></td>
								<td>---</td>
								<td>'.date("d.m.y H:i",$value).'</td>
								</tr>';
							}
							if(is_file($dir.'/'.$key))
							{
								++$countFile;
								$filesize = filesize($dir.'/'.$key);
								$countSize += $filesize;
								echo'<tr>
								<td class="img" style="text-align:center;">';
								if(is_img($key)){
								echo'<a href="javascript:void(0);" onclick="openwindow(\'window\', 700, \'auto\', infofile(\''.$direct.'/'.$key.'\'));"><img style="width:70px;margin:10px 0;border:1px solid #ccc;" src="'.$direct.'/'.$key.'" alt=""></a>';
								}else{
								echo'<a href="javascript:void(0);" onclick="openwindow(\'window\', 700, \'auto\', infofile(\''.$direct.'/'.$key.'\'));"><img style="margin:10px 0;" src="../../modules/file_manager/file.svg" alt=""></a>';	
								}
								echo'</td>
								<td><a href="javascript:void(0);" onclick="openwindow(\'window\', 700, \'auto\', infofile(\''.$direct.'/'.$key.'\'));">'.$key.'</a></td>
								<td>'.convert_size($filesize).'</td>
								<td>'.date("d.m.y H:i",$value).'</td>
								</tr>';
							}
					}
					echo'</table>


		';
	     }
	   }
	   
	 }
	 echo'</div>';	

?>
<script>
var cb = new Clipboard('.btn'); // класс кнопки
cb.on('success', function(e){
$('#success').html('<div class="msg-success">Ссылка на файл скопирована в буфер обмена</div>');
});

$(document).ready(function(){
$('#userfile').bind('change', function(){
var data = new FormData();

$('.messages').html('<img src="../../modules/file_manager/loader_light.gif" alt="">');

jQuery.each($('#userfile')[0].files, function(i, file) {  data.append('userfile-'+i, file); });
data.append('csrf', <?php echo json_encode($_SESSION['csrf']); ?>);
data.append('act', $('input#act').val());
$.ajax({
url: '../../modules/file_manager/upload.php',
data: data,
cache: false,
contentType: false,
processData: false,
type: 'POST',
error: function(xhr){ $('.messages').text(xhr.responseText || 'Не удалось загрузить файл'); },
success: function(data){
$('.messages').html(data);
}
});
setTimeout('window.location.href = \'../../modules/file_manager/index.php?<?php echo $path;?>\';', 6000);
})
});

</script>
</body>
</html>
<?php
}else{
	header(PROTOCOL.' 404 Not Found'); require('../../pages/404.html'); ob_end_flush(); exit();
}
?>