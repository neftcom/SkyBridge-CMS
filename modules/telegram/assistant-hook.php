<?php
// Reject unauthenticated callbacks before loading the CMS or parsing JSON.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if (!((strcasecmp((string)($_SERVER['HTTPS'] ?? ''),'on')===0) || (int)($_SERVER['SERVER_PORT'] ?? 0)===443)) {http_response_code(403);exit;}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>262144) {http_response_code(413);exit;}
require_once dirname(__DIR__,2).'/system/bot-credentials.php';
$provided=$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
try {
    if (!is_string($provided) || !sps_bot_assistant_authorized($provided,dirname(__DIR__,2))) {http_response_code(403);exit;}
} catch(Throwable $error) {http_response_code(503);exit;}
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/assistant.php';
try {
    $cfg=sps_bot_assistant_config();
    if (!$cfg['accept'] || !hash_equals($cfg['secret'],$provided)) {http_response_code(403);exit;}
    $raw=file_get_contents('php://input',false,null,0,262145);
    if (!is_string($raw) || strlen($raw)>262144) {http_response_code(413);exit;}
    $update=json_decode($raw,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if (!is_array($update)) {http_response_code(400);exit;}
    sps_assistant_process($update,$cfg);
    echo '{"ok":true}';
} catch(JsonException $e) {http_response_code(400);}
catch(Throwable $e) {http_response_code(503);echo '{"ok":false}';}
