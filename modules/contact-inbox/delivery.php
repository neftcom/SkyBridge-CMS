<?php
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
require_once dirname(__DIR__,2).'/system/messaging/service.php';
require_once __DIR__.'/public.php';
require_once dirname(__DIR__,2).'/system/private-storage.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_contact_dir() {
    return sps_private_mkdir(sps_module_data('contact-inbox'));
}

function sps_contact_settings() {
    $file = sps_contact_dir().'/settings.dat';
    if (cms_record_exists($file) && !cms_record_is_file($file)) throw new RuntimeException(cms_mt('contact-inbox','settings_unavailable'));
    return sps_contact_public_settings();
}

function sps_contact_configure($post,$defaultEmail,$tg='sps_tg_api',$max='sps_max_api') {
    // The same lock protects verifying and binding recipients against token rotation.
    $expected=sps_contact_settings_revision_input($post['settings_revision']??null);
    if (!is_array($post['enabled']??[])||!is_array($post['to']??null)) throw new InvalidArgumentException(cms_mt('contact-inbox','settings_unavailable'));
    sps_bot_lock(static function() use($post,$tg,$max,$expected) {
    $settings=[];
    foreach (['mail','telegram','max'] as $key) {
        $enabled=isset($post['enabled'][$key]);
        $raw=$post['to'][$key]??'';
        if (!is_string($raw)) throw new InvalidArgumentException(cms_mt('contact-inbox','settings_unavailable'));
        $to=trim($raw);
        if ($enabled && $key==='mail' && !sps_contact_recipient_valid($key,$to))
            throw new InvalidArgumentException(cms_mt('contact-inbox','recipient_email'));
        if ($enabled&&$key!=='mail') {
            if (!sps_contact_recipient_valid($key,$to)) throw new InvalidArgumentException(cms_mt('contact-inbox',$key.'_id'));
            if (!cms_messaging_private_recipient($key,$to,$key==='telegram'?$tg:$max))
                throw new RuntimeException(cms_mt('contact-inbox',$key==='max'&&str_starts_with($to,'user:')?'max_token':$key.'_access'));
        }
        $settings[$key]=['enabled'=>$enabled,'to'=>$to];

    }
    // All channels may be disabled deliberately; no default or fallback is selected.
    sps_contact_merge_settings($settings,$expected);
    });
}

function sps_contact_validate_links($input): array {
    $links=[];
    foreach(['telegram','max'] as $key) {
        if (!is_array($input)||!is_string($input[$key]??null)) throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $url=trim($input[$key]);
        if ($url!==''&&cms_messaging_public_url($key,$url)==='') throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $links[$key]=$url;
    }
    return $links;
}

function sps_contact_save_public_links($input,int $expectedRevision): void {
    $settings=[];
    foreach(sps_contact_validate_links($input) as $key=>$url) $settings[$key]=['public_url'=>$url];
    sps_contact_merge_settings($settings,$expectedRevision);
}

function sps_contact_settings_address(): array {
    return cms_store_address(sps_contact_dir().'/settings.dat')??throw new LogicException('Missing contact settings namespace.');
}
function sps_contact_settings_snapshot(): array {
    $db=cms_db();
    return cms_transaction($db,static fn(PDO $db)=>[sps_contact_settings(),cms_store_record_revision($db,sps_contact_settings_address())]);
}
function sps_contact_merge_settings(array $changes,int $expectedRevision): void {
    $a=sps_contact_settings_address();
    cms_store_mutate_module(cms_db(),$a,static function(?string $raw,PDO $db) use($a,$changes,$expectedRevision): array {
        if (cms_store_record_revision($db,$a)!==$expectedRevision)
            throw new DomainException(cms_mt('contact-inbox','state_conflict'));
        $settings=array_replace_recursive(sps_contact_settings(),$changes);
        return [json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),null];
    });
}

// Persist queue and canonical form entry in one SQLite transaction. The
// record key is derived from the entry ID; no network call holds this lock.
function cms_contact_enqueue_inside(PDO $db,string $id,array $record): void {
    if (!$db->inTransaction()||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new LogicException('Invalid delivery transaction.');
    $path=sps_contact_dir().'/'.$id.'.dat';
    $a=cms_store_address($path)??throw new LogicException('Missing delivery namespace.');
    cms_store_reserve_inside($db);
    [$table]=cms_store_tables($db,$a,true);
    $stats=cms_query($db,"SELECT count(*) AS total,coalesce(sum(length(CAST(payload AS BLOB))),0) AS bytes
        FROM ".$table." WHERE space=? AND length(record_key)=36 AND substr(record_key,33)='.dat'
        AND substr(record_key,1,32) NOT GLOB '*[^0-9a-f]*'",[$a['space']])->fetch();
    $bytes=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if ((int)$stats['total']>=1000||(int)$stats['bytes']+strlen($bytes)>64*1024*1024)
        throw new RuntimeException('Delivery queue full.');
    if (cms_query($db,'SELECT 1 FROM '.$table.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn()!==false)
        throw new DomainException('Delivery already exists.');
    cms_store_write_inside($db,$a,$bytes);
}
function sps_contact_enqueue($dir,$id,$record) {
    if ($dir!==sps_contact_dir()) throw new InvalidArgumentException('Invalid delivery namespace.');
    $db=cms_db();
    $write=static fn(PDO $db)=>cms_contact_enqueue_inside($db,$id,$record);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function sps_contact_record($body,$reply,$settings,$defaultEmail) {
    $targets=[];
    foreach (['mail','telegram','max'] as $key) {
        if (($settings[$key]['enabled']??false)!==true) continue;
        $to=sps_contact_recipient($settings,$key);
        if ($to===null) throw new DomainException(cms_mt('contact-inbox','settings_unavailable'));
        $targets[$key]=['to'=>$to,'state'=>'ready','next'=>0];
    }
    if (!$targets) throw new DomainException(cms_mt('contact-inbox','choose_delivery'));
    return ['version'=>1,'body'=>$body,'reply'=>$reply,'targets'=>$targets];
}

function sps_contact_read($file,$defaultEmail,?string &$revision=null) {
    if (is_link($file) || !cms_record_is_file($file) || ($raw=@cms_record_contents($file))===false)
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_unavailable'));
    $record=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($record) || ($record['version'] ?? null)!==1
        || !is_string($record['body'] ?? null) || trim($record['body'])===''
        || !preg_match('//u',$record['body']) || !is_string($record['reply'] ?? null)
        || !is_array($record['targets'] ?? null) || !$record['targets'])
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_damaged'));
    $parts=preg_match_all('/.{1,1800}/us',$record['body']);
    if (!$parts) throw new RuntimeException(cms_mt('contact-inbox','body_damaged'));
    foreach ($record['targets'] as $key=>$target) {
        $total=$key==='mail'?1:$parts;
        if (!in_array($key,['mail','max','telegram'],true) || !is_array($target)
            || !sps_contact_recipient_valid($key,$target['to']??null) || !is_int($target['next'] ?? null)
            || $target['next']<0 || $target['next']>$total
            || !in_array($target['state'] ?? null,['ready','sending','failed','sent'],true)
            || ($target['state']==='sending'&&!isset($target['attempt']))
            || (array_key_exists('attempt',$target) && (!is_string($target['attempt']) || !preg_match('/^[a-f0-9]{32}$/D',$target['attempt'])))
            || ($target['state']==='sent')!==($target['next']===$total))
            throw new RuntimeException(cms_mt('contact-inbox','state_damaged'));
    }
    $revision=hash('sha256',$raw);
    return $record;
}

// Called only by the dispatch closure while the common connection lock is held.
function sps_contact_send($key,$to,$text,$reply,array $state) {
    if ($key==='mail') {
        if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
        $headers=['Content-Type'=>'text/plain; charset=UTF-8','From'=>$to];
        if (filter_var($reply,FILTER_VALIDATE_EMAIL)) $headers['Reply-To']=$reply;
        return mail($to,cms_mt('contact-inbox','mail_subject','',cms_language_settings()['default']),$text,$headers);
    }
    return cms_messaging_send_private($key,$to,$text,sps_bot_token($key,$state))['ok'];
}

// A contact part uses the same durable attempt protocol as a publication.
// Destination, body, reply address and remote receipt remain in the private
// domain record, never in the common journal. The lock is held by the caller.
function cms_contact_write_attempt(string $file,array $record,string $id,string $attempt,string $phase): void {
    $a=cms_store_address($file);
    if ($a===null||$a['space']!=='module:contact-inbox'||$a['key']!==$id.'.dat')
        throw new LogicException('Invalid contact receipt namespace.');
    $db=cms_db();
    $write=static function(PDO $db) use($file,$record,$id,$attempt,$phase): void {
        sps_storage_json_write($file,$record);
        cms_external_receipt_inside($db,'contact-inbox.delivery',$id,$attempt,null,$phase,time());
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_contact_abandon(string $file,string $id,array $record): void {
    cms_transaction(cms_db(),static function(PDO $db) use($file,$id,$record): void {
        foreach($record['targets'] as $target) if ($target['state']==='sending'&&isset($target['attempt']))
            cms_external_receipt_inside($db,'contact-inbox.delivery',$id,$target['attempt'],null,'abandoned',time());
        if (!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_failed'));
    });
}
// Keep the destination and confirmed part number with the original request.
function sps_contact_process($id,$defaultEmail,$action='retry',$channel='',$send='sps_contact_send',$expectedRevision=null) {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException(cms_mt('contact-inbox','inquiry_invalid'));
    if (cms_db()->inTransaction()) throw new LogicException('Contact transport requires an idle database.');
    if (!in_array($action,['retry','handled','found','missing'],true)) throw new InvalidArgumentException(cms_t('request_rejected'));
    $dir=sps_contact_dir(); $file="$dir/$id.dat";
    $lock=sps_storage_lock($dir.'/dispatch-'.substr($id,0,1).'.lock',true);
    try {
        if (!cms_record_exists($file) && !is_link($file)) {
            if ($action!=='retry'||$expectedRevision!==null) throw new DomainException(cms_mt('contact-inbox','state_conflict'));
            return true;
        }
        $record=sps_contact_read($file,$defaultEmail,$revision);
        // A confirmation belongs to the exact state shown to the operator.
        // It must never confirm the next uncertain part in another window.
        if (($action!=='retry' || $expectedRevision!==null)
            && (!is_string($expectedRevision) || !hash_equals($revision,$expectedRevision)))
            throw new DomainException(cms_mt('contact-inbox','state_conflict'));
        if ($action==='handled') {cms_contact_abandon($file,$id,$record);return true;}
        preg_match_all('/.{1,1800}/us',$record['body'],$chunks);
        if (!$chunks[0]) throw new RuntimeException(cms_mt('contact-inbox','body_read_failed'));
        if (in_array($action,['found','missing'],true)) {
            if (!is_string($channel) || !isset($record['targets'][$channel]))
                throw new InvalidArgumentException(cms_mt('contact-inbox','unknown_channel'));
            $r=&$record['targets'][$channel];
            if (($r['state'] ?? '')!=='sending') throw new RuntimeException(cms_mt('contact-inbox','already_processed'));
            if ($action==='found') ++$r['next'];
            $total=$channel==='mail' ? 1 : count($chunks[0]);
            $r['state']=$r['next']>=$total ? 'sent' : 'ready';
            $attempt=$r['attempt'];unset($r);
            cms_contact_write_attempt($file,$record,$id,$attempt,$action==='found'?'completed':'failed');
        } elseif ($action!=='retry') throw new RuntimeException(cms_t('request_rejected'));
        foreach ($record['targets'] as $key=>&$target) {
            if (in_array($target['state'],['sending','sent'],true)) continue;
            if ($action!=='retry' && $key!==$channel) continue;
            $parts=$key==='mail' ? [$record['body']] : $chunks[0];
            while ($target['next']<count($parts)) {
                // Preserve pending data, never switch to a different recipient.
                if (!Module::enabled('contact-inbox')||!sps_contact_recipient_allowed(sps_contact_settings(),$key,$target['to'])) break;
                $target['state']='sending';
                // A second attempt can have the same part number and state as
                // the first one. Give every attempt a fresh revision identity.
                $target['attempt']=bin2hex(random_bytes(16));
                cms_contact_write_attempt($file,$record,$id,$target['attempt'],'started');
                try {
                    $next=cms_external_run_reserved(cms_db(),'contact-inbox.delivery',$id,$target['attempt'],null,
                        static fn()=>null,static fn()=>null,
                        static function() use($send,$key,$target,$parts,$record) {
                            // The same lock serializes recipient changes and bot credential rotation.
                            // Recheck immediately before the external mutation, including each part.
                            return sps_bot_lock(static function(array $state) use($send,$key,$target,$parts,$record): bool {
                                if (!Module::enabled('contact-inbox')||!sps_contact_recipient_allowed(sps_contact_settings(),$key,$target['to'])) return false;
                                try {return $send($key,$target['to'],$parts[$target['next']],$record['reply'],$state);}
                                catch (InvalidArgumentException $e) {return false;}
                            });
                        },
                        static function($ok) use($record,$target,$key,$parts,$file,$id): array {
                            $next=$target;
                            if ($ok) ++$next['next'];
                            $next['state']=$ok ? ($next['next']===count($parts) ? 'sent' : 'ready') : 'failed';
                            $updated=array_replace($record,['targets'=>array_replace($record['targets'],[$key=>$next])]);
                            cms_contact_write_attempt($file,$updated,$id,$next['attempt'],$ok?'completed':'failed');
                            return $next;
                        });
                    // Do not advance the in-memory cursor until COMMIT succeeds.
                    $target=$next;
                } catch (Throwable $e) { break; } // Unknown delivery requires operator confirmation.
                if ($target['state']==='failed') break;
            }
        }
        unset($target);
        foreach ($record['targets'] as $target) if ($target['state']!=='sent') return false;
        if (!$record['targets']) return false;
        if (!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_delivered_failed'));
        return true;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}

// No transport from recovery. Only never-dispatched parts become ready.
// The same dispatch lock excludes a live multipart worker.
function sps_contact_recover_unclaimed(int $now,int $cutoff): int {
    $dir=sps_contact_dir();$count=0;$db=cms_db();
    foreach(cms_store_glob($dir.'/*.dat')?:[] as $file) {
        $name=basename($file);
        if (!preg_match('/^([a-f0-9]{32})\.dat$/D',$name,$m)) continue;
        $id=$m[1];$lock=sps_storage_lock($dir.'/dispatch-'.substr($id,0,1).'.lock',true,false,true,true);
        if ($lock===null) continue;
        try {
            if (!cms_record_exists($file)) continue;
            $count+=cms_transaction($db,static function(PDO $db) use($file,$id,$now,$cutoff): int {
                $record=sps_contact_read($file,'');$n=0;
                foreach($record['targets'] as &$target) {
                    if ($target['state']!=='sending') continue;
                    if (cms_external_expire_unclaimed_inside($db,'contact-inbox.delivery',$id,$target['attempt'],null,$now,$cutoff)) {
                        $target['state']='ready';unset($target['attempt']);++$n;
                    }
                }
                unset($target);
                if ($n) sps_storage_json_write($file,$record);
                return $n;
            });
        } finally {fclose($lock);}
    }
    return $count;
}
