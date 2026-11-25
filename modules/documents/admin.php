<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once DR.'/modules/sps-expert/sections.php';
function sps_doc_select($value) {
    $out='<select name="doc_group">';
    foreach (sps_site_doc_groups() as $k=>$label) $out.='<option value="'.$k.'"'.($k===$value?' selected':'').'>'.$label.'</option>';
    return $out.'</select>';
}
if (!class_exists('System')) exit; // Запрет прямого доступа

?>
<?php

if($act=='index'){
 
	echo'<div class="header"><h1>Управление модулем "Документы"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a></div>
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список документов</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(sps_data_root().'/modules/documents/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список документов пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td>'.$cfg_file[1].'</td>
	<td>
	'.sps_admin_row_button($MODULE,'up_link',$i,$arr_file[$i],'Вверх').' &nbsp; 
	'.sps_admin_row_button($MODULE,'down_link',$i,$arr_file[$i],'Вниз').' &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&str='.$i.'">Редактировать</a> &nbsp;
    '.sps_admin_row_button($MODULE,'dell',$i,$arr_file[$i],'Удалить').'
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';	
	
}



if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Документы"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление документа</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    <table class="tblform">
    <tr>
    <td>Раздел</td><td>'.sps_doc_select('company').'</td></tr><tr><td>Заголовок документа:</td>
    <td><input type="text" name="name_doc" value=""></td>
    </tr>
	<tr>
    <td>Описание документа:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;"></TEXTAREA>
	</div>
	</td>
    </tr>
	<tr>
    <td>Ссылка на документ:</td>
    <td><input type="text" name="link_doc" value=""></td>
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
	
    $name_doc = htmlspecialchars(specfilter($_POST['name_doc']));
	$content = $_POST['content'];
    try {require_once DR.'/system/editor-html.php';sps_editor_html_validate($content);} catch (Throwable $error) {http_response_code(422);echo '<p>'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';return;}
	$link_doc = htmlspecialchars(specfilter($_POST['link_doc']));
	$id = time();
	
	if(!trim($_POST['name_doc'])){

	echo'<div class="msg">Ошибка! Не все поля заполнены.</div>';
	
?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=add_block\';', 3000);
</script>
<?php
exit();
}
	
	$group=$_POST['doc_group'] ?? null;
    if ($group===null) $group=sps_site_doc_group(sps_site_rows('documents')[$id] ?? [$id]);
    if (!is_string($group) || !isset(sps_site_doc_groups()[$group])) {http_response_code(422);return;}
    $inset = $id.'^'.$name_doc.'^'.$link_doc.'^'.$group.'^';
	
	filefputs(sps_data_root().'/modules/documents/list.dat', $inset."\n", 'a+');
	filefputs(sps_data_root().'/modules/documents/txt-'.$id.'.dat', $content, 'w+');

    echo'<div class="msg">Документ успешно добавлен</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

$arr_file = file(sps_data_root().'/modules/documents/list.dat');	
$cfg_file = explode('^',$arr_file[$str]);

$check = ($cfg_file[8] == 1)?' checked':'';

echo'<div class="header"><h1>Управление модулем "Документы"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование документа "'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().'
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
    <tr>
    <td>Раздел</td><td>'.sps_doc_select(sps_site_doc_group($cfg_file)).'</td></tr><tr><td>Заголовок документа:</td>
    <td><input type="text" name="name_doc" value="'.$cfg_file[1].'"></td>
    </tr>
	<tr>
    <td>Описание документа:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA NAME="content" ROWS="20" COLS="100" style="height:250px;">'.htmlspecialchars(file_get_contents(sps_data_root().'/modules/documents/txt-'.$cfg_file[0].'.dat'), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</TEXTAREA>
	</div>
	</td>
    </tr>
	<tr>
    <td>Ссылка на документ:</td>
    <td><input type="text" name="link_doc" value="'.$cfg_file[2].'"></td>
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
	$id = $_POST['id'];
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}
	$name_doc = htmlspecialchars(specfilter($_POST['name_doc']));
	$content = $_POST['content'];
    try {require_once DR.'/system/editor-html.php';sps_editor_html_validate($content);} catch (Throwable $error) {http_response_code(422);echo '<p>'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';return;}
	$link_doc = htmlspecialchars(specfilter($_POST['link_doc']));
	
	$group=$_POST['doc_group'] ?? null;
    if ($group===null) $group=sps_site_doc_group(sps_site_rows('documents')[$id] ?? [$id]);
    if (!is_string($group) || !isset(sps_site_doc_groups()[$group])) {http_response_code(422);return;}
    $inset = $id.'^'.$name_doc.'^'.$link_doc.'^'.$group.'^';
		
	$listPath=sps_data_root().'/modules/documents/list.dat';
    $rows=file($listPath,FILE_IGNORE_NEW_LINES);
    $found=false;
    foreach ($rows as $key=>$line) {
        if (explode('^',$line,2)[0]!==$id) continue;
        $rows[$key]=$inset;
        $found=true;
        break;
    }
    if (!$found) {http_response_code(409);echo 'Запись больше недоступна.';return;}
    sps_storage_atomic($listPath,implode("\n",$rows)."\n");
	
	filefputs(sps_data_root().'/modules/documents/txt-'.$id.'.dat', $content, 'w+');

    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

if($act=='dell'){
    $str=$selectedRow['row'];
	


   $file_list = file(sps_data_root().'/modules/documents/list.dat');

   $file_cfg = explode('^',$file_list[$str]);

	if(file_exists('../data/modules/documents/txt-'.$file_cfg[0].'.dat')){
		unlink('../data/modules/documents/txt-'.$file_cfg[0].'.dat');
	}
		
			//Удаляем из списка
			$nom = count($file_list);
			$f = fopen(sps_data_root().'/modules/documents/list.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str != $i){
					fputs($f,$file_list[$i]);
				}
			}
			fclose($f);
	

	echo'<div class="msg">Документ удален</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php
}
?>