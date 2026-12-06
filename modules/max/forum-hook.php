<?php
// The only public MAX module entrypoint. Reject before parsing or bootstrapping.
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if(strcasecmp((string)($_SERVER['HTTPS']??''),'on')!==0&&(int)($_SERVER['SERVER_PORT']??0)!==443) {http_response_code(403);exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>262144) {http_response_code(413);exit;}
require_once dirname(__DIR__,2).'/system/bot-credentials.php';
$provided=$_SERVER['HTTP_X_MAX_BOT_API_SECRET']??null;
try {
    if(!is_string($provided)||!sps_bot_max_forum_authorized($provided,dirname(__DIR__,2))) {http_response_code(403);exit;}
} catch(Throwable $e) {http_response_code(503);exit;}
$_COOKIE=[];$_GET=[];$_POST=[];
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/forum.php';
try {
    $cfg=sps_bot_max_forum_config();
    if(!$cfg['accept']||!hash_equals($cfg['secret'],$provided)||cms_current_origin()!==$cfg['origin']) {http_response_code(403);exit;}
    $raw=file_get_contents('php://input',false,null,0,262145);
    if(!is_string($raw)||strlen($raw)>262144) {http_response_code(413);exit;}
    $update=json_decode($raw,true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if(!is_array($update)||array_is_list($update)) throw new JsonException('Invalid MAX update.');
    sps_max_forum_process($update,$cfg,$provided);
    // Acknowledge only after the canonical transaction committed.
    echo '{"ok":true}';
} catch(JsonException $e) {http_response_code(400);}
catch(Throwable $e) {error_log('CMS: MAX webhook failed: '.get_class($e));http_response_code(503);echo '{"ok":false}';}
