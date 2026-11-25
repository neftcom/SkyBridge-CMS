<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once dirname(__DIR__).'/site-editor/article-form.php';
if (!class_exists('System')) exit; // Запрет прямого доступа

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {$protocol = 'https://';}else{$protocol = 'http://';}

extract(sps_module_settings('newstape'));
require_once __DIR__.'/storage.php';
require_once __DIR__.'/attachments.php';
require_once __DIR__.'/media-form.php';


?>
<?php

if($act=='index'){
	

    echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="index.php">&#8592; Вернуться назад</a><a class="link" href="module.php?module=news-digest">Подбор из RSS</a><a class="link" href="module.php?module='.$MODULE.'&act=cfg">Настройки</a><a class="link" href="module.php?module='.$MODULE.'&act=info">Информация о RSS-ленте</a></div>
    <div class="content">

	<table class="tables">
    <tr>
    <td class="tables_head">Список новостей</td>
    <td class="tables_head" style="text-align: right;"><a href="module.php?module='.$MODULE.'&act=add_block" class="button">Добавить</a></td>
    </tr>';
	
	$arr_file = file(sps_data_root().'/modules/newstape/list.dat');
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
	'.sps_admin_row_button($MODULE,'up_link',$num,$arr_file[$i],'Вверх').' &nbsp; 
	'.sps_admin_row_button($MODULE,'down_link',$num,$arr_file[$i],'Вниз').' &nbsp;
    <a href="module.php?module='.$MODULE.'&act=editor&str='.$num.'">Редактировать</a> &nbsp;
    '.sps_admin_row_button($MODULE,'dell',$num,$arr_file[$i],'Удалить').'
    </td>
    </tr>';
	}
	}
	echo'</table>
    </div>';	
	
}



if($act=='add_block'){
    $candidate=null;$candidateId=$_GET['candidate'] ?? '';
    if ($candidateId!=='') {
        require_once dirname(__DIR__).'/news-digest/drafts.php';
        try {
            if (isset(sps_digest_published_news()[$candidateId])) throw new RuntimeException('Новость уже опубликована.');
            $candidate=sps_digest_ready_candidate($candidateId);
        } catch (Throwable $error) {http_response_code(409);echo '<p>'.sps_news_h($error->getMessage()).'</p>';return;}
    }
    $candidateText=$candidate?sps_news_h(sps_digest_draft_html($candidate['draft'])):'';
    $candidateRecord=null;$candidateApproval='';
    if ($candidate) {
        $draft=$candidate['draft'];$candidateRecord=sps_article_empty(sps_digest_draft_html($draft));
        $candidateRecord['summary']=$draft['summary'];
        $candidateRecord['seo']=['phrase'=>$draft['phrase'],'title'=>$draft['seo_title'],'description'=>$draft['description']];
        $candidateApproval='<input type="hidden" name="rss_candidate_revision" value="'.sps_news_h(sps_digest_candidate_revision($candidate)).'"><p><a href="'.sps_news_h($candidate['url']).'" target="_blank" rel="noopener noreferrer">Проверить оригинал источника</a></p><p><label><input type="checkbox" name="candidate_approved" value="1" required> Проверил исходный источник и согласовал окончательный текст для публикации</label></p>';
    }

	
	echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Добавление новости</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="addblock">'.sps_admin_csrf_input().'<input type="hidden" name="rss_candidate" value="'.sps_news_h($candidateId).'">
	<input type="hidden" name="data_for_rss" value="'.date("D, d M Y").'">
	<input type="hidden" name="time_for_rss" value="'.date("H:i:s O").'">

    <table class="tblform">
    <tr>
    <td>ID новости:</td>
    <td><input type="text" name="id_news" value="'.time().'"></td>
    </tr>
	<tr>
    <td>Заголовок новости:</td>
    <td><input type="text" name="name_news" value="'.sps_news_h($candidate['draft']['title'] ?? '').'"></td>
    </tr>
	<tr>
    <td>Содержание новости:</td>
    <td>
	<div style="width:800px;">
	<TEXTAREA data-news-content NAME="content" ROWS="20" COLS="100" style="height:250px;">'.$candidateText.'</TEXTAREA>'.sps_article_form('newstape',$candidateRecord).'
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
    '.sps_news_media_form().sps_news_related_form().'
	<tr>
    <td>Ссылка на источник:</td>
    <td><input type="text" name="link_source" value="'.sps_news_h($candidate['url'] ?? '').'"></td>
    </tr>
	<tr>
    <td>&nbsp;</td>
    <td>'.$candidateApproval.'<input type="submit" name="" value="'.($candidate?'Согласовать и опубликовать':'Сохранить').'"></td>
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
	$link_video=sps_article_video_field($_POST['link_video'] ?? '');
    if ($link_video===null) {echo '<p>Проверьте адрес видео. Укажите ссылку на сайте или адрес HTTP/HTTPS.</p>';return;}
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

[$imagetype,$length]=sps_news_cover_info($link_prev);

	
	if (str_contains(implode('',[$name_news,$data_news,$link_file,$link_video,$link_prev,$link_source,$data_for_rss,$time_for_rss]),'^')) {
        echo '<p>Поля новости содержат недопустимый разделитель.</p>'; return;
    }
    $inset = $id.'^'.$name_news.'^'.$data_news.'^'.$link_file.'^'.$link_video.'^'.$link_prev.'^'.$link_source.'^'.$data_for_rss.'^'.$time_for_rss.'^'.$last_edit_date.'^'.$length.'^'.$imagetype.'^'.sps_news_attachment_column($_POST).'^';
	
	try {
        sps_news_save(null,$id,$inset,$content,$_POST['related_json'] ?? null,$_POST['rss_candidate'] ?? null,$_POST);
    } catch (RuntimeException $error) { echo htmlspecialchars($error->getMessage()); return; }
    flock($selectedRow['lock'],LOCK_UN);
    require_once DR.'/modules/telegram/client.php';
    try {
        if (sps_tg_settings()['auto']) echo '<p>'.htmlspecialchars(sps_tg_publish($id)).'</p>';
    } catch (Throwable $error) { echo '<p>Новость сохранена. Telegram: '.htmlspecialchars($error->getMessage()).'</p>'; }
    require_once DR.'/modules/max/client.php';
    try {
        if (sps_tg_settings('max')['auto']) echo '<p>'.sps_news_h(sps_tg_publish($id,'sps_max_news_send','max')).'</p>';
    } catch(Throwable $e){echo '<p>Новость сохранена. MAX: '.sps_news_h($e->getMessage()).'</p>';}
    echo'<div class="msg">Новость успешно добавлена</div>';	

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>\';', 3000);
</script>
<?php	
}

if($act=='editor'){
	
if(isset($_GET['str'])){$str = $_GET['str'];}

$arr_file = file(sps_data_root().'/modules/newstape/list.dat');	
$cfg_file = explode('^',$arr_file[$str]);
    $cfg_file[4]=sps_article_video_field($cfg_file[4] ?? '') ?? '';
    $article=sps_article_read(sps_data_root().'/modules/newstape/txt-'.$cfg_file[0].'.dat');

echo'<div class="header"><h1>Управление модулем "Новости"</h1></div>
	<div class="menu_page"><a class="link" href="module.php?module='.$MODULE.'">&#8592; Вернуться назад</a></div>
    <div class="content">
	<h2>Редактирование новости "'.$cfg_file[1].'"</h2>
	
	<form name="forma" action="module.php?module='.$MODULE.'" method="post">
    <input type="hidden" name="act" value="edblock">'.sps_admin_csrf_input().'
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
	<TEXTAREA data-news-content NAME="content" ROWS="20" COLS="100" style="height:250px;">'.htmlspecialchars($article['source_html'], ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</TEXTAREA>'.sps_article_form('newstape',$article,$cfg_file[0]).'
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
    '.sps_news_media_form($cfg_file).sps_news_related_form($cfg_file).'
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
	$link_video=sps_article_video_field($_POST['link_video'] ?? '');
    if ($link_video===null) {echo '<p>Проверьте адрес видео. Укажите ссылку на сайте или адрес HTTP/HTTPS.</p>';return;}
	$link_prev = htmlspecialchars(specfilter($_POST['link_prev']));
	$old_link_prev = htmlspecialchars(specfilter($_POST['old_link_prev']));
	$link_file = htmlspecialchars(specfilter($_POST['link_file']));
	$link_source = htmlspecialchars(specfilter($_POST['link_source']));
	$last_edit_date = time();
	
[$imagetype,$length]=sps_news_cover_info($link_prev);	
	
	if (str_contains(implode('',[$name_news,$data_news,$link_file,$link_video,$link_prev,$link_source,$data_for_rss,$time_for_rss]),'^')) {
        echo '<p>Поля новости содержат недопустимый разделитель.</p>'; return;
    }
    $inset = $id.'^'.$name_news.'^'.$data_news.'^'.$link_file.'^'.$link_video.'^'.$link_prev.'^'.$link_source.'^'.$data_for_rss.'^'.$time_for_rss.'^'.$last_edit_date.'^'.$length.'^'.$imagetype.'^'.sps_news_attachment_column($_POST,$id_old).'^';
		
	try {
        sps_news_save($id_old,$id,$inset,$content,$_POST['related_json'] ?? null,null,$_POST);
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
    $str=$selectedRow['row'];
	


   $file_list = file(sps_data_root().'/modules/newstape/list.dat');

   $file_cfg = explode('^',$file_list[$str]);

	if (!isset($file_list[$str]) || !System::validPath($file_cfg[0])) { http_response_code(404); return; }
    unset($file_list[$str]);
    sps_news_atomic(sps_data_root().'/modules/newstape/list.dat',implode('',$file_list));
    $bodyFile=sps_data_root().'/modules/newstape/txt-'.$file_cfg[0].'.dat';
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
    <input type="hidden" name="act" value="addcfg">'.sps_admin_csrf_input().'
	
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
	
try {sps_module_settings_save($MODULE,compact('idPage','amt_news','name_rss','description_rss','amt_rss'));}
catch (InvalidArgumentException $e) {http_response_code(422);echo '<p role="alert">'.sps_panel_h($e->getMessage()).'</p>';return;}


	
echo'<div class="msg">Настройки успешно сохранены</div>';

?>
<script>
setTimeout('window.location.href = \'module.php?module=<?php echo $MODULE;?>&act=cfg\';', 3000);
</script>
<?php
}

if($act=='info'){
	
$arr_file = file(sps_data_root().'/modules/newstape/list.dat');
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
