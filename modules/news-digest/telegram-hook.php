<?php
// Authenticate the webhook before loading the CMS or parsing untrusted input.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
$provided=$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
require_once dirname(__DIR__,2).'/system/bot-credentials.php';
try {
    if (!is_string($provided) || !sps_bot_digest_authorized($provided,dirname(__DIR__,2))) {http_response_code(403);exit;}
} catch (Throwable $e) {http_response_code(503);exit;}
if (!((($_SERVER['HTTPS'] ?? '')==='on') || (int)($_SERVER['SERVER_PORT'] ?? 0)===443)) {http_response_code(403);exit;}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>262144) {http_response_code(413);exit;}
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/telegram-input.php';
require_once DR.'/system/content-backup.php';
try {
    $raw=file_get_contents('php://input',false,null,0,262145);
    if (!is_string($raw) || strlen($raw)>262144) {http_response_code(413);exit;}
    $update=json_decode($raw,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if (!is_array($update)) {http_response_code(400);exit;}
    $gate=sps_backup_lock(false);
    try {sps_digest_telegram_update($update);} finally {fclose($gate);}
    echo '{"ok":true}';
} catch (JsonException $e) {http_response_code(400);}
catch (Throwable $e) {http_response_code(503);echo '{"ok":false}';}
