<?php
require_once __DIR__.'/forum-format.php';
require_once dirname(__DIR__,2).'/system/messaging/service.php';

function sps_max_forum_stamp(array $cfg): string {
    return cms_discussion_bridge_digest([$cfg['accept'],$cfg['origin'],$cfg['bot_id'],$cfg['token_sha256'],$cfg['secret'],hash('sha256',$cfg['token'])]);
}
function sps_max_forum_endpoint(string $origin): string {
    $origin=sps_bot_origin($origin);
    if(parse_url($origin,PHP_URL_PORT)!==null) throw new DomainException('MAX requires HTTPS port 443.');
    return $origin.'/modules/max/forum-hook.php';
}
function sps_max_forum_checked(callable $api,string $method,string $path,$body,string $token): array {
    $r=$api($method,$path,$body,$token);
    if(($r['ok']??null)!==true||!is_array($r['result']??null)) throw new RuntimeException('MAX operation not confirmed.');
    return $r['result'];
}
function sps_max_forum_control(string $action,string $expected,?callable $api=null): array {
    if(!in_array($action,['status','connect','disconnect','disable-local'],true)) throw new InvalidArgumentException('Unknown MAX receiver action.');
    $api??='sps_max_api';cms_messaging_require_idle_db();
    return sps_bot_lock(static function(array $state,callable $save)use($action,$expected,$api): array {
        $old=sps_bot_max_forum_config($state);
        if(!hash_equals(sps_max_forum_stamp($old),$expected)) throw new DomainException('MAX receiver settings changed.');
        $token=$old['token'];$cfg=$old;unset($cfg['token']);
        $write=static function(array $cfg)use($state,$save,$token): void {
            sps_bot_max_forum_validate($cfg);
            $state['max']=array_replace($state['max']??[],['token'=>$token,'forum'=>$cfg]);$save($state);
        };
        if($action==='disable-local') {
            $cfg['accept']=false;$cfg['secret']='';$write($cfg);
            return ['registered'=>null,'other'=>null,'different'=>null];
        }
        if($token==='') throw new DomainException('MAX token unavailable.');
        $bound=$old['bot_id']!=='';
        if($action!=='status'&&$bound&&!hash_equals($old['token_sha256'],hash('sha256',$token)))
            throw new DomainException('Restore the original MAX credential to reconcile its subscription.');
        $origin=$action==='connect'?sps_bot_default_origin():($old['origin']?:sps_bot_default_origin());
        $endpoint=sps_max_forum_endpoint($origin);
        $me=sps_max_forum_checked($api,'GET','/me',null,$token);
        if(($me['is_bot']??null)!==true) throw new DomainException('MAX bot identity not verified.');
        $bot=sps_max_forum_id($me['user_id']??null);
        $status=sps_max_forum_subscription_model(sps_max_forum_checked($api,'GET','/subscriptions',null,$token),$endpoint);
        $owned=$old['origin']===$origin&&$old['bot_id']===$bot&&hash_equals($old['token_sha256'],hash('sha256',$token));
        if($action==='status') {
            if(($bound&&!$owned)||($status['registered']&&!$owned)) return ['registered'=>null,'other'=>true,'different'=>$status['different']];
            return $status;
        }
        // Never lose the last known binding by changing site origin or bot,
        // even after an emergency local disable or uncertain remote delete.
        if($bound&&!$owned) throw new DomainException('Reconcile the previous MAX subscription first.');

        if($status['registered']&&(!$owned||$status['different']))
            throw new DomainException('Existing MAX subscription is not owned by this receiver.');
        if($action==='connect') {
            if($status['other']||$status['different']||($old['accept']&&($old['origin']!==$origin||$old['bot_id']!==$bot)))
                throw new DomainException('Existing MAX subscription differs; no automatic replacement.');
            $cfg=['accept'=>true,'origin'=>$origin,'secret'=>$old['accept']?$old['secret']:bin2hex(random_bytes(32)),
                'bot_id'=>$bot,'token_sha256'=>hash('sha256',$token)];
            // Publish local receiver first. If the POST outcome is ambiguous,
            // keep it and require explicit owner review; no automatic replay.
            $write($cfg);
            $r=sps_max_forum_checked($api,'POST','/subscriptions',['url'=>$endpoint,'secret'=>$cfg['secret'],'update_types'=>['message_created']],$token);
            if(($r['success']??null)!==true) throw new RuntimeException('MAX subscription not confirmed.');
        } else {
            // Disable local writes before removing only our exact endpoint.
            $cfg['accept']=false;$cfg['secret']='';$write($cfg);
            if($status['registered']) {
                $r=sps_max_forum_checked($api,'DELETE','/subscriptions?url='.rawurlencode($endpoint),null,$token);
                if(($r['success']??null)!==true) throw new RuntimeException('MAX unsubscribe not confirmed.');
            }
        }
        $status=sps_max_forum_subscription_model(sps_max_forum_checked($api,'GET','/subscriptions',null,$token),$endpoint);
        if(($action==='connect'&&(!$status['registered']||$status['other']||$status['different']))||
            ($action==='disconnect'&&$status['registered'])) throw new RuntimeException('MAX subscription state not confirmed.');
        if($action==='disconnect') {
            // Only a successful remote read confirming absence releases the
            // credential/origin fence. Failed or ambiguous deletes retain it.
            $write(['accept'=>false,'origin'=>'','secret'=>'','bot_id'=>'','token_sha256'=>'']);
        }
        return $status;
    });
}
