<?php
require_once dirname(__DIR__,2).'/system/telegram-webhook.php';
$provided=sps_tg_webhook_begin('assistant',dirname(__DIR__,2));
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/assistant.php';
try {
    $cfg=sps_bot_assistant_config();
    if (!$cfg['accept'] || !hash_equals($cfg['secret'],$provided)) {http_response_code(403);exit;}
    $update=sps_tg_webhook_update();
    sps_assistant_process($update,$cfg);
    echo '{"ok":true}';
} catch(JsonException $e) {http_response_code(400);}
catch(Throwable $e) {http_response_code(503);echo '{"ok":false}';}
