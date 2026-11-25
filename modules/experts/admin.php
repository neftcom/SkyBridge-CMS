<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once __DIR__.'/publications.php';
if (!class_exists('System')) exit; // Запрет прямого доступа

extract(sps_module_settings('experts'));

require_once __DIR__.'/document-form.php';
if ($act==='addblock' || $act==='edblock') {
    require_once __DIR__.'/save.php';
    try {sps_expert_save($act==='addblock');}
    catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_site_h($e->getMessage()).'</p>';}
    catch (Throwable $e) {http_response_code(409);echo '<p role="alert">'.sps_site_h($e->getMessage()).'</p>';}
    return;
}

if($act=='index'){
 
	echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module='.$MODULE.'&act=settings">Настройки</a></div>
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список специалистов</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(sps_data_root().'/modules/experts/list.dat');
    $nom = count($arr_file);
		
	if($nom == 0){
    echo'<tr>
    <td colspan="2" style="text-align:left;">Список специалистов пуст</td>
    </tr>';
    }else{
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);			
	echo'<tr>
    <td><b>'.$cfg_file[1].'</b><br>'.$cfg_file[2].'</td>
	<td>
	'.sps_admin_row_button($MODULE,'up_link',$i,$arr_file[$i],'Вверх').' &nbsp; 
	'.sps_admin_row_button($MODULE,'down_link',$i,$arr_file[$i],'Вниз').' &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&id='.$cfg_file[0].'">Редактировать</a> &nbsp;
    '.sps_admin_row_button($MODULE,'dell',$i,$arr_file[$i],'Удалить').'
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';
	
}



if($act=='settings'){
	
   echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	
	<h2>Настройки модуля</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addsettings">'.sps_admin_csrf_input().'
	
	<table class="tblform">
    <tr>
    <td>Идентификатор страницы с модулем:</td>
    <td>
    <input type="text" name="id_page" value="'.$id_page.'" size="50">
    </td>
    </tr>
	<tr>
	<td class="tdleft">Позиционирование превью:</td>
    <td>
    <SELECT NAME="position_prev">';
    echo'<OPTION VALUE="2" '.($position_prev == '2'?'selected':'').'>Две колонки';
    echo'<OPTION VALUE="3" '.($position_prev == '3'?'selected':'').'>Три колонки';
    echo'<OPTION VALUE="4" '.($position_prev == '4'?'selected':'').'>Четыре колонки';
    echo'</SELECT>
    </td>
    </tr>
	<tr>
    <td>Количество специалистов в видимом блоке:</td>
    <td><input type="text" name="amt_experts" value="'.$amt_experts.'" size="50" style="width:45px;"></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>
    </form>

   	
    </div>';
	
}

if($act=='addsettings'){

    $id_page = htmlspecialchars(specfilter($_POST['id_page']));
	$position_prev = htmlspecialchars(specfilter($_POST['position_prev']));
	$amt_experts = htmlspecialchars(specfilter($_POST['amt_experts']));
	
try {sps_module_settings_save($MODULE,compact('id_page','position_prev','amt_experts'));}
catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_panel_h($e->getMessage()).'</p>';return;}
	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=settings\';', 3000);
</script>
<?php
}

if($act=='add_block'){
	
	echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление специалиста</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    '.sps_expert_document_fields().sps_expert_publications_field().'
    <div style="margin-bottom:5px;">Краткое описание:</div>
	<div style="max-width:800px;margin-bottom:15px;">
	<TEXTAREA NAME="prev_content" ROWS="20" COLS="100" style="height:150px;"></TEXTAREA>
	</div>';    	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
	echo'<table class="tblform">
    <tr>
    <td>Включить вывод описания в превью:</td>
    <td class="middle"><input type="checkbox" value="x" name="show_content"></td>
    </tr>	
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="" id="inputimg"> 
    <button type="button" data-pick-portrait>Выбрать или загрузить фото</button> <button type="button" data-clear-portrait>Убрать фото</button>
    </td>
    </tr>
    <tr>
    <td>Предпросмотр фото:</td>
    <td><img hidden alt="" id="img" style="width: 120px;max-height:150px;object-fit:contain"></td>
    </tr>
    <tr>
    <td>Ф.И.О.:</td>
    <td><input type="text" name="name_experts" value=""></td>
    </tr>
	<tr>
    <td>Звание / специальность:</td>
    <td><input type="text" name="speciality" value=""></td>
    </tr>
	<tr>
    <td>Квалификация:</td>
    <td><input type="text" name="qualification" value=""></td>
    </tr>
	<tr>
    <td>Должность:</td>
    <td><input type="text" name="job_title" value=""></td>
    </tr>
	<tr>
    <td>Направление экспертной деятельности:</td>
    <td><TEXTAREA NAME="area_activity" ROWS="20" COLS="100" style="width: 380px;height:70px;"></TEXTAREA></td>
    </tr>
	<tr>
    <td>Включить вывод полной информации:</td>
    <td class="middle"><input type="checkbox" value="y" name="show_data" checked></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>
    </form>

    </div>';	
}

if($act=='editor'){
	
if(isset($_GET['id'])){$id = $_GET['id'];}
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}

$cfg_file=sps_fields(sps_data_root().'/modules/experts/cfg-'.$id.'.dat',['cfg_file'])['cfg_file'] ?? [];

$profileRow=sps_site_rows('experts')[$id] ?? [];
if (!$profileRow) {http_response_code(404);return;}
$check1 = ($cfg_file[10] == 1)?' checked':'';
$check2 = ($cfg_file[8] == 1)?' checked':'';

echo'<div class="header"><h1>Управление модулем "Специалисты"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование информации о специалисте <br>"'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().'
	<input type="hidden" name="id" value="'.$id.'">

    '.sps_expert_document_fields($profileRow,$cfg_file).sps_expert_publications_field($id).'
    <div style="margin-bottom:5px;">Краткое описание:</div>
	<div style="max-width:800px;margin-bottom:15px;">
	<TEXTAREA NAME="prev_content" ROWS="20" COLS="100" style="height:150px;">'.htmlspecialchars(file_get_contents(sps_data_root().'/modules/experts/prev-'.$id.'.dat'), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</TEXTAREA>
	</div>';    	
if($Config->wysiwyg){
	if(Module::isWysiwyg($Config->wysiwyg)){
		require Module::pathRun($Config->wysiwyg, 'wysiwyg');
	}
}	
	echo'<table class="tblform">
	<tr>
    <td>Включить вывод описания в превью:</td>
    <td class="middle"><input type="checkbox" value="x" name="show_content"'.$check1.'></td>
    </tr>
	<tr>
    <td>Ссылка на фото:</td>
    <td>
    <input type="text" name="link_img" value="'.$cfg_file[3].'" id="inputimg"> 
    <button type="button" data-pick-portrait>Выбрать или загрузить фото</button> <button type="button" data-clear-portrait>Убрать фото</button>
    </td>
    </tr>
    <tr>
    <td>Предпросмотр фото:</td>
    <td><img src="'.$cfg_file[3].'" alt="" id="img" style="width: 120px;max-height:150px;object-fit:contain"></td>
    </tr>
    <tr>
    <td>Ф.И.О.:</td>
    <td><input type="text" name="name_experts" value="'.$cfg_file[1].'"></td>
    </tr>
	<tr>
    <td>Звание / специальность:</td>
    <td><input type="text" name="speciality" value="'.$cfg_file[2].'"></td>
    </tr>
	<tr>
    <td>Квалификация:</td>
    <td><input type="text" name="qualification" value="'.$cfg_file[4].'"></td>
    </tr>
	<tr>
    <td>Должность:</td>
    <td><input type="text" name="job_title" value="'.$cfg_file[9].'"></td>
    </tr>
	<tr>
    <td>Направление экспертной деятельности:</td>
    <td><TEXTAREA NAME="area_activity" ROWS="20" COLS="100" style="width: 380px;height:70px;">'.$cfg_file[5].'</TEXTAREA></td>
    </tr>
	<tr>
    <td>Включить вывод полной информации:</td>
    <td class="middle"><input type="checkbox" value="y" name="show_data"'.$check2.'></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td><input type="submit" name="" value="Сохранить"></td>
    </tr>
    </table>	
    </form>

    </div>';	
	
}

if($act=='dell'){
    $str=$selectedRow['row'];
    $id=$selectedRow['id'];
	



   $file_list = file(sps_data_root().'/modules/experts/list.dat');
		
			//Удаляем из списка
			$nom = count($file_list);
			$f = fopen(sps_data_root().'/modules/experts/list.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str != $i){
					fputs($f,$file_list[$i]);
				}
			}
			fclose($f);
			
			unlink(sps_data_root().'/modules/experts/cfg-'.$id.'.dat');
			unlink(sps_data_root().'/modules/experts/prev-'.$id.'.dat');
			
	

	echo'<div class="msg">Специалист удален</div>';

?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php
}

?>
