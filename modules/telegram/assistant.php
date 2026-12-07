<?php
require_once dirname(__DIR__,2).'/system/messaging/telegram.php';
require_once __DIR__.'/assistant-state.php';
require_once __DIR__.'/assistant-answer.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';

function sps_assistant_help(string $origin,?string $language=null): string {
    $lang=sps_assistant_locale($language);
    $lines=array_map(static fn($key)=>sps_assistant_text($key,$lang),
        ['welcome','ask','help_search','help_ai','help_stop','help_contact','disclaimer']);
    return implode("\n",$lines)."\n".$origin;
}
function sps_assistant_contact(array $message,string $origin,string $receipt): string {
    $lang=sps_assistant_locale($message['language']??null);
    $t=static fn($key)=>sps_assistant_text($key,$lang);
    $text=trim($message['query']);
    if ($text==='' || !preg_match('/^.{1,1800}$/usD',$text)) return $t('contact_usage');
    if ($message['username']==='' && !sps_assistant_private_text($text)) return $t('contact_required');
    require_once dirname(__DIR__,2).'/system/core/contact-intake.php';
    $email='';
    if (preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu',$text,$m) && filter_var($m[0],FILTER_VALIDATE_EMAIL)) $email=$m[0];
    $body=$t('contact_heading')."\n".($message['username']!==''?'Telegram: @'.$message['username']."\n":'')."\n".$text;
    $id=substr(hash('sha256','telegram-assistant:'.$receipt),0,32);
    return match(cms_intake_submit($id,$body,$email)) {
        'delivered'=>$t('contact_delivered'),
        'queued'=>$t('contact_queued'),
        default=>$t('contact_unavailable')." ".$origin
    };
}
function sps_assistant_answer(array $message,array $claim,array $cfg,?callable $items=null,?callable $model=null,?callable $contact=null): string {
    $origin=$cfg['origin'];$mode=$claim['mode'];$question=$message['query'];
    $lang=sps_assistant_locale($message['language']??null);$message['language']=$lang;
    $t=static fn($key)=>sps_assistant_text($key,$lang);
    if (in_array($mode,['start','help'],true)) return sps_assistant_help($origin,$lang);
    if ($mode==='ai') return $t($cfg['ai']?'ai_on':'ai_off').' '.$t('consent');
    if ($mode==='stop') return $t('stop');
    if ($mode==='contact-quota') return $t('contact_quota').' '.$origin;
    if ($mode==='contact') return ($contact ?? 'sps_assistant_contact')($message,$origin,$claim['receipt']);
    if ($question==='' || !preg_match('/^.{1,1200}$/usD',$question)) return $t('invalid_query');
    if (sps_assistant_private_text($question)) return $t('private_query');
    $results=$items===null?cms_core_api_call('search.evidence',['question'=>$question],CmsCoreApiContext::anonymous($origin))['sources']
        :cms_search_evidence_rank($items(),$question,$origin);
    if (!$results) return $t('no_results').' '.$origin;
    if ($mode==='question') {
        try {
            if ($model===null) {
                require_once dirname(__DIR__,2).'/system/ai/client.php';
                $model=static fn(array $messages)=>cms_ai_model('telegram','assistant',$messages);
            }
            $answer=sps_assistant_ai_answer($question,$results,$model,$lang);
            if ($answer!==null) return $answer['answer'].sps_assistant_links($results,$answer['sources'],$lang)."\n\n".$t('ai_disclaimer');
        } catch(Throwable $e) {} // Never expose provider errors or credentials to a visitor.
    }
    $prefix=$t($mode==='quota'?'ai_quota':($mode==='question'?'ai_fallback':'search_results'));
    return $prefix.sps_assistant_links($results,[],$lang);
}
// One claimed attempt owns answer generation and delivery. Optional
// callbacks are trusted fixture adapters, never supplied by HTTP input.
function sps_assistant_run_reserved(array $message,array $claim,array $cfg,?callable $answer=null,?callable $send=null): void {
    $db=cms_db();$id=$claim['receipt'];$attempt=$claim['attempt'];
    $lang=sps_assistant_locale($message['language']??null);
    $current=static function() use($cfg): array {
        $live=sps_bot_assistant_config();
        if (!$live['accept']||$live['token']===''||!hash_equals($live['secret'],$cfg['secret'])||
            !hash_equals($live['token'],$cfg['token'])||$live['origin']!==$cfg['origin'])
            throw new DomainException('Assistant configuration changed.');
        return $live;
    };
    $guard=static function() use($db,$current,$id,$attempt): void {
        $current();sps_assistant_require_pending($db,$id,$attempt);
    };
    $sending=false;
    cms_external_run_reserved($db,'telegram.assistant',$id,$attempt,null,$guard,static fn()=>null,
        static function() use($message,$claim,$current,$guard,$answer,$send,&$sending,$lang) {
            $live=$current();
            if ($claim['mode']==='question'&&(!$live['ai']||!cms_ai_allowed('telegram','assistant')||!sps_assistant_consent_current($message,$live)))
                $claim['mode']='search';
            $aiStamp=null;
            $model=static function(array $messages) use($message,$current,$guard,&$aiStamp) {
                $guard();$fresh=$current();
                if (!$fresh['ai']||!sps_assistant_consent_current($message,$fresh))
                    throw new DomainException('Assistant AI consent revoked.');
                $aiStamp=cms_ai_permission_stamp('telegram','assistant');
                return cms_ai_model('telegram','assistant',$messages,$aiStamp,static function()use($message,$current,$guard,$aiStamp): void {
                    $guard();$fresh=$current();cms_ai_assert_stamp('telegram','assistant',$aiStamp);
                    if(!$fresh['ai']||!sps_assistant_consent_current($message,$fresh)) throw new DomainException('Assistant AI consent revoked.');
                });
            };
            try {$text=$answer===null?sps_assistant_answer($message,$claim,$live,null,$model):$answer($message,$claim,$live,$model);}
            catch(Throwable $e) {$text=sps_assistant_text('error',$lang).' '.$live['origin'];}
            $guard();$live=$current();
            if ($claim['mode']==='question'&&(!$live['ai']||!sps_assistant_consent_current($message,$live)))
                $text=sps_assistant_text('revoked',$lang);
            if ($aiStamp!==null) try {cms_ai_assert_stamp('telegram','assistant',$aiStamp);}
                catch(Throwable $e) {$text=sps_assistant_text('ai_unavailable',$lang);}
            if (!function_exists('mb_substr')) throw new RuntimeException('Для ответа требуется PHP mbstring.');
            $text=mb_substr($text,0,4000,'UTF-8');
            $sending=true;
            $send??=static fn(array $params,string $token)=>sps_tg_api('sendMessage',$params,$token);
            return $send(['chat_id'=>$message['chat'],'text'=>$text,'link_preview_options'=>['is_disabled'=>true]],$live['token']);
        },
        static function($response) use($id,$attempt): void {
            // A malformed/ambiguous response retains pending and cannot replay.
            if (!is_array($response)||!is_bool($response['ok']??null)||
                ($response['ok']&&empty($response['result']['message_id'])))
                throw new RuntimeException('Telegram delivery not confirmed.');
            if (!sps_assistant_finish($id,$attempt,$response['ok']?'sent':'failed'))
                throw new DomainException('Assistant attempt changed.');
        },
        static function() use($id,$attempt,&$sending): void {
            if (!$sending) sps_assistant_finish($id,$attempt,'cancelled');
            // A sendMessage that may have reached Telegram remains pending.
        });
}
function sps_assistant_process(array $update,array $cfg): void {
    $message=sps_assistant_message($update);
    if ($message===null) return;
    $claim=sps_assistant_claim($message,$cfg);
    if ($claim['mode']==='ignore') return;
    try {sps_assistant_run_reserved($message,$claim,$cfg);}
    catch(Throwable $e) {error_log('SPS: Telegram assistant delivery not confirmed');}
}
