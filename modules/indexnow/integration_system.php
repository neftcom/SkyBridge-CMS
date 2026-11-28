<?php
// Publish only the configured IndexNow key at its exact verification address.
if (!defined('DR')) {http_response_code(404);exit;}
$indexNowMethod=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($indexNowMethod,['HEAD','GET'],true)) return;
$indexNowPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if (!is_string($indexNowPath)||!preg_match('~^/([a-zA-Z0-9-]{8,128})\.txt$~D',$indexNowPath,$indexNowMatch)) return;
$indexNowKey=(new EngineStorage('module.indexnow'))->get('key');
if (!is_string($indexNowKey)||!hash_equals($indexNowKey,$indexNowMatch[1])) return;
header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if ($indexNowMethod==='GET') echo $indexNowKey;
exit;
