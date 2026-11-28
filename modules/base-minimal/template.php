<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/templates/base-minimal/chrome.php';
require_once DR.'/system/core/page-view.php';
try {$vm=cms_page_view($page,$Config,$MODULE_URI);}
catch(Throwable $e) {error_log('CMS: page view unavailable');http_response_code(503);require DR.'/templates/500.html';return;}
if ($vm===null) {http_response_code(404);require DR.'/templates/404.html';return;}
require DR.'/templates/base-minimal/page.php';
