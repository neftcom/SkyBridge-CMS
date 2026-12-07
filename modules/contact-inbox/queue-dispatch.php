<?php
// Private delivery state machine; loaded by the shared queue model.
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
        if(cms_intake_phase($db,$id)!=='accepted') throw new DomainException(cms_mt('contact-inbox','intake_unverified'));
        sps_storage_json_write($file,$record);
        cms_external_receipt_inside($db,'contact-inbox.delivery',$id,$attempt,null,$phase,time());
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_contact_abandon(string $file,string $id,array $record): void {
    cms_transaction(cms_db(),static function(PDO $db) use($file,$id,$record): void {
        foreach($record['targets'] as $target) if ($target['state']==='sending'&&isset($target['attempt'])&&
            in_array(cms_external_attempt_phase($db,'contact-inbox.delivery',$id,$target['attempt']),['started','claimed'],true))
            cms_external_receipt_inside($db,'contact-inbox.delivery',$id,$target['attempt'],null,'abandoned',time());
        cms_intake_close_inside($db,$id);
        if (!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_failed'));
    });
}
// Keep the destination and confirmed part number with the original request.
function sps_contact_process($id,$defaultEmail,$action='retry',$channel='',$send='sps_contact_send',$expectedRevision=null,bool $automatic=false,?bool &$progress=null) {
    $progress=false;
    if($automatic&&($action!=='retry'||$expectedRevision!==null)) throw new LogicException('Invalid automatic delivery action.');
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException(cms_mt('contact-inbox','inquiry_invalid'));
    if (cms_db()->inTransaction()) throw new LogicException('Contact transport requires an idle database.');
    if (!in_array($action,['retry','handled','found','missing'],true)) throw new InvalidArgumentException(cms_t('request_rejected'));
    $dir=sps_contact_dir(); $file="$dir/$id.dat";
    $lock=sps_storage_lock($dir.'/dispatch-'.substr($id,0,1).'.lock',true,false,$automatic,$automatic);
    if($lock===null) return false;
    try {
        if (!cms_record_exists($file) && !is_link($file)) {
            if ($action!=='retry'||$expectedRevision!==null) throw new DomainException(cms_mt('contact-inbox','state_conflict'));
            return false;
        }
        $record=sps_contact_read($file,$defaultEmail,$revision);
        // A confirmation belongs to the exact state shown to the operator.
        // It must never confirm the next uncertain part in another window.
        if (($action!=='retry' || $expectedRevision!==null)
            && (!is_string($expectedRevision) || !hash_equals($revision,$expectedRevision)))
            throw new DomainException(cms_mt('contact-inbox','state_conflict'));
        if ($action==='handled') {cms_contact_abandon($file,$id,$record);return true;}
        if(cms_intake_phase(cms_db(),$id)!=='accepted') {
            if($automatic) return false;
            throw new DomainException(cms_mt('contact-inbox','intake_unverified'));
        }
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
            if (in_array($target['state'],['sending','sent'],true)||($automatic&&($target['state']!=='ready'||$progress))) continue;
            if ($action!=='retry' && $key!==$channel) continue;
            $parts=$key==='mail' ? [$record['body']] : $chunks[0];
            while ($target['next']<count($parts)&&(!$automatic||!$progress)) {
                // Preserve pending data, never switch to a different recipient.
                if (!Module::enabled('contact-inbox')||!sps_contact_recipient_allowed(sps_contact_settings(),$key,$target['to'])) break;
                $target['state']='sending';
                // A second attempt can have the same part number and state as
                // the first one. Give every attempt a fresh revision identity.
                $target['attempt']=bin2hex(random_bytes(16));
                cms_contact_write_attempt($file,$record,$id,$target['attempt'],'started');
                $progress=true;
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
        cms_transaction(cms_db(),static function(PDO $db)use($file,$id): void {
            cms_intake_close_inside($db,$id);
            if(!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_delivered_failed'));
        });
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
                if(cms_intake_phase($db,$id)!=='accepted') return 0;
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

// Existing shared worker invokes one unit per round. Failed and claimed
// attempts remain owner-reconciled; no new retry timer or external queue.
function sps_contact_next(?callable $send=null): ?string {
    $send??='sps_contact_send';
    if(cms_db()->inTransaction()||!Module::enabled('contact-inbox')) return null;
    foreach(sps_contact_ready_ids(cms_db()) as $id) {
        $progress=false;
        try {
            sps_contact_process($id,'','retry','',$send,null,true,$progress);
        } catch(Throwable $e) {
            error_log('CMS: contact delivery record unavailable: '.get_class($e));
        }
        if($progress) return 'sent'; // one consumed unit, not a delivery receipt
    }
    return null;
}
