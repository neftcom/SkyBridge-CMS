<?php
require_once __DIR__.'/discussion-bridge-format.php';
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/content-delivery.php';
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/external-receipts.php';

// One shared private record namespace, no second forum or delivery ledger.
// Each identity/mapping/receipt is a separate indexed logical record.
function cms_discussion_bridge_address(string $provider,string $connection,string $kind,string $id): array {
    $key=cms_discussion_bridge_key($provider,$connection,$kind,$id);
    $a=cms_store_address(sps_data_path('private/'.$key));
    if(!$a||$a['space']!=='private'||$a['key']!==$key) throw new LogicException('Invalid bridge address.');
    return $a;
}
function cms_discussion_bridge_get(PDO $db,string $provider,string $connection,string $kind,string $id): ?array {
    $raw=cms_store_read(cms_discussion_bridge_address($provider,$connection,$kind,$id),$db);
    if($raw===null) return null;
    $value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($value)||array_is_list($value)) throw new RuntimeException('Invalid bridge record.');
    return $value;
}
function cms_discussion_bridge_put(PDO $db,string $provider,string $connection,string $kind,string $id,array $value): void {
    cms_store_write_inside($db,cms_discussion_bridge_address($provider,$connection,$kind,$id),json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function cms_discussion_bridge_records(PDO $db,string $provider,string $connection,string $kind): iterable {
    if(!in_array($kind,['map','actor'],true)) throw new InvalidArgumentException('Invalid bridge list.');
    $prefix=cms_discussion_bridge_prefix($provider,$connection).$kind.'/';
    foreach(cms_query($db,"SELECT payload FROM core_records WHERE space='private' AND record_key>=? AND record_key<? ORDER BY updated_at,record_key",[$prefix,$prefix.'~']) as $row) {
        $v=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($v)||array_is_list($v)) throw new RuntimeException('Invalid bridge record.');
        yield $v;
    }
}
function cms_discussion_bridge_lock(PDO $db): void {
    if(!$db->inTransaction()) throw new LogicException('Bridge writer snapshot required.');
    // Serialize the shared identity checks and the core writer.
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
}
function cms_discussion_bridge_account(PDO $db,int $id): bool {
    return $id>0&&cms_login_public_accounts((object)cms_site_settings_read($db))&&(bool)cms_query($db,'SELECT 1 FROM core_accounts a WHERE a.id=? AND a.email_checked=1 AND a.banned_until<=? AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)',[$id,time()])->fetchColumn();
}
// Owner-assisted pairing: owner attests the local account holder's consent
// and hands them a one-time code. The provider verifies the exact sender
// in a private bot conversation. A username/profile string grants nothing.
function cms_discussion_bridge_issue(PDO $db,string $provider,string $connection,int $account,string $external,int $now): string {
    cms_discussion_bridge_lock($db);$external=cms_discussion_bridge_external($external);
    if(!cms_discussion_bridge_account($db,$account)) throw new DomainException('Account unavailable.');
    $actorKey=hash('sha256',$external);
    $a=cms_discussion_bridge_get($db,$provider,$connection,'actor',$actorKey);
    $b=cms_discussion_bridge_get($db,$provider,$connection,'account',(string)$account);
    if(!empty($a['active'])||!empty($b['active'])) throw new DomainException('Revoke the existing verified link first.');
    // A fresh challenge supersedes any previous one for this local account.
    $code=bin2hex(random_bytes(24));$digest=hash('sha256',$code);
    cms_discussion_bridge_put($db,$provider,$connection,'challenge',$digest,['account'=>$account,'external'=>$external,'expires'=>$now+900,'used'=>false]);
    cms_discussion_bridge_put($db,$provider,$connection,'account',(string)$account,['account'=>$account,'external'=>$external,'active'=>false,'challenge'=>$digest,'generation'=>bin2hex(random_bytes(16))]);
    return $code;
}
function cms_discussion_bridge_pair(PDO $db,string $provider,string $connection,string $external,string $code,int $now): bool {
    cms_discussion_bridge_lock($db);$external=cms_discussion_bridge_external($external);
    if(!preg_match('/^[a-f0-9]{48}$/D',$code)) return false;
    $digest=hash('sha256',$code);$c=cms_discussion_bridge_get($db,$provider,$connection,'challenge',$digest);
    if(!$c||$c['used']||$c['external']!==$external||(int)$c['expires']<=$now||!cms_discussion_bridge_account($db,(int)$c['account'])) return false;
    $account=(int)$c['account'];$ak=hash('sha256',$external);
    $pending=cms_discussion_bridge_get($db,$provider,$connection,'account',(string)$account);
    $old=cms_discussion_bridge_get($db,$provider,$connection,'actor',$ak);
    if(!$pending||$pending['active']||($pending['challenge']??null)!==$digest||!empty($old['active'])) return false;
    $link=['account'=>$account,'external'=>$external,'active'=>true,'generation'=>bin2hex(random_bytes(16)),'linked_at'=>$now];
    cms_discussion_bridge_put($db,$provider,$connection,'actor',$ak,$link);
    cms_discussion_bridge_put($db,$provider,$connection,'account',(string)$account,$link);
    $c['used']=true;cms_discussion_bridge_put($db,$provider,$connection,'challenge',$digest,$c);
    return true;
}
function cms_discussion_bridge_actor(PDO $db,string $provider,string $connection,string $external): ?array {
    $a=cms_discussion_bridge_get($db,$provider,$connection,'actor',hash('sha256',cms_discussion_bridge_external($external)));
    if(!$a||!$a['active']||$a['external']!==$external||!cms_discussion_bridge_account($db,(int)$a['account'])) return null;
    $b=cms_discussion_bridge_get($db,$provider,$connection,'account',(string)$a['account']);
    return $a===$b?$a:null;
}
function cms_discussion_bridge_revoke(PDO $db,string $provider,string $connection,string $external,?string $generation=null): bool {
    cms_discussion_bridge_lock($db);$ak=hash('sha256',cms_discussion_bridge_external($external));
    $a=cms_discussion_bridge_get($db,$provider,$connection,'actor',$ak);
    if(!$a||!$a['active']||($generation!==null&&!hash_equals($a['generation'],$generation))) return false;
    $b=cms_discussion_bridge_get($db,$provider,$connection,'account',(string)$a['account']);
    if($b!==$a) throw new DomainException('Verified link changed.');
    $a['active']=false;$a['generation']=bin2hex(random_bytes(16));
    cms_discussion_bridge_put($db,$provider,$connection,'actor',$ak,$a);
    cms_discussion_bridge_put($db,$provider,$connection,'account',(string)$a['account'],$a);
    return true;
}
// Only an explicit, still-public forum placement and its selected root may
// be mirrored. Never promote a private/account-readable topic to public.
function cms_discussion_bridge_source(PDO $db,array $map): ?array {
    $p=cms_content_public_placement($db,(int)$map['block'],false);
    if(!$p||($p['config']['view']??null)!=='forum'||(int)$p['revision']!==(int)$map['block_revision']||
        $p['uid']!==$map['page_uid']||$p['scope_key']!==$map['scope_key']) return null;
    $origin=cms_origin_normalize(!empty($p['host_origin'])?$p['host_origin']:cms_delivery_origin());
    if($origin!==$map['origin']||!cms_content_page_scope_allowed($db,$p['uid'],null,$p['host_origin']??'')) return null;
    $selection=cms_content_placed_selection($p);
    if(!cms_content_author_action_available($selection,'content_comment',cms_function_policy($db,true))) return null;
    $root=cms_content_public_entry($db,$selection,$map['root'],null);
    if(!$root||!(int)$root['comments']||(int)$root['discussion_closed']) return null;
    return ['placement'=>$p,'selection'=>$selection,'root'=>$root];
}
function cms_discussion_bridge_map(PDO $db,string $provider,string $connection,string $chat,string $thread,int $block,string $root,string $origin,string $expected): array {
    cms_discussion_bridge_lock($db);$root=cms_content_id($root);$route=cms_discussion_bridge_route($chat,$thread);
    $p=cms_content_public_placement($db,$block,false);
    if(!$p) throw new DomainException('Public forum placement unavailable.');
    $old=cms_discussion_bridge_get($db,$provider,$connection,'map',$route);
    if(!hash_equals($old['generation']??'none',$expected)) throw new DomainException('Mapping changed.');
    $reverse=cms_discussion_bridge_get($db,$provider,$connection,'root',$root);
    if(($old&&($old['root']!==$root||$old['chat']!==$chat||$old['thread']!==$thread))||($reverse&&$reverse['route']!==$route)) throw new DomainException('Existing topic mapping is immutable; choose an unmapped topic.');
    $map=['route'=>$route,'chat'=>$chat,'thread'=>$thread,'block'=>$block,'block_revision'=>(int)$p['revision'],'page_uid'=>$p['uid'],'scope_key'=>$p['scope_key'],
        'root'=>$root,'origin'=>cms_origin_normalize($origin),'active'=>true,'generation'=>bin2hex(random_bytes(16)),'activated_at'=>time(),
        'baseline'=>$old?(int)$old['baseline']:(int)cms_query($db,'SELECT coalesce(max(reply_no),0) FROM core_content_entries WHERE thread_id=?',[$root])->fetchColumn()];
    if(!cms_discussion_bridge_source($db,$map)) throw new DomainException('Topic is not a public open forum discussion.');
    cms_discussion_bridge_put($db,$provider,$connection,'map',$route,$map);
    cms_discussion_bridge_put($db,$provider,$connection,'root',$root,['route'=>$route]);
    return $map;
}
function cms_discussion_bridge_disable(PDO $db,string $provider,string $connection,string $route,string $generation): void {
    cms_discussion_bridge_lock($db);
    $m=cms_discussion_bridge_get($db,$provider,$connection,'map',$route);
    if(!$m||!$m['active']||!hash_equals($m['generation'],$generation)) throw new DomainException('Mapping changed.');
    $m['active']=false;$m['generation']=bin2hex(random_bytes(16));
    cms_discussion_bridge_put($db,$provider,$connection,'map',$route,$m);
}
// Both authenticated adapters deliver only normalized forum events. All
// time fences, actor throttling, replay detection and writes are common.
function cms_discussion_bridge_ingest(PDO $db,string $provider,string $connection,array $event,callable $current,?int $now=null): void {
    $now??=time();$date=$event['date']??null;$kind=$event['kind']??null;
    if(!is_int($date)||$date<1||$date>$now+60||!in_array($kind,['reply','pair','unlink'],true)) return;
    if($kind!=='reply'&&$date<$now-900) return;
    if($db->inTransaction()) throw new LogicException('Bridge intake requires idle database.');
    require_once dirname(__DIR__).'/content-backup.php';
    $lock=sps_backup_lock(false);
    try {
        cms_transaction($db,static function(PDO $db)use($provider,$connection,$event,$current,$now,$date,$kind): void {
            $current();
            cms_discussion_bridge_lock($db);
            $key=cms_discussion_bridge_message($kind==='reply'?$event['chat']:$event['actor'],$event['message']);
            if(cms_discussion_bridge_get($db,$provider,$connection,'in',$key)!==null) return;
            if($kind==='unlink') {
                $link=cms_discussion_bridge_actor($db,$provider,$connection,$event['actor']);
                if($link&&$date<(int)$link['linked_at']) return;
            }
            if(!cms_rate_reserve_inside($db,$provider.'-forum',hash('sha256',$connection.':'.$event['actor']),30,60,$now))
                throw new RuntimeException('Forum event rate limited; retry later.');
            if($kind==='reply') cms_discussion_bridge_receive($db,$provider,$connection,$event);
            else cms_discussion_bridge_identity_event($db,$provider,$connection,$event,$now);
        });
    } finally {fclose($lock);}
}

function cms_discussion_bridge_receive(PDO $db,string $provider,string $connection,array $event): ?int {
    cms_discussion_bridge_lock($db);
    $route=cms_discussion_bridge_route($event['chat'],$event['thread']);
    $map=cms_discussion_bridge_get($db,$provider,$connection,'map',$route);
    if(!$map||!$map['active']||($event['date']??0)<(int)$map['activated_at']) return null;
    $key=cms_discussion_bridge_message($event['chat'],$event['message']);
    $seen=cms_discussion_bridge_get($db,$provider,$connection,'in',$key);
    if($seen!==null) return null; // both imported messages and outbound echoes
    $deny=static function()use($db,$provider,$connection,$key,$map): ?int {cms_discussion_bridge_put($db,$provider,$connection,'in',$key,['kind'=>'denied','route'=>$map['route']]);return null;};
    $actor=cms_discussion_bridge_actor($db,$provider,$connection,$event['actor']);
    $src=cms_discussion_bridge_source($db,$map);
    if(!$actor||!$src||($event['date']??0)<(int)$actor['linked_at']) return $deny();
    $parent=null;
    if($event['parent']!==null) {
        $p=cms_discussion_bridge_get($db,$provider,$connection,'in',cms_discussion_bridge_message($event['chat'],$event['parent']));
        // Do not silently flatten a reply to an unmapped or hidden parent.
        if(!$p||($p['root']??null)!==$map['root']) return $deny();
        $parent=(int)$p['reply'];
        if($parent<1||cms_query($db,cms_content_parent_visible_sql(),[$parent,$map['root'],$map['root']])->fetchColumn()!=1) return $deny();
    }
    $account=(int)$actor['account'];
    // Shared ACL, type validation, required fields, moderation, revision,
    // reply identity and parent visibility are enforced by the core writer.
    if(!cms_content_access_block($db,$account,$src['placement']+['module_id'=>'@content'],'comment',$map['root'])) return $deny();
    // The usual forum form rate policy also applies to the linked account.
    if(!cms_rate_reserve_inside($db,'content-comment',(string)$account,20,60,time())) return $deny();
    // A domain rejection (e.g. required author fields) must not leave a
    // partial material or become an imported reply on a later replay.
    $db->exec('SAVEPOINT discussion_bridge_comment');
    try {
        $number=cms_content_comment_inside($db,$src['selection'],$map['root'],$account,$parent,$event['text'],$src['root']['locale']);
        $db->exec('RELEASE discussion_bridge_comment');
    }catch(DomainException|InvalidArgumentException $e) {
        $db->exec('ROLLBACK TO discussion_bridge_comment');$db->exec('RELEASE discussion_bridge_comment');
        return $deny();
    }
    $receipt=['root'=>$map['root'],'reply'=>$number,'route'=>$route,'message'=>$event['message'],'kind'=>'inbound'];
    cms_discussion_bridge_put($db,$provider,$connection,'in',$key,$receipt);
    cms_discussion_bridge_put($db,$provider,$connection,'out',$map['root'].'/'.$number,$receipt);
    return $number;
}
// The visible tree and durable per-reply markers prevent re-export of an
// imported reply, repeated sends, and skipping a subsequently moderated
// reply merely because a later reply was already sent.
function cms_discussion_bridge_candidate(PDO $db,string $provider,string $connection,array $map): ?int {
    if(!$map['active']||!cms_discussion_bridge_source($db,$map)) return null;
    $prefix=cms_discussion_bridge_prefix($provider,$connection).'out/'.$map['root'].'/';
    $sql='WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?'))."
        SELECT v.id FROM visible v WHERE v.id>? AND NOT EXISTS(SELECT 1 FROM core_records r WHERE r.space='private' AND r.record_key=?||v.id||'.json') ORDER BY v.id LIMIT 1";
    $id=cms_query($db,$sql,[$map['root'],$map['baseline'],$prefix])->fetchColumn();
    return $id===false?null:(int)$id;
}
function cms_discussion_bridge_projection(PDO $db,string $provider,string $connection,array $map,int $reply): ?array {
    if(!$map['active']||$reply<1||$reply<=(int)$map['baseline']||!($src=cms_discussion_bridge_source($db,$map))||
        cms_query($db,cms_content_parent_visible_sql(),[$reply,$map['root'],$map['root']])->fetchColumn()!=1) return null;
    $r=cms_query($db,'SELECT e.entry_id,e.revision,e.parent_reply,d.body FROM core_content_entries e JOIN core_content_documents d ON d.subject=e.entry_id WHERE e.thread_id=? AND e.reply_no=? AND e.state=?',[$map['root'],$reply,'published'])->fetch();
    if(!$r) return null;
    $p=$src['placement'];$size=cms_block_bounded_int($p['config']['comment_size']??null,1,200,cms_collection_defaults()['comment_size']);
    $page=cms_content_comment_page($db,$map['root'],$reply,$size);
    $url=$map['origin'].cms_content_placement_path($p).'?'.http_build_query(['pi_'.$p['id']=>$map['root'],'ft_'.$p['id']=>$page],'','&',PHP_QUERY_RFC3986).'#block-'.$p['id'].'-comment-'.$reply;
    $parent=null;
    if($r['parent_reply']!==null) {
        $previous=cms_discussion_bridge_get($db,$provider,$connection,'out',$map['root'].'/'.(int)$r['parent_reply']);
        if($previous&&$previous['route']===$map['route']&&in_array($previous['kind'],['inbound','sent'],true)) $parent=$previous['message'];
    }
    $out=['root'=>$map['root'],'reply'=>$reply,'route'=>$map['route'],'chat'=>$map['chat'],'thread'=>$map['thread'],'generation'=>$map['generation'],
        'entry'=>$r['entry_id'],'revision'=>(int)$r['revision'],'parent'=>$parent,'text'=>cms_discussion_bridge_body($r['body'],$url)];
    $out['proof']=cms_discussion_bridge_digest($out);
    return $out;
}
function cms_discussion_bridge_scope(string $provider,string $connection,array $map,int $reply): string {
    return cms_discussion_bridge_digest([$provider,$connection,$map['root'],$reply]);
}
function cms_discussion_bridge_reserve(PDO $db,string $provider,string $connection,array $map,int $reply): ?array {
    cms_discussion_bridge_lock($db);
    $live=cms_discussion_bridge_get($db,$provider,$connection,'map',$map['route']);
    if(!$live||$live!==$map||!($job=cms_discussion_bridge_projection($db,$provider,$connection,$live,$reply))) return null;
    $id=$map['root'].'/'.$reply;
    if(cms_discussion_bridge_get($db,$provider,$connection,'out',$id)!==null) return null;
    $attempt=bin2hex(random_bytes(16));$scope=cms_discussion_bridge_scope($provider,$connection,$map,$reply);
    cms_discussion_bridge_put($db,$provider,$connection,'out',$id,['root'=>$map['root'],'reply'=>$reply,'route'=>$map['route'],'kind'=>'pending','attempt'=>$attempt,'proof'=>$job['proof']]);
    // Move the serviced route behind older routes without altering its generation.
    cms_discussion_bridge_put($db,$provider,$connection,'map',$map['route'],$map);
    cms_external_receipt_inside($db,'discussion.bridge',$scope,$attempt,null,'started',time());
    return $job+['attempt'=>$attempt,'scope'=>$scope];
}
function cms_discussion_bridge_finish(PDO $db,string $provider,string $connection,array $job,?string $message): void {
    cms_discussion_bridge_lock($db);
    $id=$job['root'].'/'.$job['reply'];$p=cms_discussion_bridge_get($db,$provider,$connection,'out',$id);
    if(!$p||$p['kind']!=='pending'||$p['attempt']!==$job['attempt']||$p['proof']!==$job['proof']) throw new DomainException('Bridge attempt changed.');
    $p['kind']=$message===null?'rejected':'sent';$p['message']=$message;
    if($message!==null) {
        $key=cms_discussion_bridge_message($job['chat'],$message);
        if(cms_discussion_bridge_get($db,$provider,$connection,'in',$key)!==null) throw new DomainException('External message identity conflict.');
        cms_discussion_bridge_put($db,$provider,$connection,'in',$key,['root'=>$job['root'],'reply'=>$job['reply'],'route'=>$job['route'],'kind'=>'sent','message'=>$message]);
    }
    cms_discussion_bridge_put($db,$provider,$connection,'out',$id,$p);
    cms_external_receipt_inside($db,'discussion.bridge',$job['scope'],$job['attempt'],null,$message===null?'failed':'completed',time());
}

function cms_discussion_bridge_identity_event(PDO $db,string $provider,string $connection,array $event,int $now): bool {
    cms_discussion_bridge_lock($db);
    // The same message identity must not be interpreted as a different
    // kind of operation. Provider adapters use a distinct private-event scope.
    $key=cms_discussion_bridge_message($event['actor'],$event['message']);
    if(cms_discussion_bridge_get($db,$provider,$connection,'in',$key)!==null) return false;
    $ok=match($event['kind']) {
        'pair'=>cms_discussion_bridge_pair($db,$provider,$connection,$event['actor'],$event['code'],$now),
        'unlink'=>cms_discussion_bridge_revoke($db,$provider,$connection,$event['actor']),
        default=>throw new DomainException('Invalid identity operation.')
    };
    // Persist even a refused identity command, without the secret code.
    cms_discussion_bridge_put($db,$provider,$connection,'in',$key,['kind'=>'identity','accepted'=>$ok]);
    return $ok;
}
function cms_discussion_bridge_pending(PDO $db,string $provider,string $connection,string $root,int $page): array {
    $prefix=cms_discussion_bridge_prefix($provider,$connection).'out/'.cms_content_id($root).'/';
    $from=" FROM core_records WHERE space='private' AND record_key>=? AND record_key<? AND json_extract(payload,'$.kind') IN ('pending','rejected')";
    $p=cms_query_page($db,'SELECT count(*)'.$from,'SELECT payload'.$from.' ORDER BY updated_at DESC,record_key LIMIT ? OFFSET ?',[$prefix,$prefix.'~'],$page,30);
    $p['items']=array_map(static fn($v)=>json_decode($v['payload'],true,32,JSON_THROW_ON_ERROR),$p['items']);
    return $p;
}
// Only explicit owner review resolves uncertain delivery. "Missing" means
// the owner verified the exact destination and accepts a fresh attempt.
function cms_discussion_bridge_resolve(PDO $db,string $provider,string $connection,string $root,int $reply,string $attempt,string $resolution,?string $message): void {
    cms_discussion_bridge_lock($db);$root=cms_content_id($root);$id=$root.'/'.$reply;
    $p=cms_discussion_bridge_get($db,$provider,$connection,'out',$id);
    if(!$p||!in_array($p['kind'],['pending','rejected'],true)||!hash_equals($p['attempt'],$attempt)||!in_array($resolution,['sent','missing'],true)) throw new DomainException('Delivery receipt changed.');
    $map=cms_discussion_bridge_get($db,$provider,$connection,'map',$p['route']);
    if(!$map||$map['root']!==$root) throw new DomainException('Mapping unavailable.');
    $scope=cms_discussion_bridge_scope($provider,$connection,$map,$reply);
    $phase=cms_external_attempt_phase($db,'discussion.bridge',$scope,$attempt);
    if($resolution==='sent') {
        if($message===null) throw new InvalidArgumentException('Verified external message required.');
        $key=cms_discussion_bridge_message($map['chat'],$message);
        if(cms_discussion_bridge_get($db,$provider,$connection,'in',$key)!==null) throw new DomainException('External message identity already used.');
        cms_discussion_bridge_put($db,$provider,$connection,'in',$key,['root'=>$root,'reply'=>$reply,'route'=>$map['route'],'kind'=>'sent','message'=>$message]);
        $p['kind']='sent';$p['message']=$message;cms_discussion_bridge_put($db,$provider,$connection,'out',$id,$p);
        if(in_array($phase,['started','claimed'],true)) cms_external_receipt_inside($db,'discussion.bridge',$scope,$attempt,null,'completed',time());
    } else {
        if(in_array($phase,['started','claimed'],true)) cms_external_receipt_inside($db,'discussion.bridge',$scope,$attempt,null,'abandoned',time());
        $a=cms_discussion_bridge_address($provider,$connection,'out',$id);
        // Keep the terminal common receipt. Only the domain pointer is cleared.
        cms_query($db,"DELETE FROM core_records WHERE space='private' AND record_key=?",[$a['key']]);
    }
}

function cms_discussion_bridge_page(PDO $db,string $provider,string $connection,string $kind,int $page): array {
    if(!in_array($kind,['map','actor'],true)) throw new InvalidArgumentException('Invalid bridge list.');
    $prefix=cms_discussion_bridge_prefix($provider,$connection).$kind.'/';
    $from=" FROM core_records WHERE space='private' AND record_key>=? AND record_key<?";
    if($kind==='actor') $from.=" AND json_extract(payload,'$.active')=1";
    $p=cms_query_page($db,'SELECT count(*)'.$from,'SELECT payload'.$from.' ORDER BY record_key LIMIT ? OFFSET ?',[$prefix,$prefix.'~'],$page,20);
    $p['items']=array_map(static fn($v)=>json_decode($v['payload'],true,32,JSON_THROW_ON_ERROR),$p['items']);
    return $p;
}

function cms_discussion_bridge_release_unsent(PDO $db,string $provider,string $connection,array $job): void {
    cms_discussion_bridge_lock($db);
    $id=$job['root'].'/'.$job['reply'];
    $p=cms_discussion_bridge_get($db,$provider,$connection,'out',$id);
    if(!$p||$p['kind']!=='pending'||$p['attempt']!==$job['attempt']||$p['proof']!==$job['proof']||
        cms_external_attempt_phase($db,'discussion.bridge',$job['scope'],$job['attempt'])!=='claimed')
        throw new DomainException('Bridge attempt changed.');
    cms_external_receipt_inside($db,'discussion.bridge',$job['scope'],$job['attempt'],null,'failed',time());
    $a=cms_discussion_bridge_address($provider,$connection,'out',$id);
    cms_query($db,"DELETE FROM core_records WHERE space='private' AND record_key=?",[$a['key']]);
}

// Provider adapters supply trusted callbacks; the kernel owns the durable
// claim, live source proof, final receipt and confirmed-unsent recovery.
function cms_discussion_bridge_deliver_next(PDO $db,string $provider,string $connection,callable $current,callable $prepare,callable $send,callable $confirm): ?string {
    if($db->inTransaction()) throw new LogicException('Bridge delivery requires idle database.');
    require_once dirname(__DIR__).'/content-backup.php';
    $lock=sps_backup_lock(false);
    try {
        $job=cms_transaction($db,static function(PDO $db)use($provider,$connection,$current): ?array {
            $current();
            foreach(cms_discussion_bridge_records($db,$provider,$connection,'map') as $map) {
                if($reply=cms_discussion_bridge_candidate($db,$provider,$connection,$map)) {
                    $job=cms_discussion_bridge_reserve($db,$provider,$connection,$map,$reply);
                    if($job!==null) return $job;
                }
            }
            return null;
        });
        if($job===null) return null;
        $guard=static function()use($db,$provider,$connection,$current,$job): void {
            $read=static function(PDO $db)use($provider,$connection,$current,$job): void {
                $current();
                $map=cms_discussion_bridge_get($db,$provider,$connection,'map',$job['route']);
                $fresh=$map?cms_discussion_bridge_projection($db,$provider,$connection,$map,$job['reply']):null;
                $p=cms_discussion_bridge_get($db,$provider,$connection,'out',$job['root'].'/'.$job['reply']);
                if(!$fresh||!$p||$p['kind']!=='pending'||$p['attempt']!==$job['attempt']||!hash_equals($fresh['proof'],$job['proof']))
                    throw new DomainException('Discussion delivery changed.');
            };
            if($db->inTransaction()) $read($db);else cms_transaction($db,$read);
        };
        $sending=false;
        try {
            return cms_external_run_reserved($db,'discussion.bridge',$job['scope'],$job['attempt'],null,$guard,
                static fn()=>$prepare($job),
                static function($input)use($send,&$sending) {$sending=true;return $send($input);},
                static function($response)use($db,$provider,$connection,$job,$confirm): string {
                    // A null confirmation means definite provider rejection;
                    // a malformed/ambiguous response must instead throw.
                    $message=$confirm($job,$response);
                    if($message!==null) $message=cms_discussion_bridge_external($message);
                    cms_discussion_bridge_finish($db,$provider,$connection,$job,$message);
                    return $message===null?'changed':'sent';
                },
                static function()use($db,$provider,$connection,$job,&$sending): void {
                    if($sending) return;
                    cms_transaction($db,static function(PDO $db)use($provider,$connection,$job): void {
                        if(cms_external_attempt_phase($db,'discussion.bridge',$job['scope'],$job['attempt'])==='claimed')
                            cms_discussion_bridge_release_unsent($db,$provider,$connection,$job);
                    });
                });
        } catch(Throwable $e) {error_log('CMS: discussion bridge delivery unresolved: '.get_class($e));return 'changed';}
    } finally {fclose($lock);}
}
