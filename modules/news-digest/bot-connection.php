<?php
require_once dirname(__DIR__).'/telegram/client.php';

function sps_digest_bot_request(string $token,string $method,array $params=[]): array {
    return sps_tg_api($method,$params,$token);
}
function sps_digest_bot_webhook(string $origin): string {
    return sps_bot_origin($origin).'/modules/news-digest/telegram-hook.php';
}
function sps_digest_bot_public(array $bot,array $info,string $webhook): array {
    $url=$info['url'] ?? null;
    if (!is_string($url)) throw new RuntimeException('Telegram не подтвердил состояние webhook.');
    $username=$bot['username'] ?? '';
    return ['bot'=>is_string($username)&&preg_match('/^[a-z0-9_]{3,32}$/iD',$username)?'@'.$username:'',
        'connected'=>$url===$webhook,'other_webhook'=>$url!=='' && $url!==$webhook,
        'pending'=>max(0,(int)($info['pending_update_count'] ?? 0))];
}
function sps_digest_bot_checked(callable $api,string $token,string $method,array $params=[]) {
    $r=$api($token,$method,$params);
    if (!is_array($r) || ($r['ok'] ?? false)!==true || !array_key_exists('result',$r))
        throw new RuntimeException('Telegram не подтвердил операцию. Проверьте токен и подключение.');
    return $r['result'];
}
function sps_digest_bot_control(string $action,$input='',?string $origin=null,?callable $transport=null): array {
    if (!in_array($action,['status','connect','disconnect','remove','disable-local'],true) || !is_string($input))
        throw new InvalidArgumentException('Неизвестное действие подключения.');
    $api=$transport ?? 'sps_digest_bot_request';$input=trim($input);
    return sps_bot_lock(static function(array $state,callable $save) use($action,$input,$origin,$api) {
        $old=sps_bot_digest_config($state);
        $token=$action==='connect' && $input!==''?$input:$old['token'];
        $site=$action==='connect' && $origin!==null?sps_bot_origin($origin):$old['origin'];
        if ($action==='disable-local') {
            $state['digest']=['token'=>$old['token'],'origin'=>$old['origin'],'secret'=>'','accept'=>false];$save($state);
            return ['bot'=>'','connected'=>false,'other_webhook'=>false,'pending'=>0,'local_only'=>true];
        }
        if ($action==='remove' && $token==='') {
            $state['digest']=['token'=>'','origin'=>$site,'secret'=>'','accept'=>false];$save($state);
            return ['bot'=>'','connected'=>false,'other_webhook'=>false,'pending'=>0];
        }
        if ($site==='') throw new InvalidArgumentException('Укажите публичный HTTPS-адрес сайта.');
        $hook=sps_digest_bot_webhook($site);
        if (!sps_bot_valid_token('digest',$token)) throw new InvalidArgumentException('Укажите отдельный токен бота сбора новостей.');
        if ($action==='connect') {
            sps_bot_distinct('digest',$token,$state);
            // Do not silently abandon a live webhook on a different bot.
            if ($old['token']!=='' && $old['accept'] && explode(':',$old['token'],2)[0]!==explode(':',$token,2)[0]) {
                $previous=sps_digest_bot_checked($api,$old['token'],'getWebhookInfo');
                if (!is_array($previous) || !is_string($previous['url'] ?? null) || $previous['url']===sps_digest_bot_webhook($old['origin']))
                    throw new RuntimeException('Сначала отключите прежнего бота сбора новостей.');
            }
        }
        // A revoked token can be removed locally; no other remote webhook is altered.
        $me=$api($token,'getMe',[]);
        if ($action==='remove' && is_array($me) && ($me['ok'] ?? null)===false && ($me['error_code'] ?? null)===401) {
            $state['digest']=['token'=>'','origin'=>$site,'secret'=>'','accept'=>false];$save($state);
            return ['bot'=>'','connected'=>false,'other_webhook'=>false,'pending'=>0];
        }
        $bot=is_array($me)&&($me['ok'] ?? null)===true?($me['result'] ?? null):null;
        if (!is_array($bot) || ($bot['is_bot'] ?? false)!==true) throw new RuntimeException('Не удалось подтвердить токен Telegram-бота.');
        $info=sps_digest_bot_checked($api,$token,'getWebhookInfo');
        if (!is_array($info)) throw new RuntimeException('Не удалось прочитать состояние webhook.');
        $status=sps_digest_bot_public($bot,$info,$hook);
        if ($action==='status') return $status;
        if ($action==='remove') {
            if ($status['connected']) throw new RuntimeException('Сначала отключите прием новостей.');
            $state['digest']=['token'=>'','origin'=>$site,'secret'=>'','accept'=>false];$save($state);
            return ['bot'=>'','connected'=>false,'other_webhook'=>$status['other_webhook'],'pending'=>0];
        }
        if ($status['other_webhook']) throw new RuntimeException('У бота настроен другой webhook. Он не изменен.');
        if ($action==='connect') {
            $secret=($old['accept'] && $old['origin']===$site && $old['token']!=='' &&
                explode(':',$old['token'],2)[0]===explode(':',$token,2)[0] &&
                preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$old['secret']))?$old['secret']:bin2hex(random_bytes(32));
            // Persist first: a callback may arrive before setWebhook returns.
            // If the network answer is ambiguous, keep the same secret/token
            // so status/retry can reconcile the actual Telegram configuration.
            $state['digest']=['token'=>$token,'origin'=>$site,'secret'=>$secret,'accept'=>true];$save($state);
            if (sps_digest_bot_checked($api,$token,'setWebhook',['url'=>$hook,'secret_token'=>$secret,
                    'max_connections'=>4,'allowed_updates'=>['channel_post','edited_channel_post','message'],'drop_pending_updates'=>false])!==true)
                throw new RuntimeException('Webhook не подтвержден.');
        } elseif ($status['connected']) {
            if (sps_digest_bot_checked($api,$token,'deleteWebhook',['drop_pending_updates'=>false])!==true)
                throw new RuntimeException('Отключение не подтверждено.');
        }
        $info=sps_digest_bot_checked($api,$token,'getWebhookInfo');
        if (!is_array($info)) throw new RuntimeException('Не удалось проверить результат подключения.');
        $status=sps_digest_bot_public($bot,$info,$hook);
        if ($action==='connect' && !$status['connected']) throw new RuntimeException('Прием не подтвержден. Повторите проверку.');
        if ($action==='disconnect') {
            if ($status['connected'] || $status['other_webhook']) throw new RuntimeException('Отключение не подтверждено.');
            $state['digest']=['token'=>$token,'origin'=>$site,'secret'=>'','accept'=>false];$save($state);
        }
        return $status;
    });
}
