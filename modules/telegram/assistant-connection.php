<?php
require_once dirname(__DIR__,2).'/system/messaging/telegram.php';

function sps_assistant_quota($value,string $label): int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,4}$/D',(string)$value)
        || (int)$value>10000) throw new InvalidArgumentException('Проверьте лимит: '.$label.'.');
    return (int)$value;
}
function sps_assistant_connection(string $action,array $post=[],?callable $transport=null): array {
    if (!in_array($action,['status','connect','disconnect','disable-local'],true)) throw new InvalidArgumentException('Неизвестное действие.');
    $api=$transport ?? 'sps_tg_bot_request';
    return sps_bot_lock(static function(array $state,callable $save) use($action,$post,$api) {
        $old=sps_bot_assistant_config($state);$token=$old['token'];
        if ($action==='disable-local') {
            $cfg=$old;unset($cfg['token']);$cfg['accept']=false;$cfg['ai']=false;$cfg['secret']='';
            $state['telegram']=array_replace($state['telegram']??[],['token'=>$token,'assistant'=>$cfg]);$save($state);
            return ['bot'=>'','connected'=>false,'other_webhook'=>false,'pending'=>0,'local_only'=>true];
        }
        if ($token==='') throw new RuntimeException('Сначала сохраните токен Telegram-бота.');
        sps_bot_distinct('telegram',$token,$state);
        $origin=$old['origin'];
        if ($action==='connect') {
            if (!is_string($post['assistant_origin'] ?? null)) throw new InvalidArgumentException('Укажите HTTPS-адрес.');
            $origin=sps_bot_origin($post['assistant_origin']);
        }
        if ($origin==='') throw new InvalidArgumentException('Укажите публичный HTTPS-адрес сайта.');
        $webhook=sps_bot_origin($origin).'/modules/telegram/assistant-hook.php';
        $bot=sps_tg_bot_checked($api,$token,'getMe');
        if (!is_array($bot) || ($bot['is_bot'] ?? false)!==true) throw new RuntimeException('Telegram не подтвердил бота.');
        $info=sps_tg_bot_checked($api,$token,'getWebhookInfo');
        if (!is_array($info)) throw new RuntimeException('Не удалось проверить webhook.');
        $status=sps_tg_bot_public($bot,$info,$webhook);
        if ($action==='status') return $status;
        if ($status['other_webhook']) throw new RuntimeException('У бота уже настроен другой webhook. Он не изменен.');
        $cfg=$old;unset($cfg['token']);
        if ($action==='connect') {
            $daily=sps_assistant_quota($post['assistant_daily'] ?? null,'в сутки');
            $per=sps_assistant_quota($post['assistant_per_chat'] ?? null,'на посетителя');
            if ($per>$daily) throw new InvalidArgumentException('Лимит посетителя не может превышать общий лимит.');
            $cfg=['origin'=>$origin,'secret'=>$old['accept'] && $old['origin']===$origin?$old['secret']:bin2hex(random_bytes(32)),
                'accept'=>true,'ai'=>isset($post['assistant_ai']),'daily'=>$daily,'per_chat'=>$per];
            $state['telegram']=array_replace($state['telegram']??[],['token'=>$token,'assistant'=>$cfg]);$save($state);
            if (sps_tg_bot_checked($api,$token,'setWebhook',['url'=>$webhook,'secret_token'=>$cfg['secret'],
                'allowed_updates'=>['message'],'max_connections'=>4,'drop_pending_updates'=>false])!==true)
                throw new RuntimeException('Telegram не подтвердил регистрацию помощника.');
        } elseif ($status['connected'] && sps_tg_bot_checked($api,$token,'deleteWebhook',['drop_pending_updates'=>false])!==true) {
            throw new RuntimeException('Telegram не подтвердил отключение.');
        }
        $info=sps_tg_bot_checked($api,$token,'getWebhookInfo');
        if (!is_array($info)) throw new RuntimeException('Не удалось проверить результат.');
        $status=sps_tg_bot_public($bot,$info,$webhook);
        if ($action==='connect' && !$status['connected']) throw new RuntimeException('Подключение не подтверждено. Повторите проверку.');
        if ($action==='disconnect') {
            if ($status['connected'] || $status['other_webhook']) throw new RuntimeException('Отключение не подтверждено.');
            $cfg['accept']=false;$cfg['ai']=false;$cfg['secret']='';
            $state['telegram']=array_replace($state['telegram']??[],['token'=>$token,'assistant'=>$cfg]);$save($state);
        }
        return $status;
    });
}
