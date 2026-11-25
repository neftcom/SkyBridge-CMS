<?php
require('../system/global.dat');
require_once DR.'/system/media-resume.php';
require(DR.'/templates/admin/start.php');

function is_img($fname){
	$f = explode(".",$fname);
	$f = strtolower($f[count($f) - 1]);
	return 
	$f == 'gif'||
	$f == 'jpg'||
	$f == 'jpeg'||
	$f == 'png'||
	$f == 'webp'||$f == 'ico'?true:false;
}

if($status=='admin'){
    sps_media_check_request_size();
	
	if(isset($_GET['dir'])){$dir = $_GET['dir'];}
	if(isset($_POST['dir'])){$dir = $_POST['dir'];}
	if(isset($_GET['file'])){$file = $_GET['file'];}
	if(isset($_POST['file'])){$file = $_POST['file'];}
	
	
	require_once DR.'/system/media-scope.php';
    $dir=$dir ?? '../data/media';
    $dir=sps_media_path($dir,$act!=='renamedir');
    if (!is_dir($dir)) sps_media_denied();
    if (isset($file)) $file=sps_media_path($file,false);
    if (isset($_POST['obj'])) {
        if (!is_array($_POST['obj'])) sps_media_denied();
        foreach ($_POST['obj'] as $i=>$obj) $_POST['obj'][$i]=sps_media_path($obj,false);
    }
    foreach (['new_file_name','new_name_file','new_dir_name','new_name_dir'] as $field)
        if (isset($_POST[$field])) sps_media_name($_POST[$field],in_array($field,['new_dir_name','new_name_dir'],true));
    if (in_array($act,['save_file','editor'],true) && strtolower(pathinfo($file ?? '',PATHINFO_EXTENSION))!=='txt') sps_media_denied();
    if ($act==='new_file' && strtolower(pathinfo($_POST['new_file_name'] ?? '',PATHINFO_EXTENSION))!=='txt') sps_media_denied();
    if ($act==='renamefile' && strtolower(pathinfo($file,PATHINFO_EXTENSION))!==strtolower(pathinfo($_POST['new_name_file'],PATHINFO_EXTENSION))) sps_media_denied();
    if (!in_array($act,['index','editor','audit','trash'],true)) sps_admin_post();
    require_once DR.'/modules/file_manager/maintenance.php';
    if (in_array($act,['audit','trash'],true)) {
        if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {http_response_code(405);exit;}
        sps_file_maintenance_nav($act);
        try {if ($act==='audit') sps_file_audit_view();else sps_file_trash_view();}
        catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.sps_panel_h($error->getMessage()).'</p>';}
        require DR.'/templates/admin/end.php';return;
    }
    if ($act==='trash_restore') {
        try {
            if (!is_string($_POST['trash_id'] ?? null)) throw new InvalidArgumentException('Выберите запись корзины.');
            $restored=sps_trash_restore($_POST['trash_id']);
            System::notification('Восстановлен файл: '.$restored,'g');
            header('Location: files.php?act=trash',true,303);exit;
        } catch(Throwable $error) {
            http_response_code(409);echo '<p role="alert">'.sps_panel_h($error->getMessage()).'</p>';
            sps_file_maintenance_nav('trash');sps_file_trash_view();
            require DR.'/templates/admin/end.php';return;
        }
    }
    if (in_array($act,['renamefile','renamedir'],true)) {
        try {
            $object=$act==='renamefile'?($file ?? ''):$dir;
            $absolute=is_string($object)?realpath($object):false;
            if (!$absolute) throw new RuntimeException('Объект больше недоступен.');
            sps_usage_assert_movable(DR,[$absolute]);
        } catch(Throwable $error) {
            http_response_code(409);echo '<p role="alert">'.sps_panel_h($error->getMessage()).'</p>';
            require DR.'/templates/admin/end.php';return;
        }
    }
    if($act=='index'){
        sps_file_maintenance_nav('index');
		if(empty($dir)){ $dir='../data/media'; }
?>
<script type="text/javascript">
var newfileform = '<form name="renamedirform" action="files.php?" method="post"><div class="a">'+
	'<INPUT TYPE="hidden" NAME="act" VALUE="new_file"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']);?>">'+
	'<INPUT TYPE="hidden" NAME="dir" VALUE="<?php echo $dir;?>">'+
	'Имя для нового файла &nbsp; <input style="max-width: 100%;" type="text" name="new_file_name" value="" autofocus>'+
	'</div>' +
	'<div class="b">'+
	'<input type="submit" name="" value="Создать"> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div></form>';	
var newdirform = '<form name="renamedirform" action="files.php?" method="post"><div class="a">'+
	'<INPUT TYPE="hidden" NAME="act" VALUE="new_dir"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']);?>">'+
	'<INPUT TYPE="hidden" NAME="dir" VALUE="<?php echo $dir;?>">'+
	'Имя для новой папки &nbsp; <input style="max-width: 100%;" type="text" name="new_dir_name" value="" autofocus><br>'+
	'</div>' +
	'<div class="b">'+
	'<input type="submit" name="" value="Создать"> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div></form>';	
	
var renamedirform = '<form name="renamedirform" action="files.php?" method="post"><div class="a">'+
	'<INPUT TYPE="hidden" NAME="act" VALUE="renamedir"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']);?>">'+
	'<INPUT TYPE="hidden" NAME="dir" VALUE="<?php echo $dir;?>">'+
	'При переименовании изменятся адреса файлов в папке.<br>Новое имя для текущей папки &nbsp; <input style="max-width: 100%;" type="text" name="new_name_dir" value="<?php echo basename($dir);?>" autofocus>'+
	'</div>' +
	'<div class="b">'+
	'<input type="submit" name="" value="Переименовать"> '+
	'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div></form>';	
</script><script src="/modules/file_manager/resume.js" defer></script><script>
var uploadform = '<form data-resume-folder="<?php echo htmlspecialchars(ltrim(substr($dir,strlen('../data/media')),'/'),ENT_QUOTES);?>" data-block="<?php echo sps_resume_block_size();?>" data-limit="<?php echo sps_media_total_limit();?>" name="uploadform" enctype="multipart/form-data" action="files.php?" method="post"><div class="a">'+
	'<INPUT TYPE="hidden" NAME="act" VALUE="upload"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']);?>">'+
	'<INPUT TYPE="hidden" NAME="dir" VALUE="<?php echo $dir;?>">'+
	'<INPUT TYPE="file" NAME="userfile[]" multiple></div>'+
	'<div class="b"><input type="submit" name="" value="Загрузить"> <button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
	'</div></form>';
function infofile(file){
var publicUrl = file.replace(/^\.\.\/data\/media/,'/files');
var previewUrl = '/vid/media-preview.php?path='+encodeURIComponent(encodeURI(publicUrl));
var imge = is_img(file)?'<div style="height: 150px; background-color:#000; padding: 20px; text-align: center;"><img style="max-width: 100%; max-height: 150px;"  src="'+previewUrl+'" alt=""></div>': ''; 
var style = is_img(file)?' style=" background-color:#000; color:#aaa; text-align: center;"': ''; 
return '<div class="a"'+ style +'>'+ imge +
	'Путь к файлу: ' +
	'<a href="'+previewUrl+'">'+ publicUrl+'</a><br>' +
	'</div>' +
	'<div class="b">'+
	
	'<button type="button" onClick="window.open(\''+previewUrl+'\', \'_blank\', \'noopener\');">Скачать</button> '+
	(/\.txt$/i.test(file) ? '<button type="button" onClick="window.location.href = \'files.php?act=editor&amp;dir=<?php echo rawurlencode($dir);?>&amp;file='+encodeURIComponent(file)+'\';">Править</button> ' : '') +
	
	'<button type="button" onClick=" openwindow(\'window1\', 650, \'auto\', renamefileform(\''+file+'\'));">Переим.</button> '+
	'<button type="button" onclick="closewindow(\'window\');">Закрыть</button>'+
	'</div>';
}

function basename( path ){parts = path.split( '/' ); return parts[parts.length-1];}
function renamefileform(file){
closewindow('window');
return '<form name="renamedirform" action="files.php?" method="post"><div class="a">'+
	'<INPUT TYPE="hidden" NAME="act" VALUE="renamefile"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']);?>">'+
	'<INPUT TYPE="hidden" NAME="dir" VALUE="<?php echo $dir;?>">'+
	'<INPUT TYPE="hidden" NAME="file" VALUE="'+file+'">'+
	'При переименовании изменится адрес файла в опубликованных материалах.<br>Новое имя для файла &nbsp; <input type="text" name="new_name_file" value="'+basename(file)+'" autofocus>'+
	'</div>' +
	'<div class="b">'+
	'<input type="submit" name="" value="Переименовать"> '+
	'<button type="button" onclick="closewindow(\'window1\');">Отмена</button>'+
	'</div></form>';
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
	ext == 'ico'||ext.toLowerCase() == 'webp'||
	ext == 'png' ||
	ext == 'PNG')? true: false;
return r;
}
</script>
<?php
		echo'
		
		<div class="header">
			<h1>Управление файлами</h1>
			
		</div>
		
		<div class="menu_page"><a href="/modules/file_manager/index.php?dir='.rawurlencode($dir).'" target="_blank" rel="noopener">Выбрать файл или скопировать ссылку</a>
		<span>Директория:</span> <a href="files.php">Файлы</a> / ';
		$new_dir_url='../data/media';
		$new_dir_url_arr = explode('/', ltrim(substr($dir,strlen('../data/media')),'/'));
		foreach($new_dir_url_arr as $value){
			if($value == '..') continue;
			$new_dir_url = $new_dir_url.'/'.$value;
			echo'<a href="files.php?dir='.$new_dir_url.'">'.$value.'</a> / ';
		}
		echo'</div>
		<div class="content">
		
		
		
		
		<table style="width: 100%;">
		<tr>
			<td style="text-align: left;">
				<button type="button" onClick="openwindow(\'window\', 650, \'auto\', uploadform);" title="Загрузить файлы в текущую директорию">Загрузить файлы</button> 
				<button type="button" onClick="openwindow(\'window\', 650, \'auto\', newfileform);" title="Создать новый файл в текущей папке">Создать файл</button> 
				<button type="button" onClick="openwindow(\'window\', 650, \'auto\', newdirform);" title="Создать новую папку">Создать папку</button> 
				<button type="button" onClick="openwindow(\'window\', 650, \'auto\', renamedirform);" title="Переименовать текущую папку">Переим. папку</button> 
				
				
			</td>
			<td style="text-align: right;">
				<button type="button" onClick="SubmitFormChmod();" title="Разрешить чтение файлов сайта и проход по папкам">Восстановить права чтения</button>
				<a href="javascript:void(0);" onClick="SubmitFormDell();">В корзину</a>
			</td>
		</tr>
		</table>
		
		';
		
		
		if(file_exists($dir))
		{
			if(is_dir($dir))
			{
				$dir_array = scandir($dir);
				$param = array();
				foreach($dir_array as $file_name){
					if(sps_media_listable('/'.$file_name) && !is_link($dir.'/'.$file_name) && $file_name !== 'Thumbs.db'){
						$param[$file_name] = filectime($dir.'/'.$file_name);
					}
				}
				unset($dir_array);
				arsort($param);
				
				
				$nom = count($param);
				if($nom <= 1000 || isset($_GET['showdir'])){
					echo'<form name="form_checkbox" action="files.php?" method="post">
					<INPUT TYPE="hidden" NAME="act" VALUE="index"><input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['csrf']) . '">
					<INPUT TYPE="hidden" NAME="dir" VALUE="'.$dir.'">
					
					<table class="tables">
					<tr>
						
						<td class="tables_head" colspan="2">Имя</td>
						<td class="tables_head">Размер</td>
						<td class="tables_head">Дата создания</td>
						<td class="tables_head">Доступ</td>
						<td class="tables_head"><INPUT TYPE="checkbox" NAME="control" VALUE="" onchange="checkAll(\'checkbox\');"></td>
					</tr>';
					
					if(!$nom)
					{
						echo'<tr>
						<td class="img">&nbsp;</td>
						<td>Папка пуста</td>
						<td>---</td>
						<td>---</td>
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
								<td class="img"><img src="/templates/admin/assets/dir.svg" alt=""></td>
								<td><a href="files.php?dir='.$dir.'/'.$key.'">'.$key.'</a></td>
								<td>---</td>
								<td>'.date("d.m.y H:i",$value).'</td>
								<td>'.substr(sprintf('%o', fileperms($dir.'/'.$key)), -4).'</td>
								<td><INPUT TYPE="checkbox" NAME="obj[]" VALUE="'.$dir.'/'.$key.'"></td>
								</tr>';
							}
							if(is_file($dir.'/'.$key))
							{
								++$countFile;
								$filesize = filesize($dir.'/'.$key);
								$countSize += $filesize;
								echo'<tr>
								<td class="img"><img src="include/'.(is_img($key)?'img':'file').'.svg" alt=""></td>
								<td><a href="javascript:void(0);" onclick="openwindow(\'window\', 700, \'auto\', infofile(\''.$dir.'/'.$key.'\'));">'.$key.'</a></td>
								<td>'.convert_size($filesize).'</td>
								<td>'.date("d.m.y H:i",$value).'</td>
								<td>'.substr(sprintf('%o', fileperms($dir.'/'.$key)), -4).'</td>
								<td><INPUT TYPE="checkbox" NAME="obj[]" VALUE="'.$dir.'/'.$key.'"></td>
								</tr>';
							}
					}
					echo'<tr>
						<td colspan="6" style="background-color: #eee; text-align:left;">Папок: '.$countDir.';&nbsp; Файлов: '.$countFile.';&nbsp; Размер файлов: '.convert_size($countSize).';</td>
					</tr>';
					echo'</table>
					
					
					</form>';
	?>
	<script type="text/javascript">
	function SubmitFormDell() {
		var c = '<div class="a">Переместить выделенные элементы в корзину?</div>' +
		'<div class="b">' +
		'<button type="button" onClick="document.form_checkbox.act.value = \'dell\'; form_checkbox.submit();">В корзину</button> '+
		'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
		'</div>';
		openwindow('window', 650, 'auto', c);
	}

	function SubmitFormChmod() {
		document.form_checkbox.act.value = "chmod";
		form_checkbox.submit();
	}

	function checkAll(chk_name) {
		var elements = document.form_checkbox.elements.length;
		if(document.form_checkbox.control.checked)
		{
			for(i=0; i<elements; i++)
			{
				if(document.form_checkbox.elements[i].type == chk_name)
				{
					document.form_checkbox.elements[i].checked = true;
				}
			}
		}else
		{
			for(i=0; i<elements; i++)
			{
				if(document.form_checkbox.elements[i].type == chk_name)
				{
					document.form_checkbox.elements[i].checked = false;
				}
			}
		}
	}
	</script>
	<?php
					
					
					
				}else{
					echo'<div class="msg">Эта папка содержит слишком много элементов, может потребоваться много времени для её отображения, это может привести к перегрузке и блокировки вашего хостинга.</div> 
					<div style="text-align: center;"><a href="files.php?dir='.$new_dir_url.'&amp;showdir=on">Все равно открыть эту папку</a></div>';
				}
			}else{
				echo'<div class="msg">Выбранная директория не является директорией</div>';
			}
		}else{
			echo'<div class="msg">Выбранной директории не существует</div>';
		}
		echo'</div>';
	}
	
	
	
	
	
	
	
	if($act=='editor'){
		if(is_file($file) && file_exists($file)){
				
				echo'
				<div class="header">
					<h1>Редактирование файла</h1>
				</div>
				<div class="menu_page">
				<span>Директория:</span> <a href="files.php">Файлы</a> / ';
				$new_dir_url='../data/media';
				$new_dir_url_arr = explode('/', ltrim(substr($dir,strlen('../data/media')),'/'));
				foreach($new_dir_url_arr as $value){
					if($value == '..') continue;
					$new_dir_url = $new_dir_url.'/'.$value;
					echo'<a href="files.php?dir='.$new_dir_url.'">'.$value.'</a> / ';
				}
				echo basename($file);
				echo'</div>';
				
				if(!is_writable($file)){
					
					echo'<div class="error">Файл предназначен только для чтения, сохранение невозможно.</div>';
					
				}
				
				echo'<div class="content">';
				
				if(is_img($file)){
					echo'<div class="msg">Выбранный файл не предназначен для редактирования</div>';
					?><script type="text/javascript">
					setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
					</script><?php
				}else{
					echo'
					<form name="forma" action="files.php?" method="post" style="margin:0px; padding:0px;">
					<INPUT TYPE="hidden" NAME="act" VALUE="save_file"><input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['csrf']) . '">
					<INPUT TYPE="hidden" NAME="dir" VALUE="'.$dir.'">
					<INPUT TYPE="hidden" NAME="file" VALUE="'.$file.'">
					<div>
					<TEXTAREA NAME="editor" ROWS="20" COLS="90" class="editor" autofocus>'.htmlspecialchars(file_get_contents($file)).'</TEXTAREA>
					</div>
					<br>
					<input type="submit" name="" value="Сохранить"> &nbsp; <a href="files.php?dir='.$dir.'">Вернуться назад без сохранения</a>
					</form>';
				}
				echo'</div>';
		}else {
			echo'<div class="msg">Файл не найден</div>';
		}
	}
	if($act == 'save_file'){
		if(file_exists($file)){
			if(is_writable($file)){
				filefputs($file, $_POST['editor'], 'w+');
				System::notification('Отредактирован файл '.str_replace('..','',$file).'', 'g');
				echo'<div class="msg">Файл успешно сохранен</div>';
?>
<script type="text/javascript">
var nfa = '<div class="a" style="text-align: center;">'+
	'<a href="files.php?act=editor&amp;dir=<?php echo $dir;?>&amp;file=<?php echo $file;?>&amp;">Вернуться к редактированию файла</a><br><br>или<br><br><a href="files.php?dir=<?php echo $dir;?>&amp;">Вернуться к папке файла</a>'+
	'</div>' +
	'</form>';
setTimeout(function(){
	openwindow('window', 320, 'auto', nfa);
}, 1000);
</script>
<?php
				
				
			}else{
				System::notification('Ошибка при редактировании файла '.str_replace('..','',$file).', недостаточно прав доступа', 'r');
				echo'<div class="msg">Ошибка при сохранении файла, недостаточно прав доступа</div>';
			}
			
			
		}else{echo'<div class="msg">Файл не найден</div>';}
		
		?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 5000);
</script>
<?php
	}
	
	
	
	
	
	
	
	if($act=='new_file')
	{
		$new_file_name = $_POST['new_file_name'];
		if(($newFile = fopen($dir.'/'.$new_file_name,'x')) !== false)
		{
			fclose($newFile);
			System::notification('Создан новый файл '.str_replace('..','',$dir.'/'.$new_file_name).'', 'g');
			echo'<div class="msg">Файл успешно создан</div>';
?>
<script type="text/javascript">
var nfa = '<div class="a" style="text-align: center;">'+
	'<a href="files.php?act=editor&amp;dir=<?php echo $dir;?>&amp;file=<?php echo $dir.'/'.$new_file_name;?>&amp;">Перейти к редактированию файла</a><br><br>или<br><br><a href="files.php?dir=<?php echo $dir;?>&amp;">Вернуться назад к папке</a>'+
	'</div>' +
	'</form>';
setTimeout(function(){
	openwindow('window', 320, 'auto', nfa);
}, 1000);
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 5000);
</script>
<?php			
		}else{
			echo'<div class="msg">Файл с таким именем уже существует</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php
		}
	}
	
	
	if($act=='new_dir'){
		$new_dir_name = $_POST['new_dir_name'];
		
		if(mkdir($dir.'/'.$new_dir_name)){
			System::notification('Создана новая папка '.str_replace('..','',$dir.'/'.$new_dir_name).'', 'g');
			echo'<div class="msg">Папка успешно создана</div>';
		}else{
			System::notification('Ошибка при создании папки '.str_replace('..','',$dir.'/'.$new_dir_name).', нет прав доступа или недопустимое имя', 'r');
			echo'<div class="msg">Ошибка при создании</div>';
		}
		
		?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php
	}
	
	
	
	if($act=='upload'){
        [, $batchLimit]=sps_media_limits();
        if ($batchLimit && array_sum((array)($_FILES['userfile']['size'] ?? [])) > $batchLimit) {
            http_response_code(413); exit('Превышен суммарный размер загрузки.');
        }
		if(isset($_FILES['userfile'])){
			echo'<div class="msg">';
			foreach($_FILES['userfile']['name'] as $key => $value){
				if($_FILES['userfile']['error'][$key] == '0'){
					if(sps_store_upload($dir, $_FILES['userfile']['name'][$key], $_FILES['userfile']['tmp_name'][$key])){
						System::notification('Загружен Файл '.str_replace('..','',$dir).'/'.$_FILES['userfile']['name'][$key].'', 'g');
						echo'<p>Файл '.sps_panel_h($_FILES['userfile']['name'][$key]).' успешно загружен</p>';
					}else{
						System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', не удалось переместить файл из временной папки', 'r');
						echo'<p>Ошибка при загрузке файла '.htmlspecialchars($_FILES['userfile']['name'][$key]).'</p>';
					}
				}else{
					if($_FILES['userfile']['error'][$key] == '1') System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', размер принятого файла превысил максимально допустимый размер, который задан настройками сервера', 'r');
					elseif($_FILES['userfile']['error'][$key] == '3') System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', загружаемый файл был получен только частично', 'r');
					elseif($_FILES['userfile']['error'][$key] == '4') System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', файл не был загружен', 'r');
					elseif($_FILES['userfile']['error'][$key] == '6') System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', отсутствует временная папка', 'r');
					elseif($_FILES['userfile']['error'][$key] == '7') System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', не удалось записать файл на диск', 'r');
					else System::notification('Ошибка при загрузке файла '.$_FILES['userfile']['name'][$key].', неизвестная ошибка', 'r');
					
					echo'<p>Ошибка при загрузке файла '.htmlspecialchars($_FILES['userfile']['name'][$key]).'</p>';
				}
			}
			echo'</div>';
			
		}else{
			System::notification('Ошибка при загрузке файла, файл не был загружен', 'r');
			echo'<div class="msg">Ошибка при загрузке файла</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php
	}
	
	if($act == 'renamefile'){
		$new_name_file = $_POST['new_name_file'];
		
		if(file_exists($file) && file_exists($dir.'/'.$new_name_file) == false)
		{
			if(is_file($file) && link($file, $dir.'/'.$new_name_file) && unlink($file))
			{
				System::notification('Переименован файл '.str_replace('..','',$file).' в файл '.str_replace('..','',$dir.'/'.$new_name_file).'', 'g');
				echo'<div class="msg">Файл успешно переименован</div>';
			}else{
				System::notification('Ошибка переименовывания файла '.str_replace('..','',$file).' в файл '.str_replace('..','',$dir.'/'.$new_name_file).'', 'r');
				echo'<div class="msg">Файл не переименован</div>';
			}
		}else{
			System::notification('Ошибка переименовывания файла '.str_replace('..','',$file).' в файл '.str_replace('..','',$dir.'/'.$new_name_file).', возможно файл с новым именем уже существует или не найден исходный файл', 'r');
			echo'<div class="msg">Файл не переименован</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php
	}
	
	
	
	if($act=='renamedir'){
		$new_name_dir = $_POST['new_name_dir'];
		
		$new_dir_url=dirname($dir);
		$new_dir_url = $new_dir_url.'/'.$new_name_dir;
		
		
		if(!file_exists($new_dir_url) && !is_link($new_dir_url) && rename($dir, $new_dir_url)){
			System::notification('Переименована папка '.str_replace('..','',$dir).' в папку '.str_replace('..','',$new_dir_url).'', 'g');
			echo'<div class="msg">Папка успешно переименована</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $new_dir_url;?>\';', 3000);
</script>
<?php			
		}else{
			System::notification('Ошибка при переименовывании папки '.str_replace('..','',$dir).'/ в папку '.str_replace('..','',$new_dir_url).'/', 'r');
			echo'<div class="msg">Произошла ошибка при переименовывании папки</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php			
		}
	}
	
	
    if ($act==='dell') {
        $objects=$_POST['obj'] ?? [];
        try {
            if (!$objects) throw new RuntimeException('Нет выбранных элементов.');
            $paths=[];
            foreach($objects as $object) {
                $path=realpath($object);
                if (!$path) throw new RuntimeException('Выбранный объект больше недоступен.');
                $paths[]=$path;
            }
            $result=sps_trash_move($paths);
            foreach($result['moved'] as $id) System::notification('Объект перемещен в корзину: '.sps_trash_read($id)['relative'],'g');
            if ($result['error']!=='') http_response_code(409);
            echo '<p role="status">Перемещено в корзину: '.count($result['moved']).'</p>';
            if ($result['error']!=='') echo '<p role="alert">'.sps_panel_h($result['error']).'</p>';
        } catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.sps_panel_h($error->getMessage()).'</p>';}
        echo '<p><a href="files.php?act=trash">Открыть корзину</a> · <a href="files.php?dir='.rawurlencode($dir).'">Вернуться в папку</a></p>';
    }

    if ($act==='chmod') {
        $objects=$_POST['obj'] ?? [];
        $failed=0;
        foreach ($objects as $object) {
            if (!chmod($object,is_dir($object)?0755:0644)) ++$failed;
        }
        if ($failed) http_response_code(409);
        $notice=!$objects?'Нет выбранных элементов':($failed?'Не удалось обновить права элементов: '.$failed:'Права чтения восстановлены');
        if ($objects) System::notification($notice,$failed?'r':'g');
        echo '<div class="msg">'.$notice.'</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'files.php?dir=<?php echo $dir;?>\';', 3000);
</script>
<?php
	}
	
	
}else{
echo'<div class="msg">Необходимо выполнить авторизацию</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'index.php?\';', 3000);
</script>
<?php
}
require(DR.'/templates/admin/end.php');
?>