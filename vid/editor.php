<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/site-editor/article-form.php';
require_once DR.'/system/core/site-editor/page-tab-form.php';
require_once DR.'/system/core/site-editor/history.php';
require_once DR.'/system/editor-revision.php';
require_once DR.'/system/editor-drafts.php';
require_once DR.'/system/page-routes.php';
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/content-pages.php';

if ($status!=='admin') {require DR.'/templates/admin/start.php';exit;}
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($method,['GET','HEAD','POST'],true)||($method==='POST'?$act!=='add':$act!=='index')) {
    http_response_code(405);exit('Операция недоступна.');
}
$input=$method==='POST'?$_POST:$_GET;
$page=$input['page']??$Config->indexPage;
$new_page=($input['new_page']??'')==='on'?'on':'off';
$dub=(string)($input['dub']??'0')==='1'?1:0;
if (!sps_page_slug_valid($page)||($new_page==='on'&&$dub===1)) {http_response_code(400);exit('Недопустимый адрес страницы.');}

$row=cms_page_get($page);
if ($new_page!=='on'&&!empty($row['entry_id'])) {
    if ($method==='POST') {http_response_code(409);exit('Редактируйте связанный объект.');}
    $entry=cms_content_entry(cms_db(),$row['entry_id']);
    if (!$entry) {http_response_code(404);exit;}
    header('Location: core.php?'.http_build_query(['view'=>'content_records','ctype'=>$entry['type_key'],
        'entry_id'=>$entry['entry_id'],'create_page'=>'1']),true,303);exit;
}
$notice='';$unsaved=null;
if ($method==='POST') {
    sps_admin_post();
    $lock=null;
    try {
        $lock=sps_history_lock(sps_data_root().'/pages');
        if (($_POST['page_complete']??null)!=='1') throw new InvalidArgumentException(cms_mt('site-editor','form_changed'));
        $create=$new_page==='on'||$dub===1;
        $target=$_POST['new_cfg_id_page']??null;
        $module=$_POST['new_cfg_module']??null;
        $layout=$_POST['new_cfg_template']??null;
        $access=$_POST['new_cfg_show']??null;
        if (!sps_page_slug_valid($target)||!in_array($access,['0','1','2'],true))
            throw new InvalidArgumentException('Проверьте адрес и доступность страницы.');
        if ($module!=='no/module'&&(!Module::isIntegrationPage($module)||!empty(Module::registry()[$module]['block'])))
            throw new InvalidArgumentException('Выберите доступный модуль страницы.');
        if (!sps_site_layout_valid($layout,sps_site_template_current($Config->template)))
            throw new InvalidArgumentException('Выберите допустимый макет.');
        if ($create&&Page::exists($target)) throw new DomainException('Этот адрес уже используется.');
        $current=$new_page==='on'?null:sps_history_current('page',$page);
        if ($current!==null) {
            if (!empty(cms_page_get($page)['entry_id'])) throw new DomainException('Редактируйте связанный объект.');
            sps_editor_revision_require($current['revision'],$_POST['page_revision']??null);
        }
        foreach(['new_cfg_name','new_cfg_title','new_cfg_keywords','new_cfg_description','editor'] as $field)
            if (!is_string($_POST[$field]??null)) throw new InvalidArgumentException('Форма страницы неполная.');
        $article=sps_article_from_form($_POST['editor'],$_POST,$current['article']??null);
        $article=sps_site_page_form_record($article,$_POST,$new_page==='on'?'':$page);
        unset($article['history_id'],$article['history_version']);
        $rename=!$create&&$target!==$page?$page:null;
        $published=$dub!==1||(Page::find($page)?->published??false);
        if (!Page::add($target,$_POST['new_cfg_name'],$_POST['new_cfg_title'],$_POST['new_cfg_keywords'],
            $_POST['new_cfg_description'],$access,$module,$layout,sps_article_bytes($article),isset($_POST['in_sitemap']),$published,$rename))
            throw new RuntimeException('Страница не сохранена.');
        $note=$create?'Страница создана.':'Страница сохранена.';
    } catch(Throwable $failure) {
        http_response_code($failure instanceof InvalidArgumentException?422:409);
        $notice=$failure instanceof InvalidArgumentException||$failure instanceof DomainException||
            ($failure instanceof RuntimeException&&!($failure instanceof PDOException))?$failure->getMessage():'Не удалось сохранить страницу.';
        $unsaved=is_string($_POST['editor']??null)?$_POST['editor']:null;
    } finally {if (is_resource($lock)) fclose($lock);}
    if ($notice==='') {
        sps_editor_draft_after_publish('page',$_POST);
        System::notification($note.' /'.$target);
        setcookie('lastEditPage',$target,['expires'=>time()+32000000,'path'=>'/','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Lax']);
        $_SESSION['page_saved']=['id'=>$target,'message'=>$note];
        header('Location: editor.php?page='.rawurlencode($target),true,303);exit;
    }
    $act='index';
}

$current=null;$obj=null;
$readGuard=sps_history_lock(sps_data_root().'/pages',false);
try {
    if ($new_page!=='on') {
        $obj=Page::find($page,$Config);
        if (!$obj) throw new DomainException('Страница больше недоступна.');
        $current=sps_history_current('page',$page);
    }
} catch(Throwable) {
    http_response_code(404);
    $notice='Не удалось открыть страницу.';
    if ($unsaved===null) {
        fclose($readGuard);
        require DR.'/templates/admin/start.php';
        echo '<p role="alert">'.cms_h($notice).'</p><p><a href="pages.php">Список страниц</a></p>';
        require DR.'/templates/admin/end.php';return;
    }
    $new_page='on';$dub=0;$obj=null;$current=null;
}
$article=$current['article']??null;
$source=$article['source_html']??'<p></p>';
$slug=$obj&&$dub!==1?$page:'page-'.bin2hex(random_bytes(6));
$theme=sps_site_template_current($Config->template);
$selectedLayout=sps_site_layout_editor_value($obj?->template??'def/template',$theme);
$protected=$obj&&$dub!==1&&sps_page_protected_address($page,$Config->indexPage);
$plain=static fn($value)=>html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
$modules=['no/module'=>'Страница без модуля'];
foreach(System::listModules() as $id)
    if (Module::isIntegrationPage($id)&&empty(Module::registry()[$id]['block'])) $modules[$id]=Module::info($id)['name'];
$selectedModule=$obj?->module??'no/module';
if (!isset($modules[$selectedModule])) $modules[$selectedModule]=$selectedModule.' (недоступен)';
$select=static function(string $name,array $options,string $selected): void {
    echo '<select name="'.cms_h($name).'">';
    foreach($options as $key=>$label) echo '<option value="'.cms_h($key).'"'.((string)$key===$selected?' selected':'').'>'.cms_h($label).'</option>';
    echo '</select>';
};
require DR.'/templates/admin/start.php';
?>
<div class="header"><h2><?=$new_page==='on'?'Новая страница':($dub===1?'Дубликат страницы':'Редактор страницы')?></h2></div>
<?php if($notice!==''): ?><p role="alert"><?=cms_h($notice)?></p><?php endif; ?>
<?php if($obj&&!$obj->published): ?><p role="status">Страница скрыта. <a href="pages.php#page-visibility">Управление выводом</a></p><?php endif; ?>
<?php if(($saved=$_SESSION['page_saved']??null)&&$saved['id']===$page): unset($_SESSION['page_saved']); ?><p role="status"><?=cms_h($saved['message'])?></p><?php endif; ?>
<?php if($unsaved!==null): ?><details open><summary>Несохранённое содержимое</summary><textarea rows="8" readonly><?="\n".cms_h($unsaved)?></textarea></details><?php endif; ?>
<div class="content">
<form name="form_name" data-sps-editor action="editor.php" method="post">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="add"><input type="hidden" name="page" value="<?=cms_h($page)?>">
<?php if($new_page==='on'): ?><input type="hidden" name="new_page" value="on"><?php endif; ?>
<?php if($dub===1): ?><input type="hidden" name="dub" value="1"><?php endif; ?>
<?php if($current!==null): ?><input type="hidden" name="page_revision" value="<?=cms_h($current['revision'])?>"><?php endif; ?>
<div class="page-editor-toolbar"><button>Сохранить</button>
<?php if($obj&&$dub!==1): ?><a href="<?=cms_h(sps_site_page_path($page))?>" target="_blank" rel="noopener">Открыть страницу</a><a href="history.php?kind=page&amp;id=<?=rawurlencode($page)?>">История правок</a><?php endif; ?></div>
<nav class="panel-subtabs page-editor-tabs" aria-label="Разделы редактора">
<?php foreach(['content'=>'Содержание','properties'=>'Параметры','seo'=>'SEO'] as $key=>$label): ?><button type="button" data-editor-view="<?=$key?>" aria-pressed="<?=$key==='content'?'true':'false'?>"><?=$label?></button><?php endforeach; ?>
</nav>
<div class="page-editor-name"><label>Название <input name="new_cfg_name" id="name" value="<?=cms_h($plain($obj?->name??''))?>" required></label></div>
<section data-editor-panel="content">
<?php sps_page_tab_fields($new_page==='on'?'':$page,$article); ?>
<div id="plain-page-body"><label for="editor">Содержимое страницы</label><?=cms_field_control('editor',['type'=>'textarea','id'=>'editor','class'=>'editor','rows'=>20,'cols'=>100],$source)?>
<?=sps_article_form('page',$article,null)?>
<?php require DR.'/templates/base-minimal/components/wysiwyg.php'; ?>
</div></section>
<section data-editor-panel="properties" class="settings-fields"><div class="settings-grid">
<label>Модуль <?php $select('new_cfg_module',$modules,$selectedModule); ?></label>
<label>Доступ <?php $select('new_cfg_show',['1'=>'Всем','2'=>'Пользователям с правами и администратору','0'=>'Администратору'],(string)($obj?->access??'1')); ?></label>
<label><input name="in_sitemap" type="checkbox" value="1" <?=($obj?->inSitemap??true)?'checked':''?>> <?=cms_h(cms_t('public_addresses'))?></label>
<label>Макет <?php $select('new_cfg_template',sps_site_layout_options($theme),$selectedLayout); ?></label>
<label>Адрес<input name="new_cfg_id_page" id="id" value="<?=cms_h($slug)?>" <?=$protected?'readonly':''?> required></label>
<?php if($protected): ?><p>Адрес системной страницы закреплён.</p><?php else: ?><button type="button" onclick="document.getElementById('id').value=urlRusLat(document.getElementById('name').value)">Создать адрес из названия</button><?php endif; ?>
</div></section>
<section data-editor-panel="seo" class="settings-fields"><div class="settings-grid">
<?php foreach(['title'=>'Титульный заголовок','keywords'=>'Ключевые слова','description'=>'Описание'] as $key=>$label): ?><label><?=$label?><input name="new_cfg_<?=$key?>" value="<?=cms_h($plain($obj?->$key??''))?>"></label><?php endforeach; ?>
</div></section>
<div class="page-editor-toolbar"><button>Сохранить</button><a href="pages.php">К списку страниц</a></div>
<input type="hidden" name="page_complete" value="1">
</form>
<script src="/templates/admin/assets/core/site-editor/page-editor.js" defer></script>
<script src="/templates/admin/assets/core/site-editor/editor-guard.js" defer></script>
<?=sps_editor_draft_script('page')?>
</div>
<?php
fclose($readGuard);
require DR.'/templates/admin/end.php';
