<?php
// Common private receipt protocol for trusted external-I/O adapters.
// The adapter reserves its own durable row before I/O, then commits the
// domain result and terminal event together. Failed/expired requests must
// not be automatically retried: the provider may already have acted.
require_once __DIR__.'/operation-events.php';
function cms_external_receipt_subject(string $adapter,string $scope,int|string $item): string {
    $valid=match($adapter) {
        'ai-chat.member','ai-chat.guest'=>cms_core_event_detail_id($scope)&&is_int($item)&&$item>0,
        'contact-inbox.delivery'=>cms_core_event_detail_id($scope)&&cms_core_event_detail_id($item),
        'telegram.assistant','news-digest.selection','news-digest.draft'=>cms_core_event_detail_id($scope,64)&&cms_core_event_detail_id($item),
        'content.delivery'=>preg_match('/^c-[a-f0-9]{32}$/D',$scope)===1&&cms_core_event_detail_id($item),
        default=>false
    };
    if (!$valid) throw new InvalidArgumentException('Invalid external operation identity.');
    return hash('sha256',$adapter.'/'.$scope.'/'.$item);
}
function cms_external_receipt_inside(PDO $db,string $adapter,string $scope,int|string $item,?int $actor,string $phase,int $now): void {
    if (($adapter==='ai-chat.member'&&($actor===null||$actor<1))||($adapter!=='ai-chat.member'&&$actor!==null))
        throw new InvalidArgumentException('Invalid external operation actor.');
    $revision=match($phase) {'started'=>1,'completed','failed','expired','cancelled','abandoned'=>2,default=>throw new InvalidArgumentException('Invalid external operation phase.')};
    // No prompt, response, request key, token, or resource label is journaled.
    cms_core_event_append($db,'external.'.$phase,$actor,cms_external_receipt_subject($adapter,$scope,$item),$revision,$now);
}

// The journal, not the domain pointer, owns the durable execution phase.
function cms_external_attempt_phase(PDO $db,string $adapter,string $scope,int|string $item): ?string {
    $subject=cms_external_receipt_subject($adapter,$scope,$item);
    $phase=cms_query($db,"SELECT kind FROM core_operation_events WHERE subject=? AND kind GLOB 'external.*' ORDER BY event_id DESC LIMIT 1",[$subject])->fetchColumn();
    return $phase===false?null:substr($phase,9);
}
// Execute only a freshly reserved, exclusively claimed attempt. The caller
// supplies domain authorization, input and transport; the common worker owns
// the claim and transactional completion. A lost/ambiguous attempt is never
// dispatched again. A null failure callback deliberately retains the pending
// delivery for reconciliation (e.g. publication or contact dispatch).
function cms_external_run_reserved(PDO $db,string $adapter,string $scope,int|string $item,?int $actor,
    callable $guard,callable $prepare,callable $transport,callable $finish,?callable $fail=null): mixed {
    if ($db->inTransaction()) throw new LogicException('External transport requires an idle database.');
    $subject=cms_external_receipt_subject($adapter,$scope,$item);
    if (!cms_transaction($db,static fn(PDO $db)=>cms_core_external_claim_inside($db,$subject,$actor,time())))
        throw new DomainException('External attempt unavailable or already claimed.');
    try {
        $guard();$input=$prepare();$guard();
        if ($db->inTransaction()) throw new LogicException('External preparation left an active transaction.');
        $result=$transport($input);
        if ($db->inTransaction()) throw new LogicException('External transport left an active transaction.');
        return cms_transaction($db,static function(PDO $db) use($guard,$finish,$result) {
            $guard();return $finish($result);
        });
    } catch(Throwable $e) {
        if ($fail!==null&&!$db->inTransaction()) $fail();
        throw $e;
    }
}
