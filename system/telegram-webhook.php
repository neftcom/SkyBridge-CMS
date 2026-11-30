<?php
// Reject unauthorized requests before CMS bootstrap and JSON parsing.
const SPS_TG_WEBHOOK_BYTES=262144;
function sps_tg_webhook_begin(string $kind,string $site): string {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
    if (strcasecmp((string)($_SERVER['HTTPS']??''),'on')!==0&&(int)($_SERVER['SERVER_PORT']??0)!==443) {http_response_code(403);exit;}
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>SPS_TG_WEBHOOK_BYTES) {http_response_code(413);exit;}
    require_once __DIR__.'/bot-credentials.php';
    $provided=$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'';
    try {
        $authorize=match($kind){'assistant'=>'sps_bot_assistant_authorized','digest'=>'sps_bot_digest_authorized'};
        if (!is_string($provided)||!$authorize($provided,$site)) {http_response_code(403);exit;}
    } catch(Throwable $e) {http_response_code(503);exit;}
    return $provided;
}
function sps_tg_webhook_decode(string $raw): array {
    if (strlen($raw)>SPS_TG_WEBHOOK_BYTES) throw new LengthException('Webhook too large.');
    $update=json_decode($raw,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if (!is_array($update)) throw new JsonException('Invalid webhook JSON.');
    return $update;
}
function sps_tg_webhook_update(): array {
    $raw=file_get_contents('php://input',false,null,0,SPS_TG_WEBHOOK_BYTES+1);
    try {
        if (!is_string($raw)) throw new LengthException('Webhook unreadable.');
        return sps_tg_webhook_decode($raw);
    } catch(LengthException $e) {http_response_code(413);exit;}
}
