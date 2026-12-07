<?php
// Authenticate the provider before CMS bootstrap and JSON parsing.
require_once dirname(__DIR__,2).'/system/messaging/webhook.php';
$provided=sps_messaging_webhook_begin('HTTP_X_MAX_BOT_API_SECRET',
    static fn($secret,$site)=>sps_bot_max_forum_authorized($secret,$site),dirname(__DIR__,2));
$_COOKIE=[];$_GET=[];$_POST=[];
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/forum.php';
try {
    $cfg=sps_bot_max_forum_config();
    if(!$cfg['accept']||!hash_equals($cfg['secret'],$provided)||cms_current_origin()!==$cfg['origin']) {http_response_code(403);exit;}
    $update=sps_messaging_webhook_update(32);
    sps_max_forum_process($update,$cfg,$provided);
    // Acknowledge only after the canonical transaction committed.
    echo '{"ok":true}';
} catch(JsonException $e) {http_response_code(400);}
catch(Throwable $e) {error_log('CMS: MAX webhook failed: '.get_class($e));http_response_code(503);echo '{"ok":false}';}
