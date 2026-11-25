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
 
	echo'
	
    <div class="content">
	
	<table class="tables">
    <tr>
    <td class="tables_head">Список документов</td>
    <td class="tables_head" style="text-align: right;">Действия</td>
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
    <td>'.$cfg_file[1].sps_content_visibility_label('documents',$cfg_file).'</td>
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
	<h2>Добавление документа</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'

    <table class="tblform">
    <tr><td>Видимость:</td><td>'.sps_content_visibility_select('documents',[]).'</td></tr>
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
    $group=$_POST['doc_group'] ?? 'company';
    try {sps_content_document_save(null,$name_doc,$link_doc,$group,$content,$_POST['content_visibility'] ?? null);}
    catch (Throwable $error) {http_response_code(422);echo '<p>'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';return;}

    echo'<div class="msg">Документ успешно добавлен</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
$str=filter_var($_GET['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$arr_file=file(sps_module_data('documents').'/list.dat');
if ($str===false || !isset($arr_file[$str])) {http_response_code(404);return;}
$cfg_file=explode('^',$arr_file[$str]);

echo'
	
    <div class="content">
	<h2>Редактирование документа "'.htmlspecialchars(html_entity_decode($cfg_file[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().sps_editor_card_revision_input('documents',$cfg_file[0]).'
	<input type="hidden" name="str" value="'.$str.'">
	<input type="hidden" name="id" value="'.$cfg_file[0].'">

    <table class="tblform">
    <tr><td>Видимость:</td><td>'.sps_content_visibility_select('documents',$cfg_file).'</td></tr>
    <tr>
    <td>Раздел</td><td>'.sps_doc_select(sps_site_doc_group($cfg_file)).'</td></tr><tr><td>Заголовок документа:</td>
    <td><input type="text" name="name_doc" value="'.htmlspecialchars(html_entity_decode($cfg_file[1] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></td>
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
    <td><input type="text" name="link_doc" value="'.htmlspecialchars(html_entity_decode($cfg_file[2] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></td>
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
	
    $str=filter_var($_POST['str'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($str===false) {http_response_code(400);return;}
	$id = $_POST['id'];
    if (!System::validPath($id ?? null)) {http_response_code(400); return;}
	$name_doc = htmlspecialchars(specfilter($_POST['name_doc']));
	$content = $_POST['content'];
    try {require_once DR.'/system/editor-html.php';if ($content!==sps_editor_revision_file(sps_module_data('documents').'/txt-'.$id.'.dat')) sps_editor_html_validate($content);} catch (Throwable $error) {http_response_code(422);echo '<p>'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';return;}
	$link_doc = htmlspecialchars(specfilter($_POST['link_doc']));
	
	$group=$_POST['doc_group'] ?? null;
    if ($group===null) $group=sps_site_doc_group(sps_site_rows('documents')[$id] ?? [$id]);
    if (!is_string($group) || !isset(sps_site_doc_groups()[$group])) {http_response_code(422);return;}
    try {sps_content_document_save($id,$name_doc,$link_doc,$group,$content,$_POST['content_visibility'] ?? null);}
    catch (Throwable $error) {http_response_code(422);echo '<p>'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';return;}

    echo'<div class="msg">Изменения сохранены</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=editor&str=<?php echo $str;?>\';', 3000);
</script>
<?php	
}

// Deletion is handled atomically in system/admin-content.php.
?>