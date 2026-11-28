<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/templates/admin/chrome.php';
require_once __DIR__.'/include/page-visibility.php';
require_once DR.'/system/page-routes.php';
require_once DR.'/system/admin-page-list.php';
require_once DR.'/system/core/content-pages.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$message='';
if ($act==='visibility') sps_page_update_visibility();
if ($act==='dell') {
    sps_admin_post();
    $guard=null;
    try {
        $slug=$_POST['page']??null;
        if (!sps_page_slug_valid($slug)) throw new InvalidArgumentException('Недопустимый адрес страницы.');
        if (sps_page_protected_address($slug,$Config->indexPage)) throw new DomainException('Главную страницу нельзя удалить.');
        $guard=sps_history_lock(sps_data_root().'/pages');
        $record=sps_history_current('page',$slug);
        sps_editor_revision_require($record['revision'],$_POST['revision']??null);
        if (!Page::delete($slug)) throw new DomainException('Страница недоступна.');
        System::notification('Удалена страница /'.$slug);
        $_SESSION['page_visibility_message']='Страница удалена.';
    } catch(Throwable $failure) {
        http_response_code($failure instanceof InvalidArgumentException?422:409);
        $message=$failure instanceof InvalidArgumentException||$failure instanceof DomainException||
            ($failure instanceof RuntimeException&&!($failure instanceof PDOException))?$failure->getMessage():'Не удалось удалить страницу.';
    } finally {if (is_resource($guard)) fclose($guard);}
    if ($message==='') {header('Location: pages.php#page-visibility',true,303);exit;}
    $act='index';
} elseif (!in_array($act,['index','search'],true)) {http_response_code(404);exit;}
elseif (!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit;}

$query=sps_admin_page_query($_GET['q']??'');
$items=[];$guard=null;
try {
    $guard=sps_history_lock(sps_data_root().'/pages',false);
    $routes=sps_page_route_list();
    foreach(array_reverse($routes) as $slug) {
        try {
            $page=Page::find($slug,$Config,$routes);
            if (!$page) throw new RuntimeException('Missing page.');
            if (sps_admin_page_match($page,$query)) $items[]=['id'=>$slug,'page'=>$page,'error'=>''];
        } catch(Throwable) {
            if ($query===''||sps_admin_page_match((object)['id'=>$slug],$query))
                $items[]=['id'=>$slug,'page'=>null,'error'=>'Данные страницы недоступны.'];
        }
    }
    $view=sps_admin_page_slice($items,$_GET['nom_page']??1);
    $db=cms_db_exists()?cms_db():null;
    foreach($view['items'] as &$item) {
        if ($item['page']===null) continue;
        try {
            $uid=$item['page']->uid;
            $entryId=$db?cms_content_page_id($db,$uid):null;
            $item['typed']=$entryId?cms_content_entry($db,$entryId):null;
            if (!$item['typed']) $item['revision']=sps_history_current('page',$item['id'])['revision'];
        } catch(Throwable) {$item['page']=null;$item['error']='Не удалось прочитать версию страницы.';}
    }
    unset($item);
} catch(Throwable) {
    http_response_code(409);$message=$message?:'Не удалось получить список страниц.';
    $view=sps_admin_page_slice([],1);
} finally {if (is_resource($guard)) fclose($guard);}

$h='sps_panel_h';
require DR.'/templates/admin/start.php';
if ($message!=='') echo '<p role="alert">'.$h($message).'</p>';
sps_page_visibility_notice();
?>
<section class="content" id="page-visibility">
<p><a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1"><?=cms_h(cms_t('content_page_new'))?></a></p>
<form action="pages.php" method="get" class="sps-publication-search">
<input type="search" name="q" value="<?=cms_h($query)?>" aria-label="Поиск страниц" placeholder="Поиск страниц"><button>Найти</button>
<?php if($query!==''): ?><a href="pages.php">Сбросить</a><?php endif; ?></form>
<h2><?=$query===''?'Страницы':'Результаты поиска'?></h2><p>Всего: <?=$view['count']?> · <?=$view['page']?> / <?=$view['pages']?></p>
<div class="listrez">
<?php foreach($view['items'] as $item):
    $id=$item['id'];$page=$item['page'];
    if (!$page): ?><div class="item item_page"><p role="alert"><?=cms_h($item['error'].' '.$id)?></p></div><?php continue;endif;
    $typed=$item['typed'];
    $edit=$typed?'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$typed['type_key'],'entry_id'=>$typed['entry_id'],'create_page'=>'1']):'editor.php?page='.rawurlencode($id);
    $public=sps_site_page_path($id,$Config->indexPage);
    $protected=sps_page_protected_address($id,$Config->indexPage);
    $state=match($page->access) {'1'=>'Доступно всем','2'=>'Доступно по правам',default=>'Только администратору'};
    if (!$page->published) $state='Скрыта на сайте';
    if ($typed&&($typed['state']!=='published'||(int)$typed['publish_at']>time()))
        $state=cms_t($typed['state']!=='published'?'content_'.$typed['state']:'content_publish_at');
    $actions=[sps_admin_icon_link($edit,'edit',cms_t('edit'))];
    if (!$typed) {
        array_unshift($actions,sps_admin_icon_link($edit.'&dub=1','copy','Создать дубликат'));
        $actions[]=sps_page_visibility_button($page,true,$item['revision']);
        $actions[]=sps_admin_button('pages.php',['act'=>'dell','page'=>$id,'revision'=>$item['revision']],
            $protected?'Удаление главной страницы недоступно':'Удалить страницу',true,'delete',$protected);
    }
?>
<article class="item item_page">
<div class="sps-page-actions"><?=sps_admin_action_group(...$actions)?></div>
<div class="name_page"><img src="/templates/admin/assets/page.svg" alt=""> <a href="<?=cms_h($edit)?>"><?=cms_h(html_entity_decode($page->name,ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a></div>
<p>URL: <a href="<?=cms_h($public)?>" target="_blank" rel="noopener"><?=cms_h($public)?></a> · <?=cms_h($state)?><?=$typed?' · '.cms_h(cms_t('content_page')):''?><?=$protected?' · Главная':''?></p>
<div class="comment">Изменено: <?=cms_h(date('d.m.Y H:i:s',(int)$page->time))?></div>
</article>
<?php endforeach; ?>
<?php if(!$view['items']): ?><p>Страницы не найдены.</p><?php endif; ?></div>
<nav class="page-editor-toolbar" aria-label="Страницы списка">
<?php if($view['page']>1): ?><a href="<?=cms_h(sps_admin_page_list_url($query,$view['page']-1))?>">Назад</a><?php endif; ?>
<?php if($view['page']<$view['pages']): ?><a href="<?=cms_h(sps_admin_page_list_url($query,$view['page']+1))?>">Далее</a><?php endif; ?>
</nav></section>
<?php require DR.'/templates/admin/end.php';
