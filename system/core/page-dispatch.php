<?php
// Internal public page dispatcher. The router has already resolved and authorized the page.
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/error.php';
require_once DR.'/system/site-templates.php';
require_once __DIR__.'/page-view.php';
$themeRoot=sps_site_template_root($layout);
try {$vm=cms_page_view($page,$Config,$MODULE_URI);}
catch(Throwable $e) {error_log('CMS: page view unavailable');cms_error_page(503);return;}
if ($vm===null) {cms_error_page(404);return;}
require_once $themeRoot.'/common/chrome.php';
require $themeRoot.'/site/page.php';
