<?php
require_once __DIR__.'/system/site-text.php';
$publicPath=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH);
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
require('./system/global.dat');
// A single request sees consistent page and section indexes and bodies.
require_once __DIR__.'/system/page-routes.php';
try {$publicReadLocks=sps_public_content_read_locks();}
catch (Throwable $error) {
    error_log('SPS: public content temporarily unavailable');
    http_response_code(503);header('Cache-Control: no-store');
    exit('Материалы временно недоступны.');
}
if ($publicPath==='/search' && !Page::exists('search')) {require DR.'/templates/sps-expert/search.php';ob_end_flush();return;}

if($Config->uriRule == 1){ // Разрешаем произвольные GET параметры
	if (strpos(REQUEST_URI, '?') !== false) {
		$URI = explode('/', substr(REQUEST_URI, 0, strpos(REQUEST_URI, '?')));
	}else{
		$URI = explode('/', REQUEST_URI);
	}
}
if($Config->uriRule == 2){ // Запрещаем произвольные GET параметры
	$URI = explode('/', REQUEST_URI);
}
if($URI[1] == ''){$URI[1] = $Config->indexPage;}
$MODULE_URI = array();
for($i = 2, $c = count($URI); $i < $c; ++$i){
	$MODULE_URI[] = $URI[$i];
}
$MODULE_URI = '/'.implode('/', $MODULE_URI);


//Обработка слешей в конце адресов, в зависимости от настроек редиректим или 404
$last_key_URI = count($URI) - 1;
if(strlen($URI[$last_key_URI]) == 0){
	if($Config->slashRule == '1'){
		$redirect_URI=sps_page_slash_target(is_string($publicPath)?$publicPath:implode('/',$URI),$Config->indexPage,
            $Config->uriRule==1?(string)($_SERVER['QUERY_STRING'] ?? ''):'');
        if ($redirect_URI===null) {http_response_code(400);exit;}
		header(PROTOCOL.' 301 Moved Permanently');
		header('Location: '.$redirect_URI); ob_end_flush(); exit();
	}
	if($Config->slashRule == '2'){
		header(PROTOCOL.' 404 Not Found'); require('./templates/404.html'); ob_end_flush(); exit();
	}
}


//Обработка страниц
if($Page = Page::find($URI[1], $Config)){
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
			header(PROTOCOL.' 404 Not Found'); require('./templates/404.html'); ob_end_flush(); exit();
		}
		
		// Вывод страницы по шаблону
		header('Content-type: text/html; charset=utf-8');
        require_once DR.'/system/site-templates.php';
        $layout=sps_site_layout_handler($Config->template,$Page->template);
        if ($layout!=='') require Module::pathRun($layout,'template');
        else require DR.'/templates/template_not_found.php';
		
	}else{
		header(PROTOCOL.' 404 Not Found'); require('./templates/404.html');
	}
}else{
	header(PROTOCOL.' 404 Not Found'); require('./templates/404.html');
}

// Загрузка модулей для выполнения после генерации, но перед выводом и закрытия кеша вывода
// Таким типом модуля можно производить манипуляции с кешем вывода
foreach($RunModules->end as $value){
	if(Module::isIntegrationEnd($value)){
		require(Module::pathRun($value, 'integration_end'));
	}
}
		
ob_end_flush();
?>