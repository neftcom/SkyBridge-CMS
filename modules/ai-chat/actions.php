<?php
require_once __DIR__.'/model.php';
require_once __DIR__.'/search.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
function cms_chat_reply($raw): string {
    $value=sps_ai_result_object($raw,['answer']);return cms_plain_text($value['answer'],65536);
}
function cms_chat_action(array $block,object $user,string $action,array $post): array {
    $db=cms_chat_db();$id=(int)$block['id'];$actor=(int)$user->id;$c=$block['config'];$mode=$c['mode']??'all';
    if (in_array($action,['support_send','support_read'],true)) {
        require_once __DIR__.'/guest.php';
        return cms_chat_duty_action($db,$block,$user,$action,$post);
    }
    if (!in_array($action,['chat_open','chat_invite','chat_accept','chat_decline','chat_leave','chat_claim','chat_remove','chat_block','chat_unblock','chat_read','chat_send','chat_clear','chat_search'],true))
        throw new InvalidArgumentException('Unknown chat action.');
    if (!cms_block_actor_current($db,$block,$user)) return ['result'=>'unavailable'];
    if (!cms_rate_reserve(in_array($action,['chat_open','chat_invite'],true)?'chat-invite':'chat-action',(string)$actor,in_array($action,['chat_open','chat_invite'],true)?10:120,60)) return ['result'=>'limit'];
    $current=static function() use($db,$block,$user): void {
        if (!cms_ai_module_active('ai-chat')||!cms_block_actor_current($db,$block,$user)) throw new DomainException('Chat placement changed.');
    };
    if (in_array($action,['chat_block','chat_unblock'],true)) {
        cms_transaction($db,static function() use($db,$current,$actor,$post,$action) {
            $current();cms_chat_set_block($db,$actor,$post['peer']??null,$action==='chat_block');
        });
        return ['result'=>'saved'];
    }
    if ($action==='chat_open') {
        $kind=cms_chat_kind($post['kind']??null);
        if (!cms_chat_mode_allowed($mode,$kind)) throw new DomainException('Chat kind unavailable.');
        $chat=cms_transaction($db,static function() use($db,$current,$actor,$kind,$post) {
            $current();return cms_chat_open($db,$actor,$kind,$post['title']??'',$post['peer']??'');
        });
        return ['result'=>'saved','params'=>['ch_'.$id=>$chat]];
    }
    $chat=cms_chat_id($post['chat_id']??null);$m=cms_chat_require_member($db,$chat,$actor,false);
    if (!cms_chat_mode_allowed($mode,$m['kind'])) throw new DomainException('Conversation unavailable.');
    $params=['ch_'.$id=>$chat];
    if ($action==='chat_search') {
        $size=cms_block_bounded_int($c['size']??null,1,200,20);
        $search=cms_transaction($db,static function() use($db,$current,$chat,$actor,$post,$size) {
            $current();
            return cms_chat_search($db,$chat,$actor,$post['search_term']??null,
                cms_block_int($post['search_page']??'1',1),$size);
        });
        return ['result'=>'saved','params'=>$params,'view'=>'chat-search','search'=>$search,'chat'=>$chat];
    }
    if ($action!=='chat_send') {
        cms_transaction($db,static function() use($db,$current,$chat,$actor,$action,$post) {
            $current();
            if ($action==='chat_invite') cms_chat_invite($db,$chat,$actor,$post['peer']??null);
            elseif ($action==='chat_remove') cms_chat_remove_member($db,$chat,$actor,$post['peer']??null);
            elseif ($action==='chat_read') cms_chat_read($db,$chat,$actor,cms_block_int($post['through']??null,1));
            elseif ($action==='chat_clear') {
                if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirm deletion.');
                cms_chat_clear($db,$chat,$actor);
            } else cms_chat_membership($db,$chat,$actor,substr($action,5));
        });
        return ['result'=>'saved','params'=>in_array($action,['chat_leave','chat_decline','chat_clear'],true)?[]:$params];
    }
    $ask=$m['kind']==='ai'||($m['kind']==='mixed'&&($post['ask_ai']??null)==='1');
    if ($ask&&($post['consent']??null)!=='1') throw new InvalidArgumentException('Consent required.');
    $body=cms_plain_text($post['question']??null,PHP_INT_MAX);$locale=cms_language($post['language']??null);
    $nonce=$post['request_key']??null;if (!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new InvalidArgumentException('Invalid request ID.');
    $reply=($post['reply_to']??'')===''?null:cms_block_int($post['reply_to'],1);
    $lock=null;$job=null;$prompt=null;$contracts=[];$task=$m['kind']==='ai'?'private-chat':'mixed-chat';
    $delegated=$post['ai_read_scope']??[];
    if (!is_array($delegated)||($delegated&&$task!=='private-chat')) throw new InvalidArgumentException('Invalid AI read scope.');
    try {
        if ($ask) {
            if (strlen($body)>65536) throw new InvalidArgumentException('Message exceeds AI context budget.');
            if (!cms_ai_allowed('ai-chat',$task)) return ['result'=>'unavailable','params'=>$params];
            $dir=sps_private_area('chat-locks');
            try {$lock=sps_storage_lock($dir.'/'.hash('sha256',(string)$actor).'.lock',true,false,true);}
            catch(RuntimeException $e) {return ['result'=>'busy','params'=>$params];}
            if (!cms_rate_reserve('chat-ai-user',(string)$actor,(int)$c['per_minute'],60)||
                !cms_rate_reserve('chat-ai-block',(string)$id,(int)$c['daily_limit'],86400)) return ['result'=>'limit','params'=>$params];
            $prompt=sps_ai_prompt('chat',$locale);
            $job=['prompt_revision'=>$prompt['revision'],'stamp'=>cms_ai_permission_stamp('ai-chat',$task)];
            if ($task==='private-chat') {
                require_once dirname(__DIR__,2).'/system/ai/core-api.php';
                $contracts=cms_ai_core_tools('ai-chat','private-chat',$job['stamp'],$delegated);
            }
        }
        $r=cms_transaction($db,static function() use($db,$current,$chat,$actor,$body,$locale,$nonce,$reply,$job,$task) {
            $current();if ($job!==null) cms_ai_assert_stamp('ai-chat',$task,$job['stamp']);
            cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE chat_id=? AND actor_id=? AND status='pending' AND created_at<?",[time(),$chat,$actor,time()-180]);
            $r=cms_chat_message($db,$chat,$actor,$body,$locale,$nonce,$reply,$job);
            if ($job!==null) $r['members']=cms_chat_member_stamp($db,$chat);
            return $r;
        });
        if (!$r['new']||!$ask) return ['result'=>match($r['status']){'complete'=>'saved','pending'=>'busy',default=>'error'},'params'=>$params];
        try {
            $history=$m['kind']==='ai'?cms_chat_ai_history($db,$chat,$actor,$r['id'],(int)$c['context_turns']):[];
            $messages=cms_chat_ai_input($m['kind'],$history,$body,$prompt,65536);unset($history);
            $members=$r['members'];
            $current();cms_chat_require_member($db,$chat,$actor);cms_ai_assert_stamp('ai-chat',$task,$job['stamp']);
            if (!hash_equals($members,cms_chat_member_stamp($db,$chat))) throw new DomainException('Chat membership changed.');
            // The private conversation is the first consumer of the common
            // tool protocol. Mixed chats retain explicit-message-only scope.
            if ($task==='private-chat') {
                require_once dirname(__DIR__,2).'/system/ai/core-api.php';
                $guard=static function() use($db,$current,$chat,$actor,$members,$job,$locale,$prompt): void {
                    $current();cms_chat_require_member($db,$chat,$actor);cms_ai_assert_stamp('ai-chat','private-chat',$job['stamp']);
                    require_once dirname(__DIR__,2).'/system/core/content-access.php';
                    if (cms_content_access_session_actor($db)!==$actor) throw new DomainException('AI session changed.');
                    if (!hash_equals($members,cms_chat_member_stamp($db,$chat))||
                        !hash_equals($prompt['revision'],sps_ai_prompt('chat',$locale)['revision']))
                        throw new DomainException('Conversation context changed.');
                };
                $stamp=$job['stamp'];$origin=cms_current_origin();
                $raw=cms_ai_core_dialogue($messages,$contracts,
                    static fn(array $input)=>cms_ai_model('ai-chat','private-chat',$input,$stamp),
                    static fn(array $requests)=>cms_ai_core_read('ai-chat','private-chat',$stamp,$origin,$requests,$guard,$actor,$delegated),$guard);
            } else $raw=cms_ai_model('ai-chat','mixed-chat',$messages,$job['stamp']);
            $answer=cms_chat_reply($raw);
            cms_transaction($db,static function() use($db,$current,$task,$job,$chat,$actor,$r,$answer,$locale,$prompt,$members) {
                $current();cms_ai_assert_stamp('ai-chat',$task,$job['stamp']);
                require_once dirname(__DIR__,2).'/system/core/content-access.php';
                if (cms_content_access_session_actor($db)!==$actor) throw new DomainException('AI session changed.');
                if (!hash_equals($members,cms_chat_member_stamp($db,$chat))) throw new DomainException('Chat membership changed.');
                if (!hash_equals($prompt['revision'],sps_ai_prompt('chat',$locale)['revision'])) throw new DomainException('Prompt changed.');
                cms_chat_finish($db,$chat,$actor,$r['id'],$answer,$locale);
            });
            return ['result'=>'saved','params'=>$params];
        } catch(Throwable $e) {
            cms_query($db,"UPDATE mod_ai_chat__jobs SET status='error',finished_at=? WHERE message_id=? AND chat_id=? AND actor_id=? AND status='pending'",[time(),$r['id'],$chat,$actor]);
            error_log('CMS: AI conversation failed: '.get_class($e));return ['result'=>'error','params'=>$params];
        }
    } finally {if (is_resource($lock)) fclose($lock);}
}
