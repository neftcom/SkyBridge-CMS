<?php
// SPDX-License-Identifier: MIT
// One guest conversation per browser/origin/placement revision. Guests never
// acquire account IDs or the permissions of ordinary chat members.
require_once __DIR__.'/actions.php';
require_once dirname(__DIR__,2).'/system/core/login-policy.php';

function cms_chat_duty_eligible(PDO $db,int $id): bool {
    return cms_login_public_accounts((object)cms_site_config($db))&&cms_chat_eligible($db,$id)&&
        cms_access_allowed($db,$id,'module.ai-chat.support');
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
        cms_query($db,'DELETE FROM mod_ai_chat__guest_threads WHERE expires_at<=?',[$now]);
    }
    $r=cms_query($db,'SELECT t.* FROM mod_ai_chat__guest_threads t JOIN mod_ai_chat__guest_sessions s USING(chat_id)
        WHERE s.token_hash=? AND t.origin=? AND t.block_id=? AND t.block_revision=? AND t.expires_at>? AND t.mode=? AND t.duty_id IS ?',
        [$key,$origin,(int)$b['id'],(int)$b['revision'],$now,$ctx['mode'],$ctx['duty']])->fetch();
    if ($r||!$create) return $r?:null;
    $id=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO mod_ai_chat__guest_threads(chat_id,block_id,block_revision,origin,mode,duty_id,title,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?)',
        [$id,(int)$b['id'],(int)$b['revision'],$origin,$ctx['mode'],$ctx['duty'],cms_mt('ai-chat','m0047').' · '.substr($id,0,8),$now,$now+604800]);
    cms_query($db,'INSERT INTO mod_ai_chat__guest_sessions VALUES(?,?)',[$key,$id]);
    return cms_query($db,'SELECT * FROM mod_ai_chat__guest_threads WHERE chat_id=?',[$id])->fetch();
}
function cms_chat_duty_thread(PDO $db,string $id,int $actor): ?array {
    if (!cms_chat_duty_eligible($db,$actor)) return null;
    $row=cms_query($db,"SELECT * FROM mod_ai_chat__guest_threads WHERE chat_id=? AND mode='duty' AND duty_id=? AND origin=? AND expires_at>?",
        [cms_chat_id($id),$actor,cms_current_origin(),time()])->fetch();
    if (!$row) return null;
    try {$ctx=cms_chat_guest_live($db,(int)$row['block_id'],(int)$row['block_revision']);}
    catch(DomainException $e) {return null;}
    return $ctx['mode']==='duty'&&$ctx['duty']===$actor?$row+['kind'=>'support','state'=>'active','role'=>'member']:null;
}
function cms_chat_duty_inbox(PDO $db,int $actor,string $mode): array {
    if (!in_array($mode,['all','users'],true)||!cms_chat_duty_eligible($db,$actor)) return [];
    $out=[];
    foreach(cms_query($db,"SELECT t.chat_id,t.title,
        (SELECT count(*) FROM mod_ai_chat__guest_messages m WHERE m.chat_id=t.chat_id AND m.kind='guest' AND m.id>t.read_through) AS unread,
        coalesce((SELECT max(created_at) FROM mod_ai_chat__guest_messages m WHERE m.chat_id=t.chat_id),t.created_at) AS activity
        FROM mod_ai_chat__guest_threads t WHERE t.mode='duty' AND t.duty_id=? AND t.origin=? AND t.expires_at>? ORDER BY activity DESC,t.chat_id",
        [$actor,cms_current_origin(),time()]) as $r)
        if (cms_chat_duty_thread($db,$r['chat_id'],$actor)) $out[]=$r+['kind'=>'support','state'=>'active'];
    return $out;
}
// Call only after a guest session or assigned duty account was checked.
function cms_chat_guest_history(PDO $db,string $chat,int $page,int $size): array {
    $count=(int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__guest_messages WHERE chat_id=?',[$chat])->fetchColumn();
    $pages=max(1,(int)ceil($count/$size));$page=min(max(1,$page),$pages);
    $rows=cms_query($db,"SELECT m.*,q.body AS quote_body,q.kind AS quote_kind,
        NULL AS author,NULL AS quote_author,NULL AS sender_id,m.status AS job_status
        FROM mod_ai_chat__guest_messages m LEFT JOIN mod_ai_chat__guest_messages q ON q.chat_id=m.chat_id AND q.id=m.reply_to
        WHERE m.chat_id=? ORDER BY m.id DESC LIMIT ? OFFSET ?",[$chat,$size,($page-1)*$size])->fetchAll();
    foreach($rows as &$r) if ($r['job_status']==='pending'&&(int)$r['created_at']<time()-180) $r['job_status']='error';
    unset($r);
    return ['items'=>array_reverse($rows),'pages'=>$pages,'number'=>$page];
}
function cms_chat_guest_model(array $block,object $page): array {
    $c=$block['config'];$id=(int)$block['id'];
    $m=['audience'=>'guest','actor'=>0,'title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','j0391'),
        'form'=>['allowed'=>false],'items'=>[],'selected'=>null,'inbox'=>[],'people'=>[],'send'=>false,'ready'=>false,'kinds'=>[],
        'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>'',
        'login'=>cms_login_public_accounts()?cms_local_path('/account.php',cms_locale()):null,'refresh'=>'','previous'=>null,'next'=>null,'number'=>1,'pages'=>1];
    if (($c['guest_mode']??'off')==='off'||!defined('HTTPS')||!HTTPS) return $m;
    // Never use guest mode as fallback for authenticated but unauthorized users.
    if (($GLOBALS['User']->authorized??false)) return $m;
    $db=cms_chat_db();
    try {$ctx=cms_chat_guest_live($db,$id,(int)$block['revision']);}
    catch(DomainException $e) {return $m;}
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    $token=cms_chat_guest_cookie(true);if ($token===null) return $m;
    $history=cms_transaction($db,static function() use($db,$ctx,$token,$id,$c) {
        $live=cms_chat_guest_live($db,$id,(int)$ctx['block']['revision']);
        $r=cms_chat_guest_thread($db,$live,$token);
        return $r?cms_chat_guest_history($db,$r['chat_id'],cms_block_number($id),(int)$c['size']):['items'=>[],'pages'=>1,'number'=>1];
    });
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
function cms_chat_guest_message(PDO $db,array $thread,string $kind,array $post,string $status): array {
    cms_chat_write_required($db);
    if (!in_array($kind,['guest','duty'],true)||($kind==='duty'&&$thread['mode']!=='duty')) throw new DomainException('Sender unavailable.');
    $chat=$thread['chat_id'];$body=cms_plain_text($post['question']??null,PHP_INT_MAX);$lang=cms_language($post['language']??null);
    if ($thread['mode']==='ai'&&strlen($body)>65536) throw new InvalidArgumentException('Message exceeds AI context budget.');
    $nonce=$post['request_key']??null;
    if (!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new InvalidArgumentException('Invalid request ID.');
    $reply=($post['reply_to']??'')===''?null:cms_block_int($post['reply_to'],1);
    if ($reply!==null&&cms_query($db,'SELECT 1 FROM mod_ai_chat__guest_messages WHERE chat_id=? AND id=?',[$chat,$reply])->fetchColumn()===false)
        throw new DomainException('Quoted message unavailable.');
    cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='error' WHERE chat_id=? AND status='pending' AND created_at<?",[$chat,time()-180]);
    $old=cms_query($db,'SELECT * FROM mod_ai_chat__guest_messages WHERE chat_id=? AND kind=? AND request_key=?',[$chat,$kind,$nonce])->fetch();
    if ($old) {
        if ($old['body']!==$body||$old['locale']!==$lang||$old['reply_to']!==$reply) throw new DomainException('Request identity changed.');
        return $old+['new'=>false];
    }
    if ($status==='pending'&&cms_query($db,"SELECT 1 FROM mod_ai_chat__guest_messages WHERE chat_id=? AND status='pending'",[$chat])->fetchColumn()!==false)
        return ['new'=>false,'status'=>'pending'];
    cms_query($db,'INSERT INTO mod_ai_chat__guest_messages(chat_id,kind,body,locale,request_key,reply_to,status,created_at) VALUES(?,?,?,?,?,?,?,?)',
        [$chat,$kind,$body,$lang,$nonce,$reply,$status,time()]);
    return ['id'=>(int)$db->lastInsertId(),'new'=>true,'status'=>$status,'body'=>$body,'locale'=>$lang];
}
function cms_chat_guest_http(array $post,object $user,object $config): never {
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    try {
        if (!HTTPS||!sps_same_origin()||($user->authorized??false)||!cms_ai_module_active('ai-chat')) throw new DomainException('Guest request denied.');
        $id=cms_block_int($post['block_id']??null,1);$rev=cms_block_int($post['block_revision']??null,1);
        $token=cms_chat_guest_cookie();
        if ($token===null||!is_string($post['csrf']??null)||!hash_equals(cms_chat_guest_key($token,$id,$rev,cms_current_origin(),'csrf'),$post['csrf']))
            throw new DomainException('Guest request denied.');
        $db=cms_chat_db();
        $action=$post['act']??null;
        if (!in_array($action,['guest_chat_clear','guest_chat_send'],true)) throw new DomainException('Guest action unavailable.');
        $ctx=cms_chat_guest_live($db,$id,$rev,$action);
        $current=static function() use($db,$id,$rev,$action): array {
            if (cms_content_access_session_actor($db)!==null) throw new DomainException('Guest session changed.');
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
                if ($r) cms_query($db,'DELETE FROM mod_ai_chat__guest_threads WHERE chat_id=?',[$r['chat_id']]);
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
            return [$thread,cms_chat_guest_message($db,$thread,'guest',$post,$ai?'pending':'complete')];
        });
        $result=match($r['status']){'complete'=>'saved','pending'=>'busy',default=>'error'};
        if ($ai&&$r['new']) {
            try {
                $chat=$thread['chat_id'];$message=(int)$r['id'];
                // Recheck identity before sending data outside the site.
                $live=cms_chat_guest_thread($db,$current(),$token);
                if (!$live||$live['chat_id']!==$chat) throw new DomainException('Guest conversation changed.');
                cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
                $history=cms_query($db,"SELECT CASE WHEN kind='guest' THEN 'user' ELSE 'assistant' END AS kind,body
                    FROM mod_ai_chat__guest_messages WHERE chat_id=? AND id<? AND status='complete' ORDER BY id DESC LIMIT ?",
                    [$chat,$message,(int)$c['context_turns']*2]);
                $messages=cms_chat_ai_input('ai',$history,$r['body'],$job['prompt'],65536);$history=null;
                $answer=cms_chat_reply(cms_ai_model('ai-chat','guest-chat',$messages,$job['stamp']));
                cms_transaction($db,static function() use($db,$current,$token,$chat,$message,$answer,$r,$job) {
                    $live=cms_chat_guest_thread($db,$current(),$token);
                    if (!$live||$live['chat_id']!==$chat) throw new DomainException('Guest conversation changed.');
                    cms_ai_assert_stamp('ai-chat','guest-chat',$job['stamp']);
                    if (!hash_equals($job['prompt']['revision'],sps_ai_prompt('chat',$r['locale'])['revision']))
                        throw new DomainException('Prompt changed.');
                    if (cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='complete' WHERE chat_id=? AND id=? AND kind='guest' AND status='pending'",[$chat,$message])->rowCount()!==1)
                        throw new DomainException('Request changed.');
                    cms_query($db,"INSERT INTO mod_ai_chat__guest_messages(chat_id,kind,body,locale,reply_to,status,created_at) VALUES(?,'assistant',?,?,?,'complete',?)",
                        [$chat,$answer,$r['locale'],$message,time()]);
                });$result='saved';
            } catch(Throwable $e) {
                cms_query($db,"UPDATE mod_ai_chat__guest_messages SET status='error' WHERE chat_id=? AND id=? AND status='pending'",[$thread['chat_id'],(int)$r['id']]);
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
            $through=cms_block_int($post['through']??null,1);
            if (cms_query($db,'SELECT 1 FROM mod_ai_chat__guest_messages WHERE chat_id=? AND id=?',[$chat,$through])->fetchColumn()===false)
                throw new DomainException('Message unavailable.');
            cms_query($db,'UPDATE mod_ai_chat__guest_threads SET read_through=max(read_through,?) WHERE chat_id=?',[$through,$chat]);
        } else cms_chat_guest_message($db,$r,'duty',$post,'complete');
    });
    return ['result'=>'saved','params'=>['ch_'.$id=>$chat]];
}
