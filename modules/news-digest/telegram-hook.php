<?php
require_once dirname(__DIR__,2).'/system/telegram-webhook.php';
$provided=sps_tg_webhook_begin('digest',dirname(__DIR__,2));
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/telegram-input.php';
require_once DR.'/system/content-backup.php';
try {
    if (!sps_bot_digest_authorized($provided,DR)) {http_response_code(403);exit;}
    $update=sps_tg_webhook_update();
    $gate=sps_backup_lock(false);
    try {sps_digest_telegram_update($update);} finally {fclose($gate);}
    echo '{"ok":true}';
} catch (JsonException $e) {http_response_code(400);}
catch (Throwable $e) {http_response_code(503);echo '{"ok":false}';}
