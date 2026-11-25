<?php
// Installation-owned command. Never print tokens, secrets or full API error bodies.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$action=$argv[1] ?? 'status';
if (!in_array($action,['status','connect','disconnect'],true) || count($argv)>2) {
    fwrite(STDERR,"Usage: php system/cli/telegram-digest.php [status|connect|disconnect]\n");exit(2);
}
try {
    $token=getenv('SPS_DIGEST_TELEGRAM_BOT_TOKEN') ?: '';
    $secret=getenv('SPS_DIGEST_TELEGRAM_SECRET') ?: '';
    $other=getenv('SPS_TELEGRAM_BOT_TOKEN') ?: '';
    if (!preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D',$token) || ($other!=='' && hash_equals($token,$other)))
        throw new RuntimeException('Настройте отдельный токен бота сбора новостей.');
    if (!function_exists('curl_init')) throw new RuntimeException('Требуется PHP cURL.');
    $origin=rtrim(getenv('SPS_SITE_URL') ?: '', '/');
    if (!preg_match('~^https://[a-z0-9.-]+(?::(?:443|8443))?$~iD',$origin))
        throw new RuntimeException('Задайте публичный HTTPS-адрес сайта SPS_SITE_URL.');
    $webhook=$origin.'/modules/news-digest/telegram-hook.php';
    $request=static function($method,$params=[]) use($token) {
        if (!in_array($method,['getMe','getWebhookInfo','setWebhook','deleteWebhook'],true)) throw new LogicException('Method');
        $ch=curl_init('https://api.telegram.org/bot'.$token.'/'.$method);
        $body='';
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode((object)$params,JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,
            CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$body) {
                if (strlen($body)+strlen($part)>131072) return 0;
                $body.=$part;return strlen($part);
            }]);
        try {
            $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            if (!$ok || $status!==200) throw new RuntimeException('Telegram API: запрос не подтвержден.');
            $r=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            if (($r['ok'] ?? false)!==true) throw new RuntimeException('Telegram API: запрос отклонен.');
            return $r['result'];
        } finally {curl_close($ch);}
    };
    $bot=$request('getMe');
    if (($bot['is_bot'] ?? false)!==true) throw new RuntimeException('Не удалось подтвердить бота.');
    $info=$request('getWebhookInfo');
    $current=$info['url'] ?? '';
    if ($action!=='status' && $current!=='' && $current!==$webhook)
        throw new RuntimeException('У этого бота уже настроен другой webhook. Он не изменен.');
    if ($action==='connect') {
        if (!preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)) throw new RuntimeException('Задайте отдельный секрет webhook.');
        if ($request('setWebhook',['url'=>$webhook,'secret_token'=>$secret,'max_connections'=>4,
                'allowed_updates'=>['channel_post','edited_channel_post','message'],'drop_pending_updates'=>false])!==true)
            throw new RuntimeException('Webhook не подтвержден.');
    } elseif ($action==='disconnect' && $current!=='') {
        if ($request('deleteWebhook',['drop_pending_updates'=>false])!==true) throw new RuntimeException('Отключение не подтверждено.');
    }
    $info=$request('getWebhookInfo');
    echo json_encode(['bot'=>'@'.($bot['username'] ?? ''),'connected'=>($info['url'] ?? '')===$webhook,
        'other_webhook'=>!in_array($info['url'] ?? '',['',$webhook],true),'pending'=>(int)($info['pending_update_count'] ?? 0)],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {fwrite(STDERR,"Команда не выполнена: ".($e instanceof RuntimeException?$e->getMessage():'ошибка обработки ответа').PHP_EOL);exit(1);}
