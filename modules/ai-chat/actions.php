<?php
require_once __DIR__.'/model.php';
require_once __DIR__.'/search.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
function cms_chat_reply($raw): string {
    $value=sps_ai_result_object($raw,['answer']);return cms_plain_text($value['answer'],65536);
}
// The optional receipt is supplied by the human in this POST, not by the model.
// No implicit permission from a previous message, even in the same chat.
function cms_chat_calculation_selection(array $post,array $delegated,string $task): ?array {
    $raw=$post['ai_calculation_ref']??'';
    if(!is_string($raw)||strlen($raw)>2048) throw new InvalidArgumentException('Invalid calculation evidence reference.');
    $enabled=in_array('calculation.evidence',$delegated,true);
    if(trim($raw)===''&&!$enabled) return null;
    if(!$enabled||$task!=='private-chat'||trim($raw)==='')
        throw new InvalidArgumentException('Explicit calculation result selection required.');
    $in=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($in)||array_is_list($in)) throw new InvalidArgumentException('Invalid calculation evidence reference.');
    require_once dirname(__DIR__,2).'/system/core/api.php';
    return cms_calculation_evidence_ref($in);
}
function cms_chat_evidence_selection(array $post,array $delegated,string $task,?PDO $db=null,?int $actor=null): ?array {
    $raw=$post['ai_evidence_ref']??'';
    if(!is_string($raw)||strlen($raw)>2048) throw new InvalidArgumentException('Invalid selected evidence reference.');
    $enabled=in_array('evidence.read',$delegated,true);
    $jobs=$post['ai_scheduler_refs']??[];$edges=$post['ai_scheduler_edges']??'';
    if(!is_array($jobs)||!is_string($edges)) throw new InvalidArgumentException('Invalid task selection.');
    $spatial=$post['ai_spatial_ref']??'';$spatialRows=$post['ai_spatial_rows']??'';
    if(!is_string($spatial)||!is_string($spatialRows)) throw new InvalidArgumentException('Invalid spatial selection.');
    if(trim($spatial)!==''||trim($spatialRows)!=='') {
        if(!$enabled||$task!=='private-chat'||trim($raw)!==''||$jobs||trim($edges)!==''||
            trim($spatial)===''||$db===null||$actor===null)
            throw new InvalidArgumentException('Explicit exclusive spatial selection required.');
        require_once dirname(__DIR__,2).'/system/core/api.php';
        require_once dirname(__DIR__,2).'/system/core/spatial-evidence.php';
        return cms_transaction($db,static fn(PDO $db)=>cms_spatial_preview_select($db,$actor,$spatial,$spatialRows));
    }
    if($jobs||trim($edges)!=='') {
        if(!$enabled||$task!=='private-chat'||trim($raw)!==''||$db===null||$actor===null)
            throw new InvalidArgumentException('Explicit exclusive task selection required.');
        require_once dirname(__DIR__,2).'/system/core/api.php';
        require_once dirname(__DIR__,2).'/system/core/module-evidence.php';
        require_once dirname(__DIR__,2).'/system/core/scheduler-analysis.php';
        return cms_transaction($db,static fn(PDO $db)=>cms_scheduler_analysis_merge($db,$actor,$jobs,$edges));
    }
    if(trim($raw)===''&&!$enabled) return null;
    if(!$enabled||$task!=='private-chat'||trim($raw)==='')
        throw new InvalidArgumentException('Explicit selected evidence selection required.');
    $in=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($in)||array_is_list($in)) throw new InvalidArgumentException('Invalid selected evidence reference.');
    require_once dirname(__DIR__,2).'/system/core/api.php';
    return cms_selected_evidence_ref($in);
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
                cms_input_integer($post['search_page']??'1',1),$size);
        });
        return ['result'=>'saved','params'=>$params,'view'=>'chat-search','search'=>$search,'chat'=>$chat];
    }
    if ($action!=='chat_send') {
        cms_transaction($db,static function() use($db,$current,$chat,$actor,$action,$post) {
            $current();
            if ($action==='chat_invite') cms_chat_invite($db,$chat,$actor,$post['peer']??null);
            elseif ($action==='chat_remove') cms_chat_remove_member($db,$chat,$actor,$post['peer']??null);
            elseif ($action==='chat_read') cms_chat_read($db,$chat,$actor,cms_input_integer($post['through']??null,1));
            elseif ($action==='chat_clear') {
                if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirm deletion.');
                cms_chat_clear($db,$chat,$actor);
            } else cms_chat_membership($db,$chat,$actor,substr($action,5));
        });
        return ['result'=>'saved','params'=>in_array($action,['chat_leave','chat_decline','chat_clear'],true)?[]:$params];
    }
    $ask=$m['kind']==='ai'||($m['kind']==='mixed'&&($post['ask_ai']??null)==='1');
    if ($ask&&($post['consent']??null)!=='1') throw new InvalidArgumentException('Consent required.');
    [$body,$locale,$nonce,$reply]=cms_chat_request_post($post);
    $lock=null;$job=null;$prompt=null;$contracts=[];$task=$m['kind']==='ai'?'private-chat':'mixed-chat';
    $delegated=$post['ai_read_scope']??[];
    if (!is_array($delegated)||($delegated&&$task!=='private-chat')) throw new InvalidArgumentException('Invalid AI read scope.');
    $selectedCalculation=cms_chat_calculation_selection($post,$delegated,$task);
    $selectedEvidence=cms_chat_evidence_selection($post,$delegated,$task,$db,$actor);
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
                $contracts=cms_ai_core_tools('ai-chat','private-chat',$job['stamp'],$delegated,$selectedCalculation,$selectedEvidence);
            }
        }
        $r=cms_transaction($db,static function() use($db,$current,$chat,$actor,$body,$locale,$nonce,$reply,$job,$task) {
            $current();if ($job!==null) cms_ai_assert_stamp('ai-chat',$task,$job['stamp']);
            $r=cms_chat_message($db,$chat,$actor,$body,$locale,$nonce,$reply,$job);
            if ($job!==null) $r['members']=cms_chat_member_stamp($db,$chat);
            return $r;
        });
        if (!$r['new']||!$ask) return cms_chat_message_receipt($r,$params);
        try {
            $members=$r['members'];$message=(int)$r['id'];
            // Both private and mixed calls reauthorize the current session,
            // participant set, prompt and exact reserved request before I/O
            // and before the transactional result. The private tool loop
            // invokes the same guard before each subsequent external call.
            $guard=static function() use($db,$current,$chat,$actor,$members,$job,$locale,$prompt,$task,$message): void {
                $current();cms_chat_require_member($db,$chat,$actor);cms_ai_assert_stamp('ai-chat',$task,$job['stamp']);
                require_once dirname(__DIR__,2).'/system/core/content-access.php';
                if (cms_account_session_actor($db)!==$actor) throw new DomainException('AI session changed.');
                cms_chat_store_require_pending($db,false,$chat,$actor,$message,$job);
                if (!hash_equals($members,cms_chat_member_stamp($db,$chat))||
                    !hash_equals($prompt['revision'],sps_ai_prompt('chat',$locale)['revision']))
                    throw new DomainException('Conversation context changed.');
            };
            cms_external_run_reserved($db,'ai-chat.member',$chat,$message,$actor,$guard,
                static function() use($db,$m,$chat,$actor,$message,$c,$body,$prompt): array {
                    $history=$m['kind']==='ai'?cms_chat_ai_history($db,$chat,$actor,$message,(int)$c['context_turns']):[];
                    return cms_chat_ai_input($m['kind'],$history,$body,$prompt,65536);
                },
                static function(array $messages) use($task,$job,$contracts,$guard,$actor,$delegated,$selectedCalculation,$selectedEvidence): array {
                    $blocks=[];
                    if ($task==='private-chat') {
                        require_once dirname(__DIR__,2).'/system/ai/core-api.php';
                        $stamp=$job['stamp'];$origin=cms_current_origin();
                        $raw=cms_ai_core_dialogue($messages,$contracts,
                            static fn(array $input)=>cms_ai_model('ai-chat','private-chat',$input,$stamp),
                            static function(array $requests)use($stamp,$origin,$guard,$actor,$delegated,$selectedCalculation,$selectedEvidence,&$blocks): array {
                                $result=cms_ai_core_read('ai-chat','private-chat',$stamp,$origin,$requests,$guard,$actor,$delegated,$selectedCalculation,$selectedEvidence);
                                $blocks=cms_conversation_blocks_from_reads($requests,$result['results'],$origin,$delegated);
                                return $result;
                            },$guard,$selectedCalculation,$selectedEvidence);
                    } else $raw=cms_ai_model('ai-chat','mixed-chat',$messages,$job['stamp']);
                    return ['answer'=>cms_chat_reply($raw),'blocks'=>$blocks];
                },
                static fn(array $answer)=>cms_chat_finish($db,$chat,$actor,$message,$answer['answer'],$locale,$answer['blocks']),
                static fn()=>cms_chat_store_fail($db,false,$chat,$actor,$message));
            return cms_chat_message_receipt($r,$params,'saved');
        } catch(Throwable $e) {
            error_log('CMS: AI conversation failed: '.get_class($e));return cms_chat_message_receipt($r,$params,'error');
        }
    } finally {if (is_resource($lock)) fclose($lock);}
}
