<?php
// The request envelope is shared; each trusted endpoint supplies its own
// provider header and credential authorizer. No request-derived callback.
const SPS_MESSAGING_WEBHOOK_BYTES=262144;
function sps_messaging_webhook_begin(string $header,callable $authorize,string $site): string {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
    if(strcasecmp((string)($_SERVER['HTTPS']??''),'on')!==0&&(int)($_SERVER['SERVER_PORT']??0)!==443) {http_response_code(403);exit;}
    if((int)($_SERVER['CONTENT_LENGTH']??0)>SPS_MESSAGING_WEBHOOK_BYTES) {http_response_code(413);exit;}
    require_once dirname(__DIR__).'/bot-credentials.php';
    $provided=$_SERVER[$header]??null;
    try {
        if(!is_string($provided)||!$authorize($provided,$site)) {http_response_code(403);exit;}
    } catch(Throwable $e) {http_response_code(503);exit;}
    return $provided;
}
function sps_messaging_webhook_decode(string $raw,int $depth=64): array {
    if(strlen($raw)>SPS_MESSAGING_WEBHOOK_BYTES) throw new LengthException('Webhook too large.');
    $update=json_decode($raw,true,$depth,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if(!is_array($update)||!str_starts_with(ltrim($raw),'{')) throw new JsonException('Invalid webhook JSON object.');
    return $update;
}
function sps_messaging_webhook_update(int $depth=64): array {
    $raw=file_get_contents('php://input',false,null,0,SPS_MESSAGING_WEBHOOK_BYTES+1);
    try {
        if(!is_string($raw)) throw new LengthException('Webhook unreadable.');
        return sps_messaging_webhook_decode($raw,$depth);
    } catch(LengthException $e) {http_response_code(413);exit;}
}
