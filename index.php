<?php
// Public router. Static resources, structured feeds and page rendering have
// separate entrypoints and a single canonical host policy.
require_once __DIR__.'/error.php';
require_once __DIR__.'/system/request-core.php';
$target=sps_request_target($_SERVER['REQUEST_URI']??'/');
if ($target===null) {cms_error_page(400);return;}
$publicPath=$target['path'];
// The machine API owns its namespace before any HTML, login, module
// integration hook or ordinary page dispatch is allowed to run.
require_once __DIR__.'/system/core/mobile-api-format.php';
if(cms_mobile_namespace($publicPath)) {
    ini_set('display_errors','0');
    require_once __DIR__.'/system/core/mobile-api.php';
    $mobileId=bin2hex(random_bytes(16));
    $computeRequest=null;
    try {
        if($publicPath==='/api/v1/computestep') {
            require_once __DIR__.'/system/core/calculation-remote-http.php';
            $body=($_SERVER['REQUEST_METHOD']??'')==='POST'?file_get_contents('php://input',false,null,0,CMS_COMPUTE_REQUEST_BYTES+1):null;
            $computeRequest=cms_compute_http_preflight($target,$_SERVER,is_string($body)?$body:null,time());
            $mobileRequest=['lang'=>null];
        } else {
            $mobileBody=($_SERVER['REQUEST_METHOD']??'')==='POST'?file_get_contents('php://input',false,null,0,cms_mobile_body_limit($publicPath)+1):null;
            $mobileRequest=cms_mobile_request($target,$_SERVER,is_string($mobileBody)?$mobileBody:null);
        }
    }
    catch(CmsMobileHttpError $e) {cms_mobile_emit($mobileId,null,null,$e->status,$e->reason);return;}
    catch(Throwable $e) {error_log('CMS: machine API preflight unavailable: '.get_class($e));cms_mobile_emit($mobileId,null,null,503,'site_unavailable');return;}
    // No browser/admin credential or UI preference is a native grant.
    $_COOKIE=[];$_GET=$mobileRequest['lang']===null?[]:['lang'=>$mobileRequest['lang']];
    $cmsMachineRequest=true;$cmsHtmlErrors=false;
    try {require __DIR__.'/system/global.dat';}
    catch(Throwable $e) {error_log('CMS: mobile bootstrap unavailable: '.get_class($e));cms_mobile_emit($mobileId,null,null,503,'site_unavailable');return;}
    if($computeRequest!==null) cms_compute_http_serve($mobileId,$computeRequest,$Config);
    else cms_mobile_serve($mobileId,$mobileRequest,$Config);
    return;
}
require_once __DIR__.'/system/core/hosts.php';
try {cms_request_host();}
catch(Throwable) {cms_error_page(503);return;}
require_once __DIR__.'/system/public-routes.php';
require_once __DIR__.'/system/site-text.php';

if (sps_public_legacy_route(__DIR__,$publicPath)) {
    if (in_array(http_response_code(),[404,405],true)) cms_error_page(http_response_code());
    return;
}
// An installed wizard has its own entrypoint. A missing one must stay unavailable at either spelling.
if (preg_match('~^/install(?:/|$)~i',rawurldecode($publicPath))) {
    cms_error_page(404);return;
}
if (preg_match('~^/data(?:/|$)~i',rawurldecode($publicPath))) {
    cms_error_page(403);return;
}
if ($publicPath==='/files'||str_starts_with($publicPath,'/files/')) {
    require_once __DIR__.'/system/storage/media-http.php';
    sps_serve_media(__DIR__,$publicPath);return;
}
if (array_key_exists($publicPath,sps_site_text_files())) {
    sps_site_text_serve(__DIR__,$publicPath);return;
}
require_once __DIR__.'/system/core/module-public-routes.php';
$cmsHtmlErrors=!cms_module_public_route_path($publicPath)&&$publicPath!=='/feeds'&&!str_starts_with($publicPath,'/feeds/');
require __DIR__.'/system/global.dat';
$renderLevel=ob_get_level();
require_once DR.'/system/core/login-policy.php';
if (cms_login_reserved_path($publicPath)) {
    $privateKind=cms_login_private_kind($publicPath,$Config);
    if ($privateKind==='login') {
        require_once DR.'/system/admin-entry.php';
        cms_private_login_view($Config,$status);return;
    }
    if ($privateKind==='recover'&&cms_current_origin()===cms_primary_origin()) {
        $cmsPrivateRecovery=true;
        require DR.'/vid/newpassword.php';return;
    }
    cms_error_page(404);return;
}
$GLOBALS['cms_host']['primary_home_slug']=(string)$Config->indexPage;
$aliasHome=null;
if ($GLOBALS['cms_host']['home_uid']??null) {
    require_once DR.'/system/core/translations.php';
    $home=cms_page_by_uid($GLOBALS['cms_host']['home_uid'],true);
    if ($home!==null) {$aliasHome=$home;$Config->indexPage=$home;}
}
if ($publicPath==='/feeds'||str_starts_with($publicPath,'/feeds/')) {
    if (ob_get_level()===$renderLevel) ob_end_clean();
    if (!cms_module_public_route_dispatch($publicPath,$_GET)) {header('Cache-Control: no-store');http_response_code(404);}
    return;
}
require_once DR.'/system/page-routes.php';
require_once DR.'/system/site-templates.php';
$unavailablePage=static function() use ($publicPath): void {
    if (!cms_request_public_page_path($publicPath)||!cms_request_redirect_home($publicPath,$_SERVER)) cms_error_page(404);
};
$readGuards=[];
try {
    $readGuards=sps_public_content_read_locks();
    if (cms_module_public_route_dispatch($publicPath,$_GET)) return;
    if ($publicPath==='/search') {
        header('Cache-Control: private, no-store');
        header('Content-Type: text/html; charset=utf-8');
        if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {
            header('Allow: GET, HEAD');cms_error_page(405);return;
        }
        require_once DR.'/system/core/search.php';
        $search=cms_search_view($_GET);
        require_once DR.'/system/core/ui-surfaces.php';
        $search['shell_surfaces']=cms_ui_surface_shell();
        $page=new Page($Config->indexPage,$Config);
        $page->id='search';$page->module='no/module';
        require sps_site_template_root($Config->template).'/site/search.php';return;
    }

    require_once DR.'/system/core/site-section-routes.php';
    $db=cms_db_exists()?cms_db():null;
    $canonicalPath=rtrim($publicPath,'/')?:'/';
    $mapped=$db?cms_site_section_resolve($db,$canonicalPath):null;
    if (!$mapped&&$publicPath==='/'&&!($GLOBALS['cms_host']['primary']??true)&&$aliasHome===null) {cms_error_page(404);return;}
    $route=$mapped?['parts'=>['',$mapped['slug']],'module'=>'/','trailing'=>$publicPath!==$canonicalPath]:
        sps_request_page_parts(REQUEST_URI,$Config->uriRule,(string)$Config->indexPage);
    if (!$route) {cms_error_page(503);return;}
    $URI=$route['parts'];$MODULE_URI=$route['module'];
    switch($mapped?($route['trailing']?($Config->slashRule==1?301:($Config->slashRule==2?404:200)):200):cms_request_page_status($route,$publicPath,(string)$Config->indexPage,$Config->slashRule)) {
        case 301:
            $canonical=$mapped?$canonicalPath.($target['query']!==''?'?'.$target['query']:''):
                sps_page_slash_target($publicPath,$Config->indexPage,$Config->uriRule==1?$target['query']:'');
            if ($canonical===null) {cms_error_page(400);return;}
            header('Location: '.$canonical,true,301);return;
        case 404:
            $unavailablePage();return;
    }
    $page=Page::find($URI[1],$Config);
    if (!$page) {$unavailablePage();return;}
    $section=$db?cms_site_section_route($db,$page->uid):null;
    $allowed=$section===null||($mapped!==null&&$mapped['page_uid']===$page->uid&&cms_site_section_page_allowed($db,$page->uid));
    if (!cms_request_page_allowed($route,$publicPath,$page->module,
        $status==='admin'||$page->visibleTo($User),$allowed,false)) {
        $unavailablePage();return;
    }

    // Only an authorized ordinary HTML page with no query is redirected.
    if ($target['query']===''&&$MODULE_URI==='/'&&$page->module==='no/module') {
        $languageQuery=cms_preferred_public_language_query($_SERVER['REQUEST_METHOD']??'GET',$_GET);
        if ($languageQuery!==null) {
            header('Cache-Control: private, no-store');
            header('Location: '.$languageQuery,true,302);return;
        }
    }
    $Page=$page;
    if ($page->module!=='no/module') {
        if (Module::isIntegrationPage($page->module)) {
            $part=require Module::pathRun($page->module,'integration_page');
            if (is_string($part)) $page->content.=$part;
        } else {
            header('Cache-Control: no-store');http_response_code(503);
            $page->content=$page->error;
        }
    }
    foreach($RunModules->pages as $value) {
        if (Module::isIntegrationPages($value)) {
            $part=require Module::pathRun($value,'integration_pages');
            if (is_string($part)) $page->content.=$part;
        }
    }
    header('Content-Type: text/html; charset=utf-8');
    $layout=sps_site_layout_handler($Config->template,$page->template);
    if ($layout==='') require DR.'/templates/template_not_found.php';
    else require DR.'/system/core/page-dispatch.php';
    foreach($RunModules->end as $value)
        if (Module::isIntegrationEnd($value)) require Module::pathRun($value,'integration_end');
} catch(Throwable $failure) {
    error_log('CMS public request: '.get_class($failure));
    while(ob_get_level()>$renderLevel) if (!ob_end_clean()) break;
    if (ob_get_level()===$renderLevel) ob_clean();
    cms_error_page(503);
} finally {
    foreach(array_reverse($readGuards) as $guard) if (is_resource($guard)) fclose($guard);
    if (ob_get_level()===$renderLevel) ob_end_flush();
}
