<?php
// Internal durable operation service. Only registered transactional DB
// operations may execute here; network and filesystem effects need a separate
// reviewed delivery contract, not retries of ambiguous external effects.
require_once __DIR__.'/api.php';

function cms_scheduler_key(string $value): string {
    if (!preg_match('/^[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid scheduler identity.');
    return $value;
}
function cms_scheduler_transaction(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Scheduler transaction required.');
}
function cms_core_event_append(PDO $db,string $kind,?int $actor,string $subject,int $revision,int $now): void {
    cms_scheduler_transaction($db);
    $valid=match($kind) {
        'types.rules.changed'=>preg_match('/^[a-z][a-z0-9_-]*$/D',$subject)===1,
        'placements.submission.changed'=>preg_match('/^[1-9][0-9]*$/D',$subject)===1,
        'content.archived','content.published'=>preg_match('/^c-[a-f0-9]{32}$/D',$subject)===1,
        'scheduler.created','scheduler.claimed','scheduler.retry','scheduler.cancelled','scheduler.completed','scheduler.denied'=>preg_match('/^[a-f0-9]{32}$/D',$subject)===1,
        default=>false
    };
    if (!$valid||$revision<1||$now<0||($actor!==null&&$actor<1)) throw new InvalidArgumentException('Invalid event identity.');
    cms_query($db,'INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES(?,?,?,?,?)',[$kind,$actor,$subject,$revision,$now]);
}
function cms_scheduler_definition(string $operation,array $input): array {
    $def=cms_core_api_definitions()[$operation]??null;
    if (!$def||($def['transport']??null)!=='background_db'||$def['effect']!=='write'||$def['access']!=='account'||!isset($def['authorize']))
        throw new InvalidArgumentException('Operation is not a transactional background action.');
    cms_core_api_input($operation,$input);
    return $def;
}
function cms_scheduler_model(array $row): array {
    return ['job_id'=>$row['job_id'],'operation'=>$row['operation'],'state'=>$row['state'],'execute_at'=>(int)$row['execute_at'],
        'available_at'=>(int)$row['available_at'],'attempts'=>(int)$row['attempts'],'revision'=>(int)$row['revision']];
}
function cms_scheduler_enqueue(PDO $db,int $actor,string $requestKey,string $operation,array $input,int $executeAt,int $now): array {
    cms_scheduler_transaction($db);cms_scheduler_key($requestKey);
    $def=cms_scheduler_definition($operation,$input);
    ksort($input,SORT_STRING);$json=json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $old=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE actor_id=? AND request_key=?',[$actor,$requestKey])->fetch();
    if ($old) {
        if ($old['operation']!==$operation||$old['input_json']!==$json||(int)$old['execute_at']!==$executeAt)
            throw new DomainException('Idempotency key already used for a different action.');
        return cms_scheduler_model($old);
    }
    if ($executeAt<=$now) throw new InvalidArgumentException('Execution time must be in the future.');
    ($def['authorize'])($db,$actor,$input,$executeAt);
    $job=bin2hex(random_bytes(16));
    cms_query($db,'INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)',
        [$job,$actor,$requestKey,$operation,$json,$executeAt,$executeAt,$now,$now]);
    cms_core_event_append($db,'scheduler.created',$actor,$job,1,$now);
    return cms_scheduler_model(cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch());
}
function cms_scheduler_list(PDO $db,int $actor): array {
    $rows=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE actor_id=? ORDER BY created_at DESC,job_id',[$actor])->fetchAll();
    return array_map('cms_scheduler_model',$rows);
}
function cms_scheduler_cancel(PDO $db,int $actor,string $job,int $revision,int $now): array {
    cms_scheduler_transaction($db);cms_scheduler_key($job);
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=? AND actor_id=?',[$job,$actor])->fetch();
    if (!$row) throw new DomainException('Scheduled operation unavailable.');
    if ($row['state']==='cancelled'&&(int)$row['revision']===$revision+1) return cms_scheduler_model($row);
    if ((int)$row['revision']!==$revision||!in_array($row['state'],['queued','leased'],true)) throw new DomainException('Scheduled operation changed.');
    if (cms_query($db,"UPDATE core_scheduled_operations SET state='cancelled',failure='cancelled',lease_token=NULL,lease_until=NULL,revision=revision+1,updated_at=max(updated_at,?) WHERE job_id=? AND revision=?",[$now,$job,$revision])->rowCount()!==1)
        throw new DomainException('Scheduled operation changed.');
    cms_core_event_append($db,'scheduler.cancelled',$actor,$job,$revision+1,$now);
    return cms_scheduler_model(cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch());
}
// SQLite serializes the single claim UPDATE, including expired leases. No
// read-then-write race and no reuse of an old worker's lease token.
function cms_scheduler_claim(PDO $db,int $now,int $leaseSeconds): ?array {
    cms_scheduler_transaction($db);
    if ($now<0||$leaseSeconds<1||$leaseSeconds>PHP_INT_MAX-$now) throw new InvalidArgumentException('Invalid lease.');
    $token=bin2hex(random_bytes(16));
    $stmt=cms_query($db,"UPDATE core_scheduled_operations SET state='leased',lease_token=?,lease_until=?,attempts=attempts+1,revision=revision+1,failure=NULL,updated_at=max(updated_at,?)
        WHERE job_id=(SELECT job_id FROM core_scheduled_operations WHERE (state='queued' AND available_at<=?) OR (state='leased' AND lease_until<=?) ORDER BY available_at,created_at,job_id LIMIT 1)
        RETURNING *",[$token,$now+$leaseSeconds,$now,$now,$now]);
    $row=$stmt->fetch();$stmt->closeCursor();
    if ($row) cms_core_event_append($db,'scheduler.claimed',$row['actor_id']===null?null:(int)$row['actor_id'],$row['job_id'],(int)$row['revision'],$now);
    return $row?:null;
}
// Acquire the database write lock before reading or authorizing the action.
// A token is valid only for the claimed job; stale workers cannot act.
function cms_scheduler_lock_claim(PDO $db,string $job,string $token,int $now): ?array {
    cms_scheduler_transaction($db);cms_scheduler_key($job);cms_scheduler_key($token);
    if (cms_query($db,"UPDATE core_scheduled_operations SET updated_at=max(updated_at,?) WHERE job_id=? AND state='leased' AND lease_token=? AND lease_until>? AND available_at<=?",[$now,$job,$token,$now,$now])->rowCount()!==1) return null;
    return cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch()?:null;
}
function cms_scheduler_finish(PDO $db,array $row,string $state,int $now): void {
    cms_scheduler_transaction($db);
    if (!in_array($state,['completed','denied','queued'],true)) throw new LogicException('Invalid scheduler outcome.');
    $retry=$state==='queued';$failure=$retry?'retry':($state==='denied'?'denied':null);
    // Exponential backoff capped at one hour is a delay policy, not a cap
    // on attempts or task count. The owner may cancel a repeatedly failing job.
    $available=$retry?max((int)$row['execute_at'],$now+min(3600,2**min(12,(int)$row['attempts']))):(int)$row['available_at'];
    if (cms_query($db,"UPDATE core_scheduled_operations SET state=?,available_at=?,failure=?,lease_token=NULL,lease_until=NULL,revision=revision+1,updated_at=max(updated_at,?)
        WHERE job_id=? AND state='leased' AND lease_token=? AND revision=?",[$state,$available,$failure,$now,$row['job_id'],$row['lease_token'],(int)$row['revision']])->rowCount()!==1)
        throw new DomainException('Scheduled operation lease lost.');
    cms_core_event_append($db,'scheduler.'.($retry?'retry':$state),$row['actor_id']===null?null:(int)$row['actor_id'],$row['job_id'],(int)$row['revision']+1,$now);
}
// Both the domain write and completion receipt commit together. On any
// failure the entire operation transaction rolls back before retry/denial.
function cms_scheduler_run_claim(PDO $db,string $job,string $token): string {
    try {
        return cms_transaction($db,static function(PDO $db) use($job,$token): string {
            $now=time();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
            if ($row===null) return 'stale';
            if ($row['actor_id']===null) throw new DomainException('Account unavailable.');
            $actor=(int)$row['actor_id'];$operation=$row['operation'];
            $input=json_decode($row['input_json'],true,32,JSON_THROW_ON_ERROR);
            $def=cms_scheduler_definition($operation,$input);
            require_once __DIR__.'/login-policy.php';
            if (!cms_login_public_accounts((object)cms_site_config($db))) throw new DomainException('Account operations disabled.');
            ($def['authorize'])($db,$actor,$input,$now);
            cms_core_api_dispatch($def,[$input],CmsCoreApiContext::background($db),$db,$actor);
            cms_scheduler_finish($db,$row,'completed',$now);return 'completed';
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
