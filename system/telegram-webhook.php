<?php
require_once __DIR__.'/messaging/webhook.php';
const SPS_TG_WEBHOOK_BYTES=SPS_MESSAGING_WEBHOOK_BYTES;
function sps_tg_webhook_begin(string $kind,string $site): string {
    $authorize=match($kind) {
        'assistant'=>static fn($provided,$site)=>sps_bot_assistant_authorized($provided,$site),
        'digest'=>static fn($provided,$site)=>sps_bot_digest_authorized($provided,$site)
    };
    return sps_messaging_webhook_begin('HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN',$authorize,$site);
}
function sps_tg_webhook_decode(string $raw): array {return sps_messaging_webhook_decode($raw);}
function sps_tg_webhook_update(): array {return sps_messaging_webhook_update();}
