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
    $db=cms_db();
    if(cms_current_origin()!==$cfg['origin']) return true;
    if(!cms_rate_reserve('telegram-forum',hash('sha256',$connection.':'.$event['actor']),30,60)) return true;
    $lock=sps_backup_lock(false);
    try {
        cms_transaction($db,static function(PDO $db)use($cfg,$connection,$event): void {
            sps_tg_forum_current($cfg);
            if($event['kind']==='reply') cms_discussion_bridge_receive($db,'telegram',$connection,$event);
            else cms_discussion_bridge_identity_event($db,'telegram',$connection,$event,time());
        });
    } catch(DomainException|InvalidArgumentException $e) {
        // Permanent validation/ACL denial; no repeated delivery of a denied
        // reply. Unexpected storage errors propagate to the webhook's 503.
        error_log('CMS: Telegram forum event rejected: '.get_class($e));
    } finally {fclose($lock);}
    return true;
}
function sps_tg_forum_next(): ?string {
    $cfg=sps_bot_assistant_config();
    try {$connection=sps_tg_forum_connection($cfg);}catch(DomainException $e){return null;}
    $db=cms_db();$lock=sps_backup_lock(false);
    try {
        $job=cms_transaction($db,static function(PDO $db)use($cfg,$connection): ?array {
            sps_tg_forum_current($cfg);
            // Every poll selects one visible new reply. No old history is
            // sent and no provider I/O occurs inside this writer snapshot.
            foreach(cms_discussion_bridge_records($db,'telegram',$connection,'map') as $map) {
                if($reply=cms_discussion_bridge_candidate($db,'telegram',$connection,$map)) {
                    $job=cms_discussion_bridge_reserve($db,'telegram',$connection,$map,$reply);
                    if($job) return $job;
                }
            }
            return null;
        });
        if(!$job) return null;
        $guard=static function()use($db,$cfg,$connection,$job): void {
            $check=static function(PDO $db)use($cfg,$connection,$job): void {
                sps_tg_forum_current($cfg);
                $map=cms_discussion_bridge_get($db,'telegram',$connection,'map',$job['route']);
                $now=$map?cms_discussion_bridge_projection($db,'telegram',$connection,$map,$job['reply']):null;
                $r=cms_discussion_bridge_get($db,'telegram',$connection,'out',$job['root'].'/'.$job['reply']);
                if(!$now||!$r||$r['kind']!=='pending'||$r['attempt']!==$job['attempt']||!hash_equals($job['proof'],$now['proof']))
                    throw new DomainException('Forum reply, rights or destination changed.');
            };
            if($db->inTransaction()) $check($db);else cms_transaction($db,$check);
        };
        $sending=false;
        try {
            return cms_external_run_reserved($db,'discussion.bridge',$job['scope'],$job['attempt'],null,$guard,
                static function()use($cfg,$job): array {sps_tg_forum_verify($cfg,$job['chat']);return sps_tg_forum_send_params($job);},
                static function(array $params)use($cfg,&$sending): array {$sending=true;return sps_tg_api('sendMessage',$params,$cfg['token']);},
                static function(array $reply)use($db,$connection,$job): string {
                    if(($reply['ok']??null)===false) {cms_discussion_bridge_finish($db,'telegram',$connection,$job,null);return 'changed';}
                    $r=$reply['result']??null;
                    if(($reply['ok']??null)!==true||!is_array($r)||sps_tg_forum_id($r['chat']['id']??null,true)!==$job['chat']||
                        sps_tg_forum_id($r['message_thread_id']??null)!==$job['thread']) throw new RuntimeException('Forum delivery not confirmed.');
                    cms_discussion_bridge_finish($db,'telegram',$connection,$job,sps_tg_forum_id($r['message_id']??null));
                    return 'sent';
                },
                static function()use($db,$connection,$job,&$sending): void {
                    // A failed verification/connection before sendMessage leaves work
                    // queued for a later poll. Once sendMessage was attempted,
                    // an ambiguous response requires explicit owner review.
                    if($sending) return;
                    cms_transaction($db,static function(PDO $db)use($connection,$job): void {
                        if(cms_external_attempt_phase($db,'discussion.bridge',$job['scope'],$job['attempt'])==='claimed')
                            cms_discussion_bridge_release_unsent($db,'telegram',$connection,$job);
                    });
                });
        } catch(Throwable $e) {error_log('CMS: Telegram forum delivery unresolved: '.get_class($e));return 'changed';}
    } finally {fclose($lock);}
}
