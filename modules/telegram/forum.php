<?php
require_once __DIR__.'/forum-format.php';
require_once dirname(__DIR__,2).'/system/core/discussion-bridge.php';
require_once dirname(__DIR__,2).'/system/core/content-delivery.php';
require_once dirname(__DIR__,2).'/system/core/blocks.php';
require_once dirname(__DIR__,2).'/system/messaging/service.php';
require_once dirname(__DIR__,2).'/system/content-backup.php';

function sps_tg_forum_connection(array $cfg): string {
    if(!$cfg['accept']||$cfg['token']===''||$cfg['origin']!==cms_delivery_origin()||!class_exists('Module')||!Module::enabled('telegram'))
        throw new DomainException('Telegram forum webhook unavailable.');
    return hash('sha256','telegram:'.sps_tg_forum_id(explode(':',$cfg['token'],2)[0]));
}
function sps_tg_forum_current(array $cfg): array {
    $live=sps_bot_assistant_config();
    if(sps_tg_forum_connection($live)!==sps_tg_forum_connection($cfg)||!hash_equals($live['token'],$cfg['token'])||
        !hash_equals($live['secret'],$cfg['secret'])||$live['origin']!==$cfg['origin']) throw new DomainException('Telegram connection changed.');
    // Check uncached module state before any write or external transport.
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'));
    if(!cms_module_runtime_enabled('telegram',cms_module_raw_registry(),$state,cms_db())) throw new DomainException('Telegram disabled.');
    return $live;
}
function sps_tg_forum_verify(array $cfg,string $chat,?callable $api=null): void {
    $chat=sps_tg_forum_id($chat,true);$api??='sps_tg_bot_request';
    cms_messaging_require_idle_db();
    $me=sps_tg_bot_checked($api,$cfg['token'],'getMe');
    $group=sps_tg_bot_checked($api,$cfg['token'],'getChat',['chat_id'=>$chat]);
    if(!is_array($me)||($me['is_bot']??null)!==true||sps_tg_forum_id($me['id']??null)!==explode(':',$cfg['token'],2)[0]||
        !is_array($group)||($group['type']??null)!=='supergroup'||($group['is_forum']??null)!==true||sps_tg_forum_id($group['id']??null,true)!==$chat)
        throw new DomainException('Telegram forum supergroup not verified.');
    $member=sps_tg_bot_checked($api,$cfg['token'],'getChatMember',['chat_id'=>$chat,'user_id'=>$me['id']]);
    if(!is_array($member)||!in_array($member['status']??null,['creator','administrator'],true))
        throw new DomainException('The bot must be an administrator of the forum supergroup.');
}
// Route bridge commands before the private assistant. Group messages, edited
// updates and linking secrets never enter the AI/contact path.
function sps_tg_forum_process(array $update,array $cfg): bool {
    $event=sps_tg_forum_event($update);
    if($event===null) return sps_tg_forum_reserved_command($update)||($update['message']['chat']['type']??null)!=='private';
    try {$connection=sps_tg_forum_connection($cfg);}catch(DomainException $e){return true;}
    if(cms_current_origin()!==$cfg['origin']) return true;
    try {
        cms_discussion_bridge_ingest(cms_db(),'telegram',$connection,$event,static fn()=>sps_tg_forum_current($cfg));
    } catch(DomainException|InvalidArgumentException $e) {
        // Permanent validation/ACL denial; transient storage and rate failures
        // propagate to the authenticated webhook for provider retry.
        error_log('CMS: Telegram forum event rejected: '.get_class($e));
    }
    return true;
}
function sps_tg_forum_next(): ?string {
    $cfg=sps_bot_assistant_config();
    try {$connection=sps_tg_forum_connection($cfg);}catch(DomainException $e){return null;}
    $network=cms_network_snapshot('telegram');
    $guard=static function()use($cfg,$network): void {sps_tg_forum_current($cfg);cms_network_assert($network,'telegram');};
    return cms_discussion_bridge_deliver_next(cms_db(),'telegram',$connection,$guard,
        static function(array $job)use($cfg): array {sps_tg_forum_verify($cfg,$job['chat']);return sps_tg_forum_send_params($job);},
        static fn(array $params)=>sps_tg_api('sendMessage',$params,$cfg['token']),
        'sps_tg_forum_confirmation');
}
