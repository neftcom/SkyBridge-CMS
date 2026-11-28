<?php
// Public HTTP entrypoint: validate the target, dispatch services, then render.
require_once __DIR__.'/system/request-core.php';
$cmsPublicTarget=sps_request_target($_SERVER['REQUEST_URI']??'/');
if ($cmsPublicTarget===null) {
    http_response_code(400);header('Cache-Control: no-store');return;
}
$publicPath=$cmsPublicTarget['path'];
require_once __DIR__.'/system/core/hosts.php';
try {cms_request_host();}
catch(Throwable $error) {http_response_code(503);header('Cache-Control: no-store');exit('Site host unavailable.');}
require_once __DIR__.'/system/site-text.php';
require_once __DIR__.'/system/public-routes.php';
if (sps_public_legacy_route(__DIR__,$publicPath)) return;
if ($publicPath==='/files'||str_starts_with($publicPath,'/files/')) {
    require_once __DIR__.'/system/storage/media-http.php';
    sps_serve_media(__DIR__,$publicPath);
    return;
}
if (preg_match('~^/data(?:/|$)~i',rawurldecode($publicPath))) {
    http_response_code(403);header('Cache-Control: no-store');return;
}
if (isset(sps_site_text_files()[$publicPath])) {
    sps_site_text_serve(__DIR__,$publicPath);
    return;
}

require __DIR__.'/system/global.dat';
$publicBuffer=ob_get_level();
if (!empty($GLOBALS['cms_host']['home_uid'])) {
    require_once DR.'/system/core/translations.php';
    $home=cms_page_by_uid($GLOBALS['cms_host']['home_uid'],true);
    if ($home===null) {
        http_response_code(404);require DR.'/templates/404.html';ob_end_flush();return;
    }
    $Config->indexPage=$home;
}
if ($publicPath==='/feeds'||str_starts_with($publicPath,'/feeds/')) {
    // Feed responses have their own bounded, disk-backed output stream.
    ob_end_clean();
    require_once DR.'/system/core/content-feeds.php';
    $feed=cms_content_feed_route($publicPath);
    if ($feed===null) {http_response_code(404);header('Cache-Control: no-store');}
    else cms_content_feed_serve($feed);
    return;
}

require_once DR.'/system/page-routes.php';
require_once DR.'/system/site-templates.php';
try {$publicReadLocks=sps_public_content_read_locks();}
catch(Throwable $error) {
    error_log('CMS: cannot acquire public read snapshot');
    http_response_code(503);header('Cache-Control: no-store');exit('Content unavailable.');
}
try {
    if ($publicPath==='/sitemap.xml') {
        require_once DR.'/system/core/sitemap.php';
        cms_sitemap_serve($_GET);return;
    }
    if ($publicPath==='/search') {
        header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
        if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {
            header('Allow: GET, HEAD');http_response_code(405);return;
        }
        require_once DR.'/system/core/search.php';
        $search=cms_search_view($_GET);
        $page=new Page($Config->indexPage,$Config);$page->id='search';$page->module='no/module';
        require DR.'/templates/base-minimal/search.php';
        return;
    }
    $route=sps_request_page_parts(REQUEST_URI,$Config->uriRule,(string)$Config->indexPage);
    if ($route===null) {
        http_response_code(503);header('Cache-Control: no-store');return;
    }
    $URI=$route['parts'];$MODULE_URI=$route['module'];
    $decision=cms_request_page_status($route,$publicPath,(string)$Config->indexPage,$Config->slashRule);
    if ($decision===301) {
        $location=sps_page_slash_target($publicPath,$Config->indexPage,$Config->uriRule==1?$cmsPublicTarget['query']:'');
        if ($location===null) {http_response_code(400);return;}
        header('Location: '.$location,true,301);return;
    }
    if ($decision===404) {http_response_code(404);require DR.'/templates/404.html';return;}

    $page=Page::find($URI[1],$Config);
    if ($page===null) {http_response_code(404);require DR.'/templates/404.html';return;}
    require_once DR.'/system/core/site-section-routes.php';
    $db=cms_db_exists()?cms_db():null;
    $section=$db?cms_site_section_route($db,$page->uid):null;
    $sectionAllowed=$section===null||cms_site_section_page_allowed($db,$page->uid);
    if (!cms_request_page_allowed($route,$publicPath,(string)$page->module,
        $status==='admin'||$page->visibleTo($User),$sectionAllowed,$section!==null&&$section['host_origin']!==null)) {
        http_response_code(404);require DR.'/templates/404.html';return;
    }
    $Page=$page; // Both names refer to the current page in trusted extension hooks.
    if ($page->module!=='no/module') {
        if (!Module::isIntegrationPage($page->module)) {
            http_response_code(503);header('Cache-Control: no-store');
            $page->content=$page->error;
        } else {
            $markup=require Module::pathRun($page->module,'integration_page');
            if (is_string($markup)) $page->content=(string)$page->content.$markup;
        }
    }
    foreach($RunModules->pages as $value) {
        if (!Module::isIntegrationPages($value)) continue;
        $markup=require Module::pathRun($value,'integration_pages');
        if (is_string($markup)) $page->content=(string)$page->content.$markup;
    }
    // The theme owns canonical URLs and escaping; the request never builds
    // canonical HTML from raw server variables.
    header('Content-Type: text/html; charset=utf-8');
    $layout=sps_site_layout_handler($Config->template,$page->template);
    if ($layout==='') require DR.'/templates/template_not_found.php';
    else require Module::pathRun($layout,'template');
    foreach($RunModules->end as $value)
        if (Module::isIntegrationEnd($value)) require Module::pathRun($value,'integration_end');
} catch(Throwable $error) {
    error_log('CMS: public rendering unavailable: '.get_class($error));
    // Discard incomplete rendering rather than exposing partial page output.
    while(ob_get_level()>$publicBuffer) if (!ob_end_clean()) break;
    if (ob_get_level()===$publicBuffer) ob_clean();
    http_response_code(503);header('Cache-Control: no-store');
    require DR.'/templates/500.html';
} finally {
    foreach(array_reverse($publicReadLocks) as $lock) if (is_resource($lock)) fclose($lock);
    if (ob_get_level()===$publicBuffer) ob_end_flush();
}
