<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/error.php';
require_once DR.'/system/site-templates.php';
$themeRoot=sps_site_template_root($Config->template);
require_once $themeRoot.'/common/chrome.php';
require_once DR.'/system/core/page-view.php';
try {$vm=cms_page_view($page,$Config,$MODULE_URI);}
catch(Throwable $e) {error_log('CMS: page view unavailable');cms_error_page(503);return;}
if ($vm===null) {cms_error_page(404);return;}
require $themeRoot.'/site/page.php';
