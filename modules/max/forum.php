<?php
require_once __DIR__.'/forum-connection.php';
require_once dirname(__DIR__,2).'/system/core/discussion-bridge.php';
require_once dirname(__DIR__,2).'/system/content-backup.php';

function sps_max_forum_connection(array $cfg): string {
    if(!$cfg['accept']||$cfg['token']===''||$cfg['origin']!==cms_delivery_origin()||!class_exists('Module')||!Module::enabled('max'))
        throw new DomainException('MAX forum receiver unavailable.');
    return hash('sha256','max:'.sps_max_forum_id($cfg['bot_id']));
}
function sps_max_forum_current(array $cfg): void {
    $live=sps_bot_max_forum_config();
    if($live!==$cfg||sps_max_forum_connection($live)!==sps_max_forum_connection($cfg)) throw new DomainException('MAX connection changed.');
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'));
    if(!cms_module_runtime_enabled('max',cms_module_raw_registry(),$state,cms_db())) throw new DomainException('MAX disabled.');
}
function sps_max_forum_verify(array $cfg,string $chat,?callable $api=null): void {
    cms_messaging_require_idle_db();$chat=sps_max_forum_id($chat,true);$api??='sps_max_api';$token=$cfg['token'];
    $me=sps_max_forum_checked($api,'GET','/me',null,$token);
    if(($me['is_bot']??null)!==true||sps_max_forum_id($me['user_id']??null)!==$cfg['bot_id']) throw new DomainException('MAX bot identity changed.');
    $group=sps_max_forum_checked($api,'GET','/chats/'.$chat,null,$token);
    $member=sps_max_forum_checked($api,'GET','/chats/'.$chat.'/members/me',null,$token);
    if(!sps_max_forum_group_confirm($group,$member,$chat,$cfg['bot_id'])) throw new DomainException('MAX group or bot membership not verified.');
}
function sps_max_forum_process(array $update,array $cfg,string $provided): void {
    $connection=sps_max_forum_connection($cfg);$event=sps_max_forum_event($update,$cfg['bot_id']);
    if($event===null) return;
    if(!hash_equals($cfg['secret'],$provided)||cms_current_origin()!==$cfg['origin']) throw new DomainException('MAX receiver authorization changed.');
    $now=time();if($event['date']>$now+60) return;
    $db=cms_db();$lock=sps_backup_lock(false);
    try {
        cms_transaction($db,static function(PDO $db)use($cfg,$connection,$event,$now): void {
            sps_max_forum_current($cfg);
            if(!cms_rate_reserve_inside($db,'max-forum',hash('sha256',$connection.':'.$event['actor']),30,60,$now))
                throw new RuntimeException('MAX event rate limited; retry later.');
            if($event['kind']==='reply') cms_discussion_bridge_receive($db,'max',$connection,$event);
            elseif($event['date']>=$now-900) {
                if($event['kind']==='unlink') {
                    $link=cms_discussion_bridge_actor($db,'max',$connection,$event['actor']);
                    if($link&&$event['date']<(int)$link['linked_at']) return;
                }
                cms_discussion_bridge_identity_event($db,'max',$connection,$event,$now);
            }
        });
    } finally {fclose($lock);}
}
function sps_max_forum_next(): ?string {
    $cfg=sps_bot_max_forum_config();
    try {$connection=sps_max_forum_connection($cfg);}catch(DomainException $e){return null;}
    $network=cms_network_snapshot('max');
    $guard=static function()use($cfg,$network): void {sps_max_forum_current($cfg);cms_network_assert($network,'max');};
    return cms_discussion_bridge_deliver_next(cms_db(),'max',$connection,$guard,
        static function(array $job)use($cfg): array {sps_max_forum_verify($cfg,$job['chat']);return sps_max_forum_send_request($job);},
        static fn(array $input)=>sps_max_api('POST',$input['path'],$input['body'],$cfg['token']),
        'sps_max_forum_confirmation');
}
