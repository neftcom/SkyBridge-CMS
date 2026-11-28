<?php
// SPDX-License-Identifier: MIT
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
define('JSON_FLAGS',JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
require_once DR.'/system/function.dat';
require_once DR.'/system/classes/System.dat';
require_once DR.'/system/core/login-policy.php';
sps_storage_assert_layout();
$config=System::getConfig();
echo cms_login_owner_return($config),"\n";
