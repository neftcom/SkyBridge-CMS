<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit('Требуется вход в панель управления.');}
require_once DR.'/templates/admin/chrome.php';
require_once __DIR__.'/include/page-visibility.php';
require_once DR.'/system/page-routes.php';
require_once DR.'/system/admin-page-list.php';
require_once DR.'/system/core/content-pages.php';
$method=$_SERVER['REQUEST_METHOD'] ?? '';
$message='';$failed=false;
if ($act==='visibility') sps_page_update_visibility();
if ($act==='dell') {
    sps_admin_post();
    try {
        $id=$_POST['page'] ?? null;
        if (!sps_page_slug_valid($id)) throw new InvalidArgumentException('Некорректный адрес страницы.');
        if (sps_page_protected_address($id,$Config->indexPage)) throw new RuntimeException('Системный раздел нельзя удалить. При необходимости скройте его на сайте.');
        $lock=sps_history_lock(sps_data_root().'/pages');
        try {
            $current=sps_history_current('page',$id);
            sps_editor_revision_require($current['revision'],$_POST['revision'] ?? null);
            if (!Page::delete($id)) throw new RuntimeException('Страница больше недоступна.');
        } finally {fclose($lock);}
        System::notification('Удалена страница с идентификатором '.$id,'g');
        $_SESSION['page_visibility_message']='Страница удалена.';
        header('Location: pages.php#page-visibility',true,303);exit;
    } catch (InvalidArgumentException|RuntimeException|JsonException|DomainException $error) {
        http_response_code($error instanceof InvalidArgumentException?422:409);$message=$error->getMessage();$failed=true;
    }
    $act='index';
} elseif (!in_array($act,['index','search'],true)) {http_response_code(404);exit('Действие не найдено.');}
elseif (!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit('Действие недоступно.');}
require DR.'/templates/admin/start.php';
$h='sps_panel_h';
if ($message!=='') echo '<p role="alert">'.$h($message).'</p>';
sps_page_visibility_notice();
$query=sps_admin_page_query($_GET['q'] ?? '');
$items=[];$lock=null;
try {
    $lock=sps_history_lock(sps_data_root().'/pages',false);
    $routes=sps_page_route_list();
    foreach (array_reverse($routes) as $id) {
        try {
            $page=Page::find($id,$Config,$routes);
            if ($page===null) throw new RuntimeException('Страница отсутствует.');
            if (!sps_admin_page_match($page,$query)) continue;
            $items[]=['id'=>$id,'page'=>$page,'error'=>''];
        } catch (Throwable $error) {
            if ($query==='' || sps_admin_page_match((object)['id'=>$id],$query))
                $items[]=['id'=>$id,'page'=>null,'error'=>'Недоступны данные страницы.'];
        }
    }
    $view=sps_admin_page_slice($items,$_GET['nom_page'] ?? 1);
    // Revisions cover metadata and body. Only compute them for visible rows.
    foreach ($view['items'] as &$item) if ($item['page']!==null) {
        try {
            $entryId=cms_db_exists()?cms_content_page_id(cms_db(),$item['page']->uid):null;
            $item['typed']=$entryId?cms_content_entry(cms_db(),$entryId):null;
            if (!$item['typed']) $item['revision']=sps_history_current('page',$item['id'])['revision'];
        }
        catch(Throwable $error) {$item['page']=null;$item['error']='Не удалось прочитать актуальную версию страницы.';}
    }
    unset($item);
} catch (Throwable $error) {
    http_response_code(409);echo '<p role="alert">'.$h('Не удалось прочитать список страниц. Проверьте хранилище.').'</p>';
    $view=sps_admin_page_slice([],1);
} finally {if (is_resource($lock)) fclose($lock);}
?>
<section class="content" id="page-visibility">
<p><a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1"><?=$h(cms_t('content_page_new'))?></a></p>
<form method="get" action="pages.php" class="sps-publication-search">
<input type="search" name="q" value="<?=$h($query)?>" placeholder="Поиск по страницам" aria-label="Поиск по страницам"><button type="submit">Найти</button>
<?php if ($query!==''): ?><a href="pages.php">Сбросить</a><?php endif; ?></form>
<h2><?=$query===''?'Все страницы':'Результаты поиска'?></h2>
<p>Страниц: <?=$view['count']?>. Страница <?=$view['page']?> из <?=$view['pages']?>.</p>
<div class="listrez">
<?php foreach ($view['items'] as $item):
    $id=$item['id'];$page=$item['page'];
    if ($page===null): ?>
<div class="item item_page"><p role="alert"><?=$h($item['error'])?> <?=$h($id)?></p></div>
<?php continue;endif;
    $typed=$item['typed']??null;
    $url=$typed?'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$typed['type_key'],'entry_id'=>$typed['entry_id'],'create_page'=>'1']):'editor.php?page='.rawurlencode($id);
    $public=$id===$Config->indexPage?'/':'/'.rawurlencode($id);
    $protected=sps_page_protected_address($id,$Config->indexPage);
    $state=$typed&&($typed['state']!=='published'||(int)$typed['publish_at']>time())?cms_t($typed['state']!=='published'?'content_'.$typed['state']:'content_publish_at'):(!$page->published?'Скрыта на сайте':match((string)$page->access) {'1'=>'Доступно всем','2'=>'Доступно пользователям с преференциями','0'=>'Только администратору',default=>'Неизвестный режим доступа'});
    ?>
<div class="item item_page">
<div class="sps-page-actions"><?php if($typed): ?><?=sps_admin_icon_link($url,'edit',cms_t('edit'))?><?php else: ?><?=sps_admin_action_group(
    sps_admin_icon_link($url.'&dub=1','copy','Создать дубликат'),
    sps_admin_icon_link($url,'edit','Редактировать'),
    sps_page_visibility_button($page,true,$item['revision']),
    sps_admin_button('pages.php',['act'=>'dell','page'=>$id,'revision'=>$item['revision']],$protected?'Системный раздел — удаление недоступно':'Удалить страницу',true,'delete',$protected)
)?><?php endif; ?></div>
<div class="name_page"><img src="/templates/admin/assets/page.svg" alt=""> <a href="<?=$h($url)?>"><?=$h(html_entity_decode($page->name,ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a></div>
<div>URL: <a href="<?=$h($public)?>" target="_blank" rel="noopener"><?=$h($public)?></a> · <?=$h($state)?><?=$typed?' · '.$h(cms_t('content_page')):''?><?=$protected?' · Системный раздел':''?></div>
<div class="comment">Изменено: <?=$h(date('d.m.Y H:i:s',(int)$page->time))?></div>
</div>
<?php endforeach; if (!$view['items']): ?><p>Страницы не найдены.</p><?php endif; ?>
</div>
<nav class="page-editor-toolbar" aria-label="Страницы списка">
<?php if ($view['page']>1): ?><a href="<?=$h(sps_admin_page_list_url($query,$view['page']-1))?>">Назад</a><?php endif; ?>
<?php if ($view['page']<$view['pages']): ?><a href="<?=$h(sps_admin_page_list_url($query,$view['page']+1))?>">Дальше</a><?php endif; ?></nav>
</section>
<?php require DR.'/templates/admin/end.php'; ?>
