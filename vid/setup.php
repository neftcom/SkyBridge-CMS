<?php
define('SPS_SETUP_ADVANCED',true);
$installer=dirname(__DIR__).'/install/index.php';
if (!is_file($installer)) {http_response_code(404);exit;}
require $installer;
