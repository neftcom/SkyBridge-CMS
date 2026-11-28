<?php
require('../system/global.dat');
require_once DR.'/system/core/site-editor/article-form.php';
require_once DR.'/system/core/site-editor/page-tab-form.php';
require_once DR.'/system/core/site-editor/history.php';
require_once DR.'/system/editor-revision.php';
require_once DR.'/system/editor-drafts.php';
require_once DR.'/system/page-routes.php';
require_once DR.'/system/site-templates.php';
if ($status==='admin'&&cms_db_exists()) {
    require_once DR.'/system/core/content-pages.php';
    $slug=$_GET['page']??$_POST['page']??null;
    $row=is_string($slug)&&sps_page_slug_valid($slug)?cms_page_get($slug):null;
    if ($row&&!empty($row['entry_id'])) {
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {http_response_code(409);exit('Edit the linked content object.');}
        $entry=cms_content_entry(cms_db(),$row['entry_id']);
        header('Location: core.php?'.http_build_query(['view'=>'content_records','ctype'=>$entry['type_key'],'entry_id'=>$entry['entry_id'],'create_page'=>'1']),true,303);
        exit;
    }
}
require(DR.'/templates/admin/start.php');

if($status=='admin'){
	if(isset($_GET['page'])){$page = $_GET['page'];}elseif(isset($_POST['page'])){$page = $_POST['page'];}else{$page = $Config->indexPage;}
	if(isset($_GET['new_page'])){$new_page = $_GET['new_page'];}elseif(isset($_POST['new_page'])){$new_page = $_POST['new_page'];}else{$new_page='off';}
	$dub = isset($_GET['dub'])?$_GET['dub']:0;
	$page = htmlspecialchars(specfilter($page));

	if($act=='index'){
        $pageReadLock=sps_history_lock(sps_data_root().'/pages',false);
		if(Page::exists($page) || $new_page=='on'){
			
			if($new_page=='on'){
				$cfg_page['name'] = '';
				$cfg_page['title'] = '';
				$cfg_page['keywords'] = '';
				$cfg_page['description'] = '';
				$cfg_page['module'] = 'no/module';
				$cfg_page['show'] = 1;
				$inSitemap = true;
				$cfg_page['template'] = 'def/template';
				$editor = '<p></p>';
				$id_page = uniqid();
				echo'<div class="header"><h2>Создание новой страницы</h2></div>';
			}else{
				$obj = new Page($page, $Config);
				$cfg_page['name'] = $obj->name;
				$cfg_page['title'] = $obj->title;
				$cfg_page['keywords'] = $obj->keywords;
				$cfg_page['description'] = $obj->description;
				$cfg_page['module'] = $obj->module;
				$cfg_page['show'] = $obj->access;
				$inSitemap = $obj->inSitemap;
				$cfg_page['template'] = $obj->template;
				$current=sps_history_current('page',$page);
                $article=$current['article'];
                $editor=$article['source_html'];
				$editor = htmlspecialchars($editor);
				$id_page = $dub==1?uniqid():$page;
				if($dub == 1){
					echo'<div class="header"><h2>Создание дубликата страницы</h2></div>';
				}else{
					echo'<div class="header"><h2>Редактирование страницы</h2></div>';
				}
				
			}
			
			if (isset($obj) && !$obj->published) echo '<p role="status">Страница скрыта на сайте. <a href="pages.php#page-visibility">Управление выводом</a></p>';
            if (($saved=$_SESSION['page_saved'] ?? null) && $saved['id']===$page) {
				unset($_SESSION['page_saved']);
				echo '<p role="status">'.htmlspecialchars($saved['message'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
			}
			echo'
			
			<div class="content">
			<form name="form_name" data-sps-editor action="editor.php?" method="post">
			<INPUT TYPE="hidden" NAME="act" VALUE="add">'.sps_admin_csrf_input().'
			<INPUT TYPE="hidden" NAME="page" VALUE="'.$page.'">';
			if($new_page=='on') echo'<INPUT TYPE="hidden" NAME="new_page" VALUE="on">';
			if($dub == 1) echo'<INPUT TYPE="hidden" NAME="dub" VALUE="1">';
            if (isset($current)) echo '<input type="hidden" name="page_revision" value="'.sps_panel_h($current['revision']).'">';
            echo '<div class="page-editor-toolbar"><button type="submit">Сохранить</button>';
            if ($new_page!=='on' && $dub!=1) echo '<a href="'.sps_panel_h(sps_site_page_path($page)).'" target="_blank" rel="noopener">Открыть страницу</a> <a href="history.php?kind=page&amp;id='.rawurlencode($page).'">История правок</a>';
            echo '</div><nav class="panel-subtabs page-editor-tabs" aria-label="Редактирование страницы">
                <button type="button" data-editor-view="content" aria-pressed="true">Содержание</button>
                <button type="button" data-editor-view="properties" aria-pressed="false">Параметры</button>
                <button type="button" data-editor-view="seo" aria-pressed="false">SEO</button>
            </nav><div class="page-editor-name"><label>Название страницы <input type="text" name="new_cfg_name" id="name" value="'.sps_panel_h(html_entity_decode($cfg_page['name'],ENT_QUOTES|ENT_HTML5,'UTF-8')).'" required></label></div><section data-editor-panel="content">';
            sps_page_tab_fields($new_page==='on'?'':$page,$article ?? null);
			echo'
			
			
			<div id="plain-page-body" style="margin-bottom: 10px;">
				<div class="comment">Содержимое страницы</div>
				<div>
					<TEXTAREA id="editor" class="editor" NAME="editor" ROWS="20" COLS="100">'.$editor.'</TEXTAREA>
				</div>';
			echo sps_article_form('page',$article ?? null,null);
            require DR.'/templates/admin/components/wysiwyg.php';
			echo'</div></section><section data-editor-panel="seo">
			<table class="tblform"><tr>
				<td class="tdleft">Титульный заголовок (title):</td>
				<td><input type="text" name="new_cfg_title" value="'.$cfg_page['title'].'"></td>
			</tr>
			
			<tr>
				<td class="tdleft">Ключевые слова (keywords):</td>
				<td><input type="text" name="new_cfg_keywords" value="'.$cfg_page['keywords'].'"></td>
			</tr>
			
			<tr>
				<td class="tdleft">Описание (description):</td>
				<td><input type="text" name="new_cfg_description" value="'.$cfg_page['description'].'"></td>
			</tr>
			
			</table></section><section data-editor-panel="properties"><table class="tblform"><tr>
				<td class="tdleft">Модуль для страницы:</td>
				<td>';
		
				echo'<SELECT NAME="new_cfg_module">';
				echo'<OPTION VALUE="no/module" '.($cfg_page['module'] == 'no/module'?'selected':'').'>Страница без модуля';
				$listModules = System::listModules();
				foreach($listModules as $value){
					if(Module::isIntegrationPage($value) && empty(Module::registry()[$value]['block'])){
						$info = Module::info($value);
						echo '<OPTION VALUE="'.$value.'" '.($cfg_page['module'] == $value?'selected':'').'>'.$info['name'].' '.$info['version'];
					}
				}
				echo'</SELECT>
				</td>
			</tr>
			
			<tr>
				<td class="tdleft">Доступность для просмотра:</td>
				<td>
					<SELECT NAME="new_cfg_show">';
					echo'<OPTION VALUE="1" '.($cfg_page['show'] == 1?'selected':'').'>Всем пользователям';
					echo'<OPTION VALUE="2" '.($cfg_page['show'] == 2?'selected':'').'>Пользователям с преференциями и администратору';
					echo'<OPTION VALUE="0" '.($cfg_page['show'] == 0?'selected':'').'>Только администратору';
					echo'</SELECT>
				</td>
			</tr>
			<tr>
				<td class="tdleft">Карта сайта:</td>
                <td><label><input type="checkbox" name="in_sitemap" value="1" '.($inSitemap?'checked':'').'> Включить страницу и ее карточки</label></td>
            </tr><tr>
                <td class="tdleft">Макет страницы:</td>
                <td><select name="new_cfg_template">';
                $theme=sps_site_template_current($Config->template);
                $stored=sps_site_layout_editor_value($cfg_page['template'],$theme);
                foreach (sps_site_layout_options($theme) as $value=>$label)
                    echo '<option value="'.sps_panel_h($value).'"'.($stored===$value?' selected':'').'>'.sps_panel_h($label).'</option>';
                echo '</select><br><span class="comment">Макеты используют общий шаблон сайта.</span></td>
            </tr><tr>
                <td class="tdleft">Идентификатор (исп. для URL):</td>
				<td>
					<input type="text" name="new_cfg_id_page" id="id" value="'.$id_page.'"'.($new_page!=='on' && $dub!=1 && sps_page_protected_address($page,$Config->indexPage)?' readonly':'').'>
					'.($new_page!=='on' && $dub!=1 && sps_page_protected_address($page,$Config->indexPage)?'<br><span class="comment">Системный адрес закреплен за разделом сайта.</span>':'').' 
					 <br><a href="javascript:void(0);" onclick="document.getElementById(\'id\').value = urlRusLat(document.getElementById(\'name\').value)">Сгенерировать из названия страницы</a>
				</td>
			</tr>
			
			<tr>
				<td class="tdleft">&nbsp;</td>
				<td><span class="comment">Сохранение выполняется для всех вкладок редактора одновременно.</span></td>
			</tr>
			</table></section>
            <div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="pages.php">Вернуться к списку</a></div>
			</form><script src="/templates/admin/assets/core/site-editor/page-editor.js" defer></script><script src="/templates/admin/assets/core/site-editor/editor-guard.js" defer></script>'.sps_editor_draft_script('page').'
			</div>';
		}else{
			if($page == '')$page = 'НЕИЗВЕСТНО';
			System::notification('Ошибка при открытии страницы с идентификатором '.$page.', страница не найдена', 'r');
			echo'<div class="msg">Ошибка при открытии страницы</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'pages.php?\';', 3000)
</script>
<?php
		}
	}

	if($act=='add'){
        sps_admin_post();
        $copy=isset($_POST['dub']) && $_POST['dub']==1;
        $create=$new_page==='on' || $copy;
        $target=$_POST['new_cfg_id_page'] ?? '';
        $note=$create?'Страница создана.':'Страница сохранена.';
        try {
            require_once DR.'/system/core/site-editor/history.php';
            $pageLock=sps_history_lock(sps_data_root().'/pages');
            if (($_POST['new_cfg_module'] ?? '')!=='no/module' && !Module::isIntegrationPage($_POST['new_cfg_module'] ?? null))
                throw new RuntimeException('Выберите подключенный модуль страницы.');
            if (!sps_site_layout_valid($_POST['new_cfg_template'] ?? null,sps_site_template_current($Config->template)))
                throw new RuntimeException('Выберите доступный макет страницы.');
            if ($new_page!=='on' && !Page::exists($page)) throw new RuntimeException('Страница уже удалена или переименована.');
            $current=$new_page==='on'?null:sps_history_current('page',$page);
            if ($current!==null) sps_editor_revision_require($current['revision'],$_POST['page_revision'] ?? null);
            $previous=$current['article'] ?? null;
            if (!in_array((string)($_POST['new_cfg_show'] ?? ''),['0','1','2'],true)) throw new RuntimeException('Выберите доступность страницы.');
            $article=sps_article_from_form($_POST['editor'],$_POST,$previous);
            $article=sps_site_page_form_record($article,$_POST,$new_page==='on'?'':$page);
            if ($target==='company' && isset($_POST['page_view'])) $article['company_documents_configured']=true;
            unset($article['history_id'],$article['history_version']);
            $body=($article['layout'] || isset($article['page_view']))?sps_article_bytes($article):$article['source_html'];

            if (!sps_page_slug_valid($target)) throw new RuntimeException('Укажите допустимый адрес страницы.');
            if ($create && in_array($target,sps_page_route_list(),true)) throw new RuntimeException('Адрес уже используется.');
            $renameFrom=!$create && $target!==$page?$page:null;
            if (Page::add($target,$_POST['new_cfg_name'],$_POST['new_cfg_title'],$_POST['new_cfg_keywords'],
                $_POST['new_cfg_description'],$_POST['new_cfg_show'],$_POST['new_cfg_module'],$_POST['new_cfg_template'],
                $body,isset($_POST['in_sitemap']),!$copy || (new Page($page))->published,$renameFrom)===false) throw new RuntimeException('Не удалось сохранить страницу.');
        } catch (Throwable $error) {
            http_response_code(409);
            echo '<p role="alert">'.htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
            require DR.'/templates/admin/end.php';return;
        }
        sps_editor_draft_after_publish('page',$_POST);
        System::notification($note.' /'.$target,'g');
        setcookie('lastEditPage',$target,time()+32000000,'/');
        $_SESSION['page_saved']=['id'=>$target,'message'=>$note];
        header('Location: editor.php?page='.rawurlencode($target),true,303);exit;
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
