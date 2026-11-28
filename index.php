<?php
require_once __DIR__.'/system/request-core.php';
$spsTarget=sps_request_target($_SERVER['REQUEST_URI'] ?? '/');
if ($spsTarget===null) {http_response_code(400);header('Cache-Control: no-store');return;}
$publicPath=$spsTarget['path'];
require_once __DIR__.'/system/core/hosts.php';
try {cms_request_host();} catch (Throwable $error) {http_response_code(503);header('Cache-Control: no-store');exit('Site host unavailable.');}
require_once __DIR__.'/system/site-text.php';
require_once __DIR__.'/system/public-routes.php';
if (is_string($publicPath) && sps_public_legacy_route(__DIR__,$publicPath)) return;
if (is_string($publicPath) && ($publicPath==='/files' || str_starts_with($publicPath,'/files/'))) {
    require_once __DIR__.'/system/storage/media-http.php';
    sps_serve_media(__DIR__,$publicPath); return;
}
if (is_string($publicPath) && preg_match('~^/data(?:/|$)~i',rawurldecode($publicPath))) {http_response_code(403);return;}
if (is_string($publicPath) && isset(sps_site_text_files()[$publicPath])) {
    sps_site_text_serve(__DIR__,$publicPath);
    return;
}
require __DIR__.'/system/global.dat';
if (!empty($GLOBALS['cms_host']['home_uid'])) {
    require_once DR.'/system/core/translations.php';
    $home=cms_page_by_uid($GLOBALS['cms_host']['home_uid'],true);
    if ($home===null) {http_response_code(404);require DR.'/templates/404.html';ob_end_flush();return;}
    $Config->indexPage=$home;
}
if ($publicPath==='/feeds'||str_starts_with($publicPath,'/feeds/')) {
    // Do not collect the complete feed in the global HTML/gzip buffer.
    ob_end_clean();
    require_once DR.'/system/core/content-feeds.php';
    $route=cms_content_feed_route($publicPath);
    if ($route===null) {http_response_code(404);header('Cache-Control: no-store');}
    else cms_content_feed_serve($route);
    return;
}
// A single request sees consistent page and section indexes and bodies.
require_once __DIR__.'/system/page-routes.php';
try {$publicReadLocks=sps_public_content_read_locks();}
catch (Throwable $error) {
    error_log('SPS: public content temporarily unavailable');
    http_response_code(503);header('Cache-Control: no-store');
    exit('Материалы временно недоступны.');
}
require_once DR.'/system/site-templates.php';
if ($publicPath==='/sitemap.xml') {
    require_once DR.'/system/core/sitemap.php';
    cms_sitemap_serve($_GET);
    ob_end_flush();return;
}
if ($publicPath==='/search') {
    header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
    if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);ob_end_flush();return;}
    require_once DR.'/system/core/search.php';
    $search=cms_search_view($_GET);
    $page=new Page($Config->indexPage,$Config);$page->id='search';$page->module='no/module';
    require DR.'/templates/base-minimal/search.php';
    ob_end_flush();return;
}

$spsRoute=sps_request_page_parts(REQUEST_URI,$Config->uriRule,(string)$Config->indexPage);
if ($spsRoute===null) {
    http_response_code(503);header('Cache-Control: no-store');
    exit('Конфигурация адресов недоступна.');
}
$URI=$spsRoute['parts'];
$MODULE_URI=$spsRoute['module'];

//Обработка слешей в конце адресов, в зависимости от настроек редиректим или 404
if($spsRoute['trailing']){
	if($Config->slashRule == '1'){
		$redirect_URI=sps_page_slash_target($publicPath,$Config->indexPage,
            $Config->uriRule==1?(string)($_SERVER['QUERY_STRING'] ?? ''):'');
        if ($redirect_URI===null) {http_response_code(400);exit;}
		header(PROTOCOL.' 301 Moved Permanently');
		header('Location: '.$redirect_URI); ob_end_flush(); exit();
	}
	if($Config->slashRule == '2'){
		header(PROTOCOL.' 404 Not Found'); require __DIR__.'/templates/404.html'; ob_end_flush(); exit();
	}
}


//Обработка страниц
if($Page = Page::find($URI[1], $Config)){
    require_once DR.'/system/core/site-section-routes.php';
    $section=cms_db_exists()?cms_site_section_route(cms_db(),$Page->uid):null;
    if ($section&&(!cms_site_section_page_allowed(cms_db(),$Page->uid)||($section['host_origin']!==null&&$publicPath!=='/'))) {
        http_response_code(404);require DR.'/templates/404.html';ob_end_flush();return;
    }
	$page = $Page;// Склонировали для совместимости со старыми расширениями
	
	if($Page->visibleTo($User) || $status==='admin'){
		
		//Загрузка модуля для страницы
		if($Page->module != 'no/module'){
			if(Module::isIntegrationPage($Page->module)){
				$Page->content.= require(Module::pathRun($Page->module, 'integration_page'));
			}else{
				http_response_code(503);header('Cache-Control: no-store');
                $Page->content = $Page->error;
			}
		}else{
			//Канонический URL для страниц без модуля
			$Page->headhtml.= '<link rel="canonical" href="'.$Config->protocol.'://'.SERVER.($Page->isIndexPage()?'':'/'.$URI[1]).'">';
		}
		
		//Загрузка модулей для всех страниц
		foreach($RunModules->pages as $value){
			if(Module::isIntegrationPages($value)){
				$Page->content.= require(Module::pathRun($value, 'integration_pages'));
			}
		}
		
		// Фикс для ссылок
		if(isset($URI[2]) && $Page->module == 'no/module'// ошибка если есть продолжение ссылки но нет подключенных к странице модулей
			|| REQUEST_URI == '/'.$Config->indexPage) // ошибка если ссылка /index
		{
			header(PROTOCOL.' 404 Not Found'); require __DIR__.'/templates/404.html'; ob_end_flush(); exit();
		}
		
		// Вывод страницы по шаблону
		header('Content-type: text/html; charset=utf-8');
        require_once DR.'/system/site-templates.php';
        $layout=sps_site_layout_handler($Config->template,$Page->template);
        if ($layout!=='') require Module::pathRun($layout,'template');
        else require DR.'/templates/template_not_found.php';
		
	}else{
		header(PROTOCOL.' 404 Not Found'); require __DIR__.'/templates/404.html';
	}
}else{
	header(PROTOCOL.' 404 Not Found'); require __DIR__.'/templates/404.html';
}

// Загрузка модулей для выполнения после генерации, но перед выводом и закрытия кеша вывода
// Таким типом модуля можно производить манипуляции с кешем вывода
foreach($RunModules->end as $value){
	if(Module::isIntegrationEnd($value)){
		require(Module::pathRun($value, 'integration_end'));
	}
}
		
ob_end_flush();
