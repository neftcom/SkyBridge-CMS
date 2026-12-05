<?php
// SPDX-License-Identifier: MIT
// One guest conversation per browser/origin/placement revision. Guests never
// acquire account IDs or the permissions of ordinary chat members.
require_once __DIR__.'/actions.php';
require_once dirname(__DIR__,2).'/system/core/login-policy.php';

function cms_chat_duty_eligible(PDO $db,int $id): bool {
    return cms_login_public_accounts((object)cms_site_config($db))&&!in_array(false,cms_access_allowed_many($db,$id,['module.ai-chat.interact','module.ai-chat.support']),true);
}
function cms_chat_duty_options(PDO $db): array {
    $read=static fn(PDO $db)=>cms_login_public_accounts((object)cms_site_config($db))?
        cms_access_accounts_with($db,['module.ai-chat.interact','module.ai-chat.support']):[];
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_chat_guest_config(array $config): array {
    $mode=$config['guest_mode']??'off';
    if (!in_array($mode,['off','ai','duty'],true)) throw new InvalidArgumentException('Invalid guest mode.');
    $duty=$mode==='duty'?cms_block_bounded_int($config['guest_duty']??null,1,PHP_INT_MAX,0):0;
    if ($mode==='duty'&&(($config['mode']??'all')==='ai'||!cms_chat_duty_eligible(cms_db(),$duty)))
        throw new DomainException('Select a permitted duty account and a user-enabled chat block.');
    return ['guest_mode'=>$mode,'guest_duty'=>$duty];
}
function cms_chat_guest_cookie(bool $issue=false): ?string {
    if (!defined('HTTPS')||!HTTPS) return null;
    $token=$_COOKIE['__Host-cms_chat_guest']??null;
    if (is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)) return $token;
    if (!$issue||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)||headers_sent()) return null;
    $token=bin2hex(random_bytes(32));
    if (!setcookie('__Host-cms_chat_guest',$token,['expires'=>time()+604800,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'])) return null;
    return $_COOKIE['__Host-cms_chat_guest']=$token;
}
function cms_chat_guest_key(string $token,int $block,int $revision,string $origin,string $purpose): string {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)||min($block,$revision)<1||
        !str_starts_with($origin,'https://')||!in_array($purpose,['session','csrf'],true))
        throw new InvalidArgumentException('Invalid guest identity.');
    return hash_hmac('sha256','cms-chat-'.$purpose.':'.$origin.':'.$block.':'.$revision,$token);
}
function cms_chat_guest_binding(array $block,string $token,string $purpose): string {
    return cms_chat_guest_key($token,(int)$block['id'],(int)$block['revision'],cms_current_origin(),$purpose);
}
// Check live module, placement, anonymous page/host visibility and assigned
// duty account. A guest cannot use a restricted page or choose a recipient.
function cms_chat_guest_live(PDO $db,int $id,int $revision,?string $action=null): array {
    if (!defined('HTTPS')||!HTTPS||!cms_ai_module_active('ai-chat')) throw new DomainException('Guest chat unavailable.');
    $b=cms_query($db,"SELECT * FROM core_page_blocks WHERE id=? AND revision=? AND enabled=1 AND module_id='ai-chat'",[$id,$revision])->fetch();
    if (!$b||!cms_module_placement_current($db,$b['page_uid'],'ai-chat',$action)) throw new DomainException('Chat placement changed.');
    $b['config']=json_decode($b['config_json'],true,32,JSON_THROW_ON_ERROR);
    $mode=$b['config']['guest_mode']??'off';
    if (!in_array($mode,['ai','duty'],true)) throw new DomainException('Guest chat unavailable.');
    $slug=cms_page_by_uid($b['page_uid']);$page=$slug===null?null:Page::find($slug,$GLOBALS['Config']??false);
    if (!$page||!$page->visibleTo((object)['authorized'=>false,'id'=>null])) throw new DomainException('Page unavailable.');
    if ($mode==='duty'&&!cms_chat_duty_eligible($db,(int)($b['config']['guest_duty']??0))) throw new DomainException('Duty chat unavailable.');
    $home=$GLOBALS['cms_host']['home_uid']??'';$config=$GLOBALS['Config'];
    $path=sps_site_page_path($slug,$home!==''?(cms_page_by_uid($home,true)??$config->indexPage):$config->indexPage);
    return ['block'=>$b,'path'=>$path,'mode'=>$mode,'duty'=>$mode==='duty'?(int)$b['config']['guest_duty']:null];
}
function cms_chat_guest_thread(PDO $db,array $ctx,string $token,bool $create=false): ?array {
    $b=$ctx['block'];$key=cms_chat_guest_binding($b,$token,'session');$origin=cms_current_origin();$now=time();
    if ($create) {
        cms_chat_write_required($db);
        cms_chat_store_prune_guests_inside($db,$now);
    }
    $r=cms_query($db,"SELECT t.* FROM mod_ai_chat__conversations t JOIN mod_ai_chat__guest_sessions s USING(chat_id)
        WHERE t.domain='guest' AND s.token_hash=? AND t.origin=? AND t.block_id=? AND t.block_revision=? AND t.expires_at>? AND t.mode=? AND t.duty_id IS ?",
        [$key,$origin,(int)$b['id'],(int)$b['revision'],$now,$ctx['mode'],$ctx['duty']])->fetch();
    if ($r||!$create) return $r?:null;
    $id=bin2hex(random_bytes(16));
    cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,block_id,block_revision,origin,mode,duty_id,title,created_at,expires_at) VALUES(?,'guest','guest',?,?,?,?,?,?,?,?)",
        [$id,(int)$b['id'],(int)$b['revision'],$origin,$ctx['mode'],$ctx['duty'],cms_mt('ai-chat','m0047').' · '.substr($id,0,8),$now,$now+604800]);
    cms_query($db,'INSERT INTO mod_ai_chat__guest_sessions(token_hash,chat_id) VALUES(?,?)',[$key,$id]);
    return cms_query($db,"SELECT * FROM mod_ai_chat__conversations WHERE chat_id=? AND domain='guest'",[$id])->fetch();
}
// All rows are restricted by actor, origin, expiry and duty mode in SQL.
// Cache only within the inbox's single snapshot, per exact placement revision.
function cms_chat_duty_placement(PDO $db,array $row,int $actor): bool {
    try {$ctx=cms_chat_guest_live($db,(int)$row['block_id'],(int)$row['block_revision']);}
    catch(DomainException $e) {return false;}
    return $ctx['mode']==='duty'&&$ctx['duty']===$actor;
}
function cms_chat_duty_thread(PDO $db,string $id,int $actor): ?array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_chat_duty_thread($db,$id,$actor));
    if (!cms_chat_duty_eligible($db,$actor)) return null;
    $row=cms_query($db,"SELECT * FROM mod_ai_chat__conversations WHERE chat_id=? AND domain='guest' AND mode='duty' AND duty_id=? AND origin=? AND expires_at>?",
        [cms_chat_id($id),$actor,cms_current_origin(),time()])->fetch();
    return $row&&cms_chat_duty_placement($db,$row,$actor)?array_replace($row,['kind'=>'support','state'=>'active','role'=>'member']):null;
}
function cms_chat_duty_inbox(PDO $db,int $actor,string $mode): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_chat_duty_inbox($db,$actor,$mode));
    if (!in_array($mode,['all','users'],true)||!cms_chat_duty_eligible($db,$actor)) return [];
    $out=[];$placements=[];
    foreach(cms_query($db,"SELECT t.chat_id,t.title,t.block_id,t.block_revision,
        (SELECT count(*) FROM mod_ai_chat__messages m WHERE m.chat_id=t.chat_id AND m.kind='guest' AND m.id>t.read_through) AS unread,
        coalesce((SELECT max(created_at) FROM mod_ai_chat__messages m WHERE m.chat_id=t.chat_id),t.created_at) AS activity
        FROM mod_ai_chat__conversations t WHERE t.domain='guest' AND t.mode='duty' AND t.duty_id=? AND t.origin=? AND t.expires_at>? ORDER BY activity DESC,t.chat_id",
        [$actor,cms_current_origin(),time()]) as $r) {
        $key=$r['block_id'].':'.$r['block_revision'];
        $placements[$key]??=cms_chat_duty_placement($db,$r,$actor);
        if ($placements[$key]) {unset($r['block_id'],$r['block_revision']);$out[]=$r+['kind'=>'support','state'=>'active'];}
    }
    return $out;
}
// Call only after a guest session or assigned duty account was checked.
function cms_chat_guest_history(PDO $db,string $chat,int $page,int $size): array {
    return cms_chat_history_page($db,"SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=? AND domain='guest'",
        "SELECT m.id,m.chat_id,m.kind,m.body,m.locale,m.reply_to,m.created_at,q.body AS quote_body,q.kind AS quote_kind,
        NULL AS author,NULL AS quote_author,NULL AS sender_id,coalesce(j.status,'complete') AS job_status,j.created_at AS job_created
        FROM mod_ai_chat__messages m LEFT JOIN mod_ai_chat__messages q ON q.chat_id=m.chat_id AND q.id=m.reply_to
        LEFT JOIN mod_ai_chat__jobs j ON j.message_id=m.id
        WHERE m.chat_id=? AND m.domain='guest' ORDER BY m.id DESC LIMIT ? OFFSET ?",[$chat],$page,$size,'job_created');
}
function cms_chat_guest_model(PDO $db,array $block,object $page): array {
    if (!$db->inTransaction()) throw new LogicException('Guest render snapshot required.');
    $c=$block['config'];$id=(int)$block['id'];
    $m=['audience'=>'guest','actor'=>0,'title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','j0391'),
        'form'=>['allowed'=>false],'items'=>[],'selected'=>null,'inbox'=>[],'people'=>[],'send'=>false,'ready'=>false,'kinds'=>[],
        'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>'',
        'login'=>cms_login_public_accounts()?cms_local_path('/account.php',cms_locale()):null,'refresh'=>'','previous'=>null,'next'=>null,'number'=>1,'pages'=>1];
    if (($c['guest_mode']??'off')==='off'||!defined('HTTPS')||!HTTPS) return $m;
    // Never use guest mode as fallback for authenticated but unauthorized users.
    if (($GLOBALS['User']->authorized??false)) return $m;
    try {$ctx=cms_chat_guest_live($db,$id,(int)$block['revision']);}
    catch(DomainException $e) {return $m;}
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    $token=cms_chat_guest_cookie(true);if ($token===null) return $m;
    $r=cms_chat_guest_thread($db,$ctx,$token);
    $history=$r?cms_chat_guest_history($db,$r['chat_id'],cms_block_number($id),(int)$c['size']):['items'=>[],'pages'=>1,'number'=>1];
    $ready=$ctx['mode']==='duty'||cms_ai_allowed('ai-chat','guest-chat');
    return array_replace($m,[
        'guest_mode'=>$ctx['mode'],'items'=>$history['items'],'send'=>$ready,'ready'=>$ready,
        'selected'=>['kind'=>$ctx['mode']==='ai'?'ai':'support','state'=>'active','title'=>cms_mt('ai-chat',$ctx['mode']==='ai'?'ai':'duty')],
        'form'=>['allowed'=>true,'id'=>$id,'revision'=>(int)$block['revision'],'csrf'=>cms_chat_guest_binding($block,$token,'csrf'),'lang'=>cms_locale()],
        'request_key'=>bin2hex(random_bytes(16)),'refresh'=>cms_block_url($ctx['path'],$id,1).'#block-'.$id
    ],cms_block_pagination($ctx['path'],$id,$history['number'],$history['pages']));
}
// Idempotent append: the caller holds the writer transaction and has checked
// the conversation's current authorized identity, assignment and expiry.
function cms_chat_guest_message(PDO $db,array $thread,string $kind,array $post,?array $job=null): array {
    [$body,$locale,$nonce,$reply]=cms_chat_request_post($post);
    return cms_chat_store_append_inside($db,true,$thread['chat_id'],$kind,$thread['mode'],0,$body,$locale,$nonce,$reply,$job);
}
function cms_chat_guest_http(array $post,object $user,object $config): never {
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    try {
        if (!HTTPS||!sps_same_origin()||($user->authorized??false)||!cms_ai_module_active('ai-chat')) throw new DomainException('Guest request denied.');
        $id=cms_input_integer($post['block_id']??null,1);$rev=cms_input_integer($post['block_revision']??null,1);
        $token=cms_chat_guest_cookie();
        if ($token===null||!is_string($post['csrf']??null)||!hash_equals(cms_chat_guest_key($token,$id,$rev,cms_current_origin(),'csrf'),$post['csrf']))
            throw new DomainException('Guest request denied.');
        $db=cms_chat_db();
        $action=$post['act']??null;
        if (!in_array($action,['guest_chat_clear','guest_chat_send'],true)) throw new DomainException('Guest action unavailable.');
        $ctx=cms_chat_guest_live($db,$id,$rev,$action);
        $current=static function() use($db,$id,$rev,$action): array {
            if (cms_account_session_actor($db)!==null) throw new DomainException('Guest session changed.');
            return cms_chat_guest_live($db,$id,$rev,$action);
        };
        $rate=hash('sha256',IP);$session=cms_chat_guest_binding($ctx['block'],$token,'session');$c=$ctx['block']['config'];
        if (!cms_rate_reserve('chat-guest-ip',$rate,12,60)||!cms_rate_reserve('chat-guest-browser',$session,12,60)) {
            header('Location: '.cms_block_return($ctx,'limit'),true,303);exit;
        }
        if ($post['act']==='guest_chat_clear') {
            if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirm deletion.');
            cms_transaction($db,static function() use($db,$current,$token) {
                $r=cms_chat_guest_thread($db,$current(),$token);
                if ($r) {
                    cms_chat_store_cancel_pending_inside($db,true,$r['chat_id']);
                    cms_query($db,"DELETE FROM mod_ai_chat__conversations WHERE chat_id=? AND domain='guest'",[$r['chat_id']]);
                }
            });
            header('Location: '.cms_block_return($ctx,'saved'),true,303);exit;
        }
        $ai=$ctx['mode']==='ai';$job=null;
        if ($ai) {
            if (($post['consent']??null)!=='1') throw new InvalidArgumentException('Consent required.');
            if (!cms_ai_allowed('ai-chat','guest-chat')) {header('Location: '.cms_block_return($ctx,'unavailable'),true,303);exit;}
            if (!cms_rate_reserve('chat-guest-ai-ip',$rate,(int)$c['per_minute'],60)||
                !cms_rate_reserve('chat-ai-block',(string)$id,(int)$c['daily_limit'],86400)) {
                header('Location: '.cms_block_return($ctx,'limit'),true,303);exit;
            }
            $lang=cms_language($post['language']??null);
            $job=['stamp'=>cms_ai_permission_stamp('ai-chat','guest-chat'),'prompt'=>sps_ai_prompt('chat',$lang)];
        } elseif (!cms_rate_reserve('chat-guest-duty-block',(string)$id,200,60)) {
            header('Location: '.cms_block_return($ctx,'limit'),true,303);exit;
        }
        [$thread,$r]=cms_transaction($db,static function() use($db,$current,$token,$post,$ai,$job) {
            $ctx=$current();
            if ($ai) cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
            $thread=cms_chat_guest_thread($db,$ctx,$token,true);
            return [$thread,cms_chat_guest_message($db,$thread,'guest',$post,$ai?['prompt_revision'=>$job['prompt']['revision'],'stamp'=>$job['stamp']]:null)];
        });
        $result=match($r['status']){'complete'=>'saved','pending'=>'busy',default=>'error'};
        if ($ai&&$r['new']) {
            try {
                $chat=$thread['chat_id'];$message=(int)$r['id'];
                // Recheck identity before sending data outside the site.
                $live=cms_chat_guest_thread($db,$current(),$token);
                if (!$live||$live['chat_id']!==$chat) throw new DomainException('Guest conversation changed.');
                cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
                $history=cms_query($db,"SELECT CASE WHEN x.kind='guest' THEN 'user' ELSE 'assistant' END AS kind,x.body
                    FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__jobs j ON j.message_id=x.id
                    WHERE x.chat_id=? AND x.domain='guest' AND x.id<? AND (x.kind='assistant' OR (x.kind='guest' AND j.status='complete'))
                    ORDER BY x.id DESC LIMIT ?",
                    [$chat,$message,(int)$c['context_turns']*2]);
                $messages=cms_chat_ai_input('ai',$history,$r['body'],$job['prompt'],65536);$history=null;
                $live=cms_chat_guest_thread($db,$current(),$token);
                if (!$live||$live['chat_id']!==$chat) throw new DomainException('Guest conversation changed.');
                cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
                cms_chat_store_require_pending($db,true,$chat,0,$message,['prompt_revision'=>$job['prompt']['revision'],'stamp'=>$job['stamp']]);
                if (!hash_equals($job['prompt']['revision'],sps_ai_prompt('chat',$r['locale'])['revision']))
                    throw new DomainException('Prompt changed.');
                $answer=cms_chat_reply(cms_ai_model('ai-chat','guest-chat',$messages,$job['stamp']));
                cms_transaction($db,static function() use($db,$current,$token,$chat,$message,$answer,$r,$job) {
                    $live=cms_chat_guest_thread($db,$current(),$token);
                    if (!$live||$live['chat_id']!==$chat) throw new DomainException('Guest conversation changed.');
                    cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
                    if (!hash_equals($job['prompt']['revision'],sps_ai_prompt('chat',$r['locale'])['revision']))
                        throw new DomainException('Prompt changed.');
                    cms_chat_store_finish_inside($db,true,$chat,0,$message,$answer,$r['locale']);
                });$result='saved';
            } catch(Throwable $e) {
                cms_chat_store_fail($db,true,$thread['chat_id'],0,(int)$r['id']);
                error_log('CMS: guest AI reply failed: '.get_class($e));$result='error';
            }
        }
        header('Location: '.cms_block_return($ctx,$result),true,303);exit;
    } catch(InvalidArgumentException $e) {http_response_code(422);exit(cms_t('j0061'));}
    catch(DomainException $e) {http_response_code(403);exit(cms_t('j0397'));}
    catch(Throwable $e) {error_log('CMS: guest chat failed: '.get_class($e));http_response_code(503);exit(cms_t('j0397'));}
}
function cms_chat_duty_action(PDO $db,array $block,object $user,string $action,array $post): array {
    $actor=(int)$user->id;$chat=cms_chat_id($post['chat_id']??null);$id=(int)$block['id'];
    if (!in_array($block['config']['mode']??'all',['all','users'],true)||!cms_block_actor_current($db,$block,$user))
        throw new DomainException('Duty chat unavailable.');
    if (!cms_rate_reserve('chat-duty-user',(string)$actor,120,60)) return ['result'=>'limit','params'=>['ch_'.$id=>$chat]];
    cms_transaction($db,static function() use($db,$actor,$block,$user,$chat,$action,$post) {
        if (!cms_block_actor_current($db,$block,$user)) throw new DomainException('Chat placement changed.');
        $r=cms_chat_duty_thread($db,$chat,$actor)??throw new DomainException('Conversation unavailable.');
        if ($action==='support_read') {
            $through=cms_input_integer($post['through']??null,1);
            cms_chat_store_read_inside($db,true,$chat,$actor,$through);
        } else cms_chat_guest_message($db,$r,'duty',$post);
    });
    return ['result'=>'saved','params'=>['ch_'.$id=>$chat]];
}
