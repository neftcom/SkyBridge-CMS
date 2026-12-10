<?php
// Internal durable operation service. Only registered transactional DB
// operations may execute here; network and filesystem effects need a separate
// reviewed delivery contract, not retries of ambiguous external effects.
require_once __DIR__.'/api.php';
require_once __DIR__.'/operation-events.php';
require_once __DIR__.'/scheduler-system.php';
require_once dirname(__DIR__).'/database/adapter.php';

function cms_scheduler_key(string $value): string {
    if (!preg_match('/^[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid scheduler identity.');
    return $value;
}
function cms_scheduler_transaction(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Scheduler transaction required.');
}
function cms_scheduler_definition(string $operation,array $input,int $repeatSeconds=0): array {
    $def=cms_core_api_definitions()[$operation]??null;
    if (!$def||($def['transport']??null)!=='background_db'||$def['effect']!=='write'||$def['access']!=='account'||!isset($def['authorize']))
        throw new InvalidArgumentException('Operation is not a transactional background action.');
    if ($repeatSeconds<0||($repeatSeconds>0&&($def['repeatable']??false)!==true))
        throw new InvalidArgumentException('Operation does not support recurrence.');
    cms_core_api_input($operation,$input);
    return $def;
}
function cms_scheduler_model(array $row): array {
    return ['job_id'=>$row['job_id'],'operation'=>$row['operation'],'state'=>$row['operation']==='calculation.batch'&&$row['last_result_json']==='{"payload_purged":true}'?'purged':((int)$row['paused']===1?'paused':$row['state']),'execute_at'=>(int)$row['execute_at'],
        'available_at'=>(int)$row['available_at'],'attempts'=>(int)$row['attempts'],'revision'=>(int)$row['revision'],
        'repeat_seconds'=>(int)$row['repeat_seconds'],'occurrence_at'=>(int)($row['occurrence_at']??$row['execute_at']),
        'last_result'=>$row['last_result_json']===null?null:json_decode($row['last_result_json'],true,32,JSON_THROW_ON_ERROR)];
}
// Shared reservation writer for transactional operations and pure batches.
// The caller validates the operation and owns any dependent rows, which
// must be inserted in the same transaction. The exact payload is immutable.
function cms_scheduler_reserve_inside(PDO $db,int $actor,string $requestKey,string $operation,string $json,int $executeAt,int $now,int $repeatSeconds,callable $authorize): array {
    cms_scheduler_transaction($db);cms_scheduler_key($requestKey);
    if($actor<1) throw new DomainException('Account unavailable.');
    // Reserve the writer before the idempotency lookup, including first use.
    cms_database_reserve_writer($db,'scheduler');
    $old=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE actor_id=? AND request_key=?',[$actor,$requestKey])->fetch();
    if($old) {
        if($old['operation']!==$operation||$old['input_json']!==$json||(int)$old['execute_at']!==$executeAt||(int)$old['repeat_seconds']!==$repeatSeconds)
            throw new DomainException('Idempotency key already used for a different action.');
        return ['row'=>$old,'created'=>false];
    }
    if($executeAt<=$now||$executeAt>PHP_INT_MAX-$repeatSeconds) throw new InvalidArgumentException('Invalid execution time or recurrence.');
    $authorize();
    $job=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at,repeat_seconds,occurrence_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$job,$actor,$requestKey,$operation,$json,$executeAt,$executeAt,$now,$now,$repeatSeconds,$repeatSeconds>0?$executeAt:null]);
    cms_core_event_append($db,'scheduler.created',$actor,$job,1,$now);
    return ['row'=>cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch(),'created'=>true];
}
function cms_scheduler_enqueue(PDO $db,int $actor,string $requestKey,string $operation,array $input,int $executeAt,int $now,int $repeatSeconds=0): array {
    cms_scheduler_transaction($db);
    $def=cms_scheduler_definition($operation,$input,$repeatSeconds);
    ksort($input,SORT_STRING);$json=json_encode((object)$input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $reserved=cms_scheduler_reserve_inside($db,$actor,$requestKey,$operation,$json,$executeAt,$now,$repeatSeconds,
        static fn()=>($def['authorize'])($db,$actor,$input,$executeAt));
    return cms_scheduler_model($reserved['row']);
}
function cms_scheduler_list(PDO $db,int $actor): array {
    $rows=cms_query($db,"SELECT * FROM core_scheduled_operations WHERE actor_id=? AND operation NOT IN ('document.pdf.prepare','document.pdf.inspect') ORDER BY created_at DESC,job_id",[$actor])->fetchAll();
    return array_map('cms_scheduler_model',$rows);
}
// One optimistic transition for cancellation, pause and resume. A pause
// revokes a leased worker; the original scheduled time and retry are retained.
// The internal document owner service opts in; the public account API never does.
function cms_scheduler_control(PDO $db,int $actor,string $job,int $revision,int $now,string $action,bool $documentOwnerControl=false): array {
    cms_scheduler_transaction($db);cms_scheduler_key($job);
    $event=match($action) {'cancel'=>'scheduler.cancelled','pause'=>'scheduler.paused','resume'=>'scheduler.resumed',default=>throw new InvalidArgumentException('Unknown scheduler control.')};
    cms_query($db,'UPDATE core_scheduled_operations SET revision=revision WHERE job_id=? AND actor_id=?',[$job,$actor]);
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=? AND actor_id=?',[$job,$actor])->fetch();
    if (!$row) throw new DomainException('Scheduled operation unavailable.');
    if (in_array($row['operation'],['document.pdf.prepare','document.pdf.inspect'],true)) {
        if (!$documentOwnerControl) throw new DomainException('Document preparation requires its internal owner service.');
        require_once __DIR__.'/document-prepare-job.php';
        cms_document_prepare_owner($db,$actor);
    }
    $current=(int)$row['revision'];$paused=(int)$row['paused']===1;
    if ($current-1===$revision&&cms_query($db,'SELECT 1 FROM core_operation_events WHERE subject=? AND revision=? AND kind=? LIMIT 1',[$job,$current,$event])->fetchColumn()!==false)
        return cms_scheduler_model($row);
    if ($current!==$revision||!in_array($row['state'],['queued','leased'],true)||($action==='pause'&&$paused)||($action==='resume'&&!$paused))
        throw new DomainException('Scheduled operation changed.');
    if ($action==='resume') {
        if($row['operation']==='calculation.batch') {
            require_once __DIR__.'/calculations.php';
            cms_calculation_authorize_run($db,$row);
        } elseif ($row['operation']==='document.pdf.prepare') {
            cms_document_prepare_authorize_inside($db,$actor,cms_document_prepare_row_plan($row));
        } elseif ($row['operation']==='document.pdf.inspect') {
            require_once __DIR__.'/document-inspect-job.php';
            cms_document_prepare_authorize_inside($db,$actor,cms_document_inspect_row_input($row));
        } else {
            $input=json_decode($row['input_json'],true,32,JSON_THROW_ON_ERROR);
            $def=cms_scheduler_definition($row['operation'],$input,(int)$row['repeat_seconds']);
            ($def['authorize'])($db,$actor,$input,max($now,(int)($row['occurrence_at']??$row['execute_at'])));
        }
    }
    $state=$action==='cancel'?'cancelled':'queued';$failure=$action==='cancel'?'cancelled':$row['failure'];
    if (cms_query($db,'UPDATE core_scheduled_operations SET state=?,paused=?,failure=?,lease_token=NULL,lease_until=NULL,revision=revision+1,updated_at=CASE WHEN updated_at>=? THEN updated_at ELSE ? END WHERE job_id=? AND revision=?',
        [$state,$action==='pause'?1:0,$failure,$now,$now,$job,$revision])->rowCount()!==1) throw new DomainException('Scheduled operation changed.');
    cms_core_event_append($db,$event,$actor,$job,$revision+1,$now);
    return cms_scheduler_model(cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch());
}
function cms_scheduler_cancel(PDO $db,int $actor,string $job,int $revision,int $now): array {
    return cms_scheduler_control($db,$actor,$job,$revision,$now,'cancel');
}
// Fixed-rate UTC recurrence. Coalesce missed ticks into one actual execution;
// do not issue a burst of repeated writes after a host has been offline.
function cms_scheduler_next_occurrence(int $occurrence,int $period,int $now): int {
    if ($occurrence<1||$period<1) throw new InvalidArgumentException('Invalid recurrence.');
    $base=max($now,$occurrence);$delta=$period-(($base-$occurrence)%$period);
    if ($base>PHP_INT_MAX-$delta) throw new DomainException('Recurrence exceeds timestamp range.');
    return $base+$delta;
}
// SQLite serializes the single claim UPDATE, including expired leases. No
// read-then-write race and no reuse of an old worker's lease token.
function cms_scheduler_claim(PDO $db,int $now,int $leaseSeconds): ?array {
    cms_scheduler_transaction($db);
    if ($now<0||$leaseSeconds<1||$leaseSeconds>PHP_INT_MAX-$now) throw new InvalidArgumentException('Invalid lease.');
    $token=bin2hex(random_bytes(16));
    $stmt=cms_query($db,"UPDATE core_scheduled_operations SET state='leased',lease_token=?,lease_until=?,attempts=attempts+1,revision=revision+1,failure=NULL,updated_at=CASE WHEN updated_at>=? THEN updated_at ELSE ? END
        WHERE job_id=(SELECT job_id FROM core_scheduled_operations WHERE (state='queued' AND paused=0 AND available_at<=?) OR (state='leased' AND lease_until<=? AND available_at<=?) ORDER BY available_at,created_at,job_id LIMIT 1)
        RETURNING *",[$token,$now+$leaseSeconds,$now,$now,$now,$now,$now]);
    $row=$stmt->fetch();$stmt->closeCursor();
    if ($row) cms_core_event_append($db,'scheduler.claimed',$row['actor_id']===null?null:(int)$row['actor_id'],$row['job_id'],(int)$row['revision'],$now);
    return $row?:null;
}
// Acquire the database write lock before reading or authorizing the action.
// A token is valid only for the claimed job; stale workers cannot act.
function cms_scheduler_lock_claim(PDO $db,string $job,string $token,int $now): ?array {
    cms_scheduler_transaction($db);cms_scheduler_key($job);cms_scheduler_key($token);
    if (cms_query($db,"UPDATE core_scheduled_operations SET updated_at=CASE WHEN updated_at>=? THEN updated_at ELSE ? END WHERE job_id=? AND state='leased' AND paused=0 AND lease_token=? AND lease_until>? AND available_at<=?",[$now,$now,$job,$token,$now,$now])->rowCount()!==1) return null;
    return cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch()?:null;
}
function cms_scheduler_finish(PDO $db,array $row,string $state,int $now,?array $result=null,bool $yield=false): void {
    cms_scheduler_transaction($db);
    if (!in_array($state,['completed','denied','queued'],true)) throw new LogicException('Invalid scheduler outcome.');
    $calculation=$row['operation']==='calculation.batch'&&$row['actor_id']!==null&&(int)$row['repeat_seconds']===0;
    $document=$row['operation']==='document.pdf.prepare'&&$row['actor_id']!==null&&(int)$row['repeat_seconds']===0;
    if ($yield&&($state!=='queued'||!($calculation||$document||cms_scheduler_system_identity($row)))) throw new LogicException('Operation cannot yield.');
    $retry=$state==='queued'&&!$yield;$recur=$state==='completed'&&(int)$row['repeat_seconds']>0;
    $failure=$retry?'retry':($state==='denied'?'denied':null);
    $occurrence=$row['occurrence_at'];$available=(int)$row['available_at'];$attempts=(int)$row['attempts'];
    if ($yield) {
        $available=max($now,(int)($occurrence??$row['execute_at']));$attempts=0;
    } elseif ($recur) {
        $occurrence=cms_scheduler_next_occurrence((int)$occurrence,(int)$row['repeat_seconds'],$now);
        $available=$occurrence;$attempts=0;
    } elseif ($retry) {
        // Backoff is a delay policy, not a limit on the number of attempts.
        $delay=min(3600,2**min(12,$attempts));
        $available=max((int)($occurrence??$row['execute_at']),$now>PHP_INT_MAX-$delay?PHP_INT_MAX:$now+$delay);
    }
    $json=$result===null?null:json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if (cms_query($db,"UPDATE core_scheduled_operations SET state=?,available_at=?,occurrence_at=?,attempts=?,failure=?,lease_token=NULL,lease_until=NULL,
        last_result_json=coalesce(?,last_result_json),revision=revision+1,updated_at=CASE WHEN updated_at>=? THEN updated_at ELSE ? END
        WHERE job_id=? AND state='leased' AND lease_token=? AND revision=?",[$recur?'queued':$state,$available,$occurrence,$attempts,$failure,$json,$now,$now,$row['job_id'],$row['lease_token'],(int)$row['revision']])->rowCount()!==1)
        throw new DomainException('Scheduled operation lease lost.');
    cms_core_event_append($db,'scheduler.'.($yield?'yielded':($recur?'recurred':($retry?'retry':$state))),$row['actor_id']===null?null:(int)$row['actor_id'],$row['job_id'],(int)$row['revision']+1,$now);
}
// Used solely by the verified private database snapshot writer, on its
// disposable copy. Pure calculation steps may be recomputed, not external
// effects. Reuse the common yield transition and journal; never touch live
// jobs, non-calculation leases or already paused/terminal calculations.
function cms_scheduler_snapshot_calculations_inside(PDO $db,int $now): int {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);
    if($now<1) throw new InvalidArgumentException('Invalid snapshot time.');
    $rows=cms_query($db,"SELECT * FROM core_scheduled_operations
        WHERE operation='calculation.batch' AND state='leased' AND actor_id IS NOT NULL AND repeat_seconds=0
        ORDER BY job_id")->fetchAll();
    foreach($rows as $row) cms_scheduler_finish($db,$row,'queued',$now,null,true);
    return count($rows);
}
// Both the domain write and completion receipt commit together. On any
// failure the entire operation transaction rolls back before retry/denial.
function cms_scheduler_run_claim(PDO $db,string $job,string $token): string {
    $op=cms_query($db,'SELECT operation FROM core_scheduled_operations WHERE job_id=? AND lease_token=?',[$job,$token])->fetchColumn();
    if (is_string($op)&&str_starts_with($op,'system.')) return cms_scheduler_system_run_claim($db,$job,$token);
    if($op==='calculation.batch') {require_once __DIR__.'/calculations.php';return cms_calculation_run_claim($db,$job,$token);}
    if($op==='document.pdf.prepare') {require_once __DIR__.'/document-prepare-worker.php';return cms_document_prepare_run_claim($db,$job,$token);}
    if($op==='document.pdf.inspect') {require_once __DIR__.'/document-inspect-worker.php';return cms_document_inspect_run_claim($db,$job,$token);}
    try {
        return cms_transaction($db,static function(PDO $db) use($job,$token): string {
            $now=time();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
            if ($row===null) return 'stale';
            if ($row['actor_id']===null) throw new DomainException('Account unavailable.');
            $actor=(int)$row['actor_id'];$operation=$row['operation'];
            $input=json_decode($row['input_json'],true,32,JSON_THROW_ON_ERROR);
            $def=cms_scheduler_definition($operation,$input,(int)$row['repeat_seconds']);
            require_once __DIR__.'/login-policy.php';
            if (!cms_login_public_accounts((object)cms_site_config($db))) throw new DomainException('Account operations disabled.');
            ($def['authorize'])($db,$actor,$input,$now);
            $result=cms_core_api_dispatch($def,[$input],CmsCoreApiContext::background($db),$db,$actor)[0];
            // Retain results only for an explicitly reviewed public projection.
            cms_scheduler_finish($db,$row,'completed',time(),($def['retain_result']??false)===true?$result:null);return 'completed';
        });
    } catch(Throwable $e) {
        $terminal=$e instanceof DomainException||$e instanceof InvalidArgumentException;
        error_log('CMS: scheduled operation failed: '.get_class($e));
        return cms_transaction($db,static function(PDO $db) use($job,$token,$terminal): string {
            $now=time();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
            if ($row===null) return 'stale';
            cms_scheduler_finish($db,$row,$terminal?'denied':'queued',$now);
            return $terminal?'denied':'retry';
        });
    }
}
// Scheduled transitions are type-level moderation, not placement grants.
// Drafts are not part of a moderator's public/pending queue: only their
// author may schedule a draft, and the same moderation permission is required.
function cms_scheduler_content_authorize(PDO $db,int $actor,array $input,string $target,int $at): array {
    require_once __DIR__.'/content-management.php';
    $type=cms_content_key($input['type_key']);
    cms_content_access_require($db,$actor,$type,'moderate');
    $entry=cms_content_manage_entry($db,$type,$input['entry_id']);
    if ((int)$entry['revision']!==$input['revision']) throw new DomainException('Material changed.');
    if ($target==='archived') {
        if ($entry['state']!=='published') throw new DomainException('Published material changed.');
    } elseif ($target==='published') {
        if (!in_array($entry['state'],['draft','pending','archived'],true)||
            ($entry['state']==='draft'&&(int)$entry['author_id']!==$actor))
            throw new DomainException('Material unavailable for publication.');
        // Preserve the material's existing not-before date; scheduling must
        // never bypass the publication embargo or report an early success.
        if ((int)$entry['publish_at']>$at) throw new DomainException('Publication date not reached.');
    } else throw new LogicException('Unknown scheduled transition.');
    return $entry;
}
function cms_scheduler_archive_authorize(PDO $db,int $actor,array $input,?int $at=null): array {
    return cms_scheduler_content_authorize($db,$actor,$input,'archived',$at??time());
}
function cms_scheduler_publish_authorize(PDO $db,int $actor,array $input,?int $at=null): array {
    return cms_scheduler_content_authorize($db,$actor,$input,'published',$at??time());
}
function cms_scheduler_content_transition(PDO $db,int $actor,array $input,string $target): array {
    cms_scheduler_transaction($db);
    $now=time();$entry=cms_scheduler_content_authorize($db,$actor,$input,$target,$now);
    $post=['entry_id'=>$entry['entry_id'],'revision'=>(int)$entry['revision'],'state'=>$target==='archived'?'hidden':$target];
    if ($entry['discussion_closed']) $post['discussion_closed']=1;
    // The existing writer validates current required values, type and HTML,
    // advances the material revision and appends its ordinary history.
    cms_content_moderate($db,'entry',$post);
    $revision=(int)$entry['revision']+1;
    cms_core_event_append($db,'content.'.$target,$actor,$entry['entry_id'],$revision,$now);
    return ['entry_id'=>$entry['entry_id'],'revision'=>$revision,'state'=>$target];
}
function cms_scheduler_archive(PDO $db,int $actor,array $input): array {
    return cms_scheduler_content_transition($db,$actor,$input,'archived');
}
function cms_scheduler_publish(PDO $db,int $actor,array $input): array {
    return cms_scheduler_content_transition($db,$actor,$input,'published');
}
// Public event observation is repeatable without changing a subscriber's
// cursor or pretending that an external notification was delivered.
function cms_scheduler_observe_authorize(PDO $db,int $actor,array $input,int $at): void {
    require_once __DIR__.'/access.php';
    if (!isset(cms_core_event_catalog()[$input['kind']])) throw new InvalidArgumentException('Unsupported event observation.');
    if (!cms_access_current($db,$actor)||cms_access_owner($db,$actor)) throw new DomainException('Account unavailable.');
}
function cms_scheduler_observe(PDO $db,int $actor,array $input): array {
    cms_scheduler_transaction($db);cms_scheduler_observe_authorize($db,$actor,$input,time());
    return ['kind'=>$input['kind'],'generation'=>cms_core_event_generation($db,$input['kind']),'observed_at'=>time()];
}
