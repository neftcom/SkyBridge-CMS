<?php
// The journal is internal. Subscriptions expose only registered projections,
// never raw journal rows, subjects, actor identities or private event counts.
function cms_core_event_catalog(): array {
    return ['public.catalog.changed'=>1];
}
function cms_core_event_subscriptions(array $uses,$value): array {
    if (!is_array($value)||!$value||!in_array('events',$uses,true))
        throw new InvalidArgumentException('Event subscriptions require the events service.');
    $catalog=cms_core_event_catalog();
    foreach($value as $kind=>$version)
        if (!is_string($kind)||!isset($catalog[$kind])||$catalog[$kind]!==$version)
            throw new InvalidArgumentException('Unsupported event subscription.');
    return $value;
}
// Domain receipt details are selected by operation, not by an arbitrary
// caller-supplied payload. Values originate in the already validated writer.
function cms_core_event_detail_fields(string $kind): ?array {
    return match($kind) {
        'project.create','project.metadata'=>['visibility'],
        'project.role.save'=>['role_id','before','after'],
        'project.role.delete'=>['role_id','before'],
        'project.member.invite'=>['account_id','roles'],
        'project.member.accept'=>['roles'],
        'project.member.roles'=>['account_id','before','after'],
        'project.member.remove','project.member.leave','project.owner.offer'=>['account_id'],
        'project.owner.accept','project.owner.decline'=>['previous_owner'],
        'project.owner.recovered','file.owner.recovered'=>['account_id'],
        'project.account.removed'=>['account_id','source'],
        'project.member.decline','project.owner.cancel','project.archive','project.restore','project.archive.detach','file.workspace.create'=>[],
        'file.node.create'=>['node_id','parent_id','kind','version','bytes','sha256','mime'],
        'file.file.save'=>['node_id','version','bytes','sha256','mime'],
        'file.node.move'=>['node_id','from_parent','to_parent','from_scope','to_scope','old_policy','destination_policy'],
        'file.node.delete','file.node.restore'=>['node_id'],
        'file.node.purge'=>['node_id','nodes'],
        'file.node.copy'=>['node_id','source_workspace','source_node','parent_id','nodes','bytes'],
        'file.policy.write'=>['scope_id','before','after'],
        'file.account.removed'=>['account_id','scopes'],
        'file.owner.archived'=>['account_id'],
        default=>null
    };
}
// Receipts contain only logical IDs, permission sets, revisions and hashes.
// A structured policy snapshot is allowed, but not names, paths, source bytes
// or arbitrary nested JSON. Historical values are validated structurally,
// never against the *current* permission catalog (a revoked grant is history).
function cms_core_event_detail_id($value,int $length=32,bool $empty=false): bool {
    return is_string($value)&&(($empty&&$value==='')||strlen($value)===$length&&preg_match('/^[a-f0-9]+$/D',$value)===1);
}
function cms_core_event_detail_key($value): bool {
    return is_string($value)&&preg_match('/^[a-z0-9][a-z0-9._-]*$/D',$value)===1;
}
function cms_core_event_detail_list($value,callable $check): bool {
    if (!is_array($value)||!array_is_list($value)) return false;
    foreach($value as $item) if (!$check($item)) return false;
    return true;
}
function cms_core_event_detail_policy($value): bool {
    if (!is_array($value)||count($value)!==3||array_diff(array_keys($value),['public_mask','registered_mask','grants'])) return false;
    if (!is_int($value['public_mask'])||$value['public_mask']<0||$value['public_mask']>3||
        !is_int($value['registered_mask'])||$value['registered_mask']<0||$value['registered_mask']>63) return false;
    return cms_core_event_detail_list($value['grants'],static function($g): bool {
        if (!is_array($g)||count($g)!==6||array_diff(array_keys($g),['principal','account_id','site_group_id','project_group_id','role_id','mask'])||
            !is_int($g['account_id'])||$g['account_id']<0||!is_int($g['mask'])||$g['mask']<1||$g['mask']>127) return false;
        $a=$g['account_id'];$s=$g['site_group_id'];$p=$g['project_group_id'];$r=$g['role_id'];
        return match($g['principal']) {
            'account'=>$a>0&&$s===''&&$p===''&&$r==='',
            'site_group'=>$a===0&&cms_core_event_detail_key($s)&&$p===''&&$r==='',
            'project_group'=>$a===0&&$s===''&&cms_core_event_detail_id($p)&&$r==='',
            'project_role'=>$a===0&&$s===''&&cms_core_event_detail_id($p)&&cms_core_event_detail_key($r),
            default=>false
        };
    });
}
function cms_core_event_detail_valid(string $kind,array $detail,?array $fields): bool {
    if ($fields===null) return $detail===[];
    if ($kind==='file.node.create'&&($detail['kind']??null)==='folder') $fields=['node_id','parent_id','kind'];
    if (count($detail)!==count($fields)||array_diff(array_keys($detail),$fields)) return false;
    foreach($detail as $key=>$value) {
        $valid=match($key) {
            'visibility'=>in_array($value,['private','public'],true),
            'role_id'=>cms_core_event_detail_key($value),
            'roles'=>cms_core_event_detail_list($value,'cms_core_event_detail_key'),
            'account_id','previous_owner','version','nodes'=>is_int($value)&&$value>0,
            'bytes'=>is_int($value)&&$value>=0,
            'source'=>$value==='core.account.delete',
            'node_id','scope_id','from_scope','to_scope','source_workspace','source_node'=>cms_core_event_detail_id($value),
            'parent_id','from_parent','to_parent'=>cms_core_event_detail_id($value,32,true),
            'kind'=>in_array($value,['folder','file'],true),
            'sha256'=>cms_core_event_detail_id($value,64),
            'mime'=>in_array($value,['text/plain','application/octet-stream'],true),
            'scopes'=>cms_core_event_detail_list($value,'cms_core_event_detail_id'),
            'old_policy','destination_policy'=>$value===null||cms_core_event_detail_policy($value),
            'before','after'=>$kind==='file.policy.write'?cms_core_event_detail_policy($value):cms_core_event_detail_list($value,'cms_core_event_detail_key'),
            default=>false
        };
        if (!$valid) return false;
    }
    return true;
}
function cms_core_event_append(PDO $db,string $kind,?int $actor,string $subject,int $revision,int $now,array $detail=[]): void {
    if (!$db->inTransaction()) throw new LogicException('Event transaction required.');
    // Public generation is independent from private event IDs. Allocation
    // and append share one statement, even with concurrent writers.
    if ($kind==='public.catalog.changed') {
        if ($actor!==null||$subject!=='catalog'||$revision!==0||$now<0||$detail) throw new InvalidArgumentException('Invalid catalog event.');
        cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at)
            SELECT 'public.catalog.changed',NULL,'catalog',coalesce((SELECT revision FROM core_operation_events WHERE kind='public.catalog.changed' ORDER BY event_id DESC LIMIT 1),0)+1,?",[$now]);
        return;
    }
    $fields=cms_core_event_detail_fields($kind);
    $valid=match($kind) {
        'ai.api.read.completed','ai.api.read.failed'=>preg_match('~^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/[a-z][a-z0-9]*(?:-[a-z0-9]+)*/(?:[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+|module\.[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\.[a-z][a-z0-9_]*)/[a-f0-9]{32}$~D',$subject)===1,
        'external.started','external.completed','external.failed','external.expired','external.cancelled','external.abandoned'=>cms_core_event_detail_id($subject,64),
        'intake.accepted','intake.closed'=>$actor===null&&cms_core_event_detail_id($subject,64)&&$revision===($kind==='intake.accepted'?1:2),
        'types.rules.changed'=>preg_match('/^[a-z][a-z0-9_-]*$/D',$subject)===1,
        'placements.submission.changed','placements.sources.changed','document.placement.finalized','document.placement.removed'=>preg_match('/^[1-9][0-9]*$/D',$subject)===1,
        'content.archived','content.published','document.material.finalized'=>preg_match('/^c-[a-f0-9]{32}$/D',$subject)===1,
        'document.page.finalized','document.page.removed'=>cms_core_event_detail_id($subject),
        'document.translation.finalized','document.translation.removed'=>cms_core_event_detail_id($subject,64),
        'module.package.committed','scheduler.created','scheduler.claimed','scheduler.retry','scheduler.cancelled','scheduler.completed','scheduler.denied','scheduler.purged','scheduler.paused','scheduler.resumed','scheduler.recurred','scheduler.yielded','scheduler.configured'=>preg_match('/^[a-f0-9]{32}$/D',$subject)===1,
        default=>$fields!==null&&$actor!==null&&preg_match('/^[a-f0-9]{32}$/D',$subject)===1
    };
    if (!$valid||$revision<1||$now<0||($actor!==null&&$actor<1)||!cms_core_event_detail_valid($kind,$detail,$fields))
        throw new InvalidArgumentException('Invalid event identity or detail.');
    $args=[$kind,$actor,$subject,$revision,$now];
    if ($detail) cms_query($db,'INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at,detail_json) VALUES(?,?,?,?,?,?)',
        [...$args,json_encode((object)$detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    else cms_query($db,'INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES(?,?,?,?,?)',$args);
}
// An intake identity is independent of the selected receiver, destination
// and queue row. Keep only a non-content-derived digest in the private
// immutable journal. Never recycle an accepted or explicitly closed ID.
function cms_intake_subject(string $id): string {
    if(!cms_core_event_detail_id($id)) throw new InvalidArgumentException('Invalid intake identity.');
    return hash('sha256','intake.v1/'.$id);
}
function cms_intake_phase(PDO $db,string $id): ?string {
    $kind=cms_query($db,"SELECT kind FROM core_operation_events WHERE subject=? AND kind IN ('intake.accepted','intake.closed') ORDER BY revision DESC LIMIT 1",[cms_intake_subject($id)])->fetchColumn();
    return $kind===false?null:substr($kind,7);
}
// Bounded indexed lookups for queue projections; no per-row journal
// queries or duplicated delivery ledger.
function cms_intake_phases(PDO $db,array $ids): array {
    $subjects=[];foreach($ids as $id) $subjects[cms_intake_subject($id)]=$id;
    $out=[];
    foreach(array_chunk(array_keys($subjects),400) as $keys) {
        $in=implode(',',array_fill(0,count($keys),'?'));
        foreach(cms_query($db,"SELECT subject,max(revision) AS revision FROM core_operation_events
            WHERE subject IN ($in) AND kind IN ('intake.accepted','intake.closed') GROUP BY subject",$keys) as $row)
            $out[$subjects[$row['subject']]]=match((int)$row['revision']){1=>'accepted',2=>'closed',default=>throw new RuntimeException('Invalid intake journal revision.')};
    }
    return $out;
}
function cms_intake_reserve_inside(PDO $db,string $id): void {
    if(!$db->inTransaction()) throw new LogicException('Intake reservation requires writer transaction.');
    require_once __DIR__.'/module-store.php';
    cms_store_reserve_inside($db);
    if(cms_intake_phase($db,$id)!==null) throw new DomainException('Intake identity already accepted or closed.');
    cms_core_event_append($db,'intake.accepted',null,cms_intake_subject($id),1,time());
}
// Explicit owner removal can close even a recovered record with no original
// acceptance evidence. It does not assert that any transmission occurred.
function cms_intake_close_inside(PDO $db,string $id): void {
    if(!$db->inTransaction()) throw new LogicException('Intake closure requires writer transaction.');
    require_once __DIR__.'/module-store.php';
    cms_store_reserve_inside($db);
    if(cms_intake_phase($db,$id)==='closed') return;
    cms_core_event_append($db,'intake.closed',null,cms_intake_subject($id),2,time());
}

// Aggregate writers share CAS and the transactional receipt. A domain can
// supply its own ordered cleanup after a successful CAS and before append.
// This callable is trusted kernel code, never a request or manifest field.
// Atomic single-dispatch claim for a previously committed external reservation.
// Revisions 1/2 remain reservation/terminal receipts; the claim is a private
// execution marker at revision 1. No input, response or token is persisted.
function cms_core_external_reservation_transition_inside(PDO $db,string $subject,?int $actor,int $now,string $phase,?int $cutoff=null): bool {
    if (!$db->inTransaction()||!cms_core_event_detail_id($subject,64)||$now<0||($actor!==null&&$actor<1)||
        !in_array($phase,['claimed','expired'],true)||($phase==='expired'&&($cutoff===null||$cutoff>$now)))
        throw new LogicException('Invalid external reservation transition.');
    // Both dispatch and safe recovery compete for the same unclaimed row.
    // Once claimed, an external request is never recovered as never-sent.
    $q=cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at)
        SELECT ?,s.actor_id,s.subject,?,? FROM core_operation_events s
        WHERE s.subject=? AND s.kind='external.started' AND s.revision=1 AND s.actor_id IS ?
        AND (? IS NULL OR s.occurred_at<=?)
        AND NOT EXISTS(SELECT 1 FROM core_operation_events x WHERE x.subject=s.subject
            AND x.kind GLOB 'external.*' AND x.kind<>'external.started')
        AND (SELECT count(*) FROM core_operation_events d WHERE d.subject=s.subject AND d.kind='external.started')=1",
        ['external.'.$phase,$phase==='claimed'?1:2,$now,$subject,$actor,$cutoff,$cutoff]);
    return $q->rowCount()===1;
}
function cms_core_external_claim_inside(PDO $db,string $subject,?int $actor,int $now): bool {
    return cms_core_external_reservation_transition_inside($db,$subject,$actor,$now,'claimed');
}
function cms_core_resource_revision_inside(PDO $db,string $domain,string $subject,int $actor,int $revision,string $action,array $detail=[],?callable $afterCas=null): array {
    if (!$db->inTransaction()) throw new LogicException('Resource transaction required.');
    [$table,$key]=match($domain) {
        'project'=>['core_project_groups','group_id'],
        'file'=>['core_workspaces','workspace_id'],
        default=>throw new InvalidArgumentException('Unknown resource revision domain.')
    };
    if ($revision<1||$revision===PHP_INT_MAX||$actor<1||!cms_core_event_detail_id($subject)||cms_core_event_detail_fields($domain.'.'.$action)===null)
        throw new InvalidArgumentException('Invalid resource revision.');
    if ($domain==='project') {
        require_once __DIR__.'/membership.php';
        cms_group_record_update_inside($db,'project',$subject,[],$revision,true);
    } elseif (cms_query($db,"UPDATE $table SET revision=revision+1 WHERE $key=? AND revision=?",[$subject,$revision])->rowCount()!==1)
        throw new DomainException('Resource changed.');
    if ($afterCas!==null) $afterCas($db);
    cms_core_event_append($db,$domain.'.'.$action,$actor,$subject,$revision+1,time(),$detail);
    return [$key=>$subject,'revision'=>$revision+1];
}
function cms_core_public_catalog_changed(PDO $db): void {
    cms_core_event_append($db,'public.catalog.changed',null,'catalog',0,time());
}
function cms_core_event_public_material(PDO $db,string $id): bool {
    require_once __DIR__.'/content-query.php';
    return cms_content_has_public_placement($db,$id);
}
// Evaluate the final material after all writes in the transaction. A
// disappearance matters just as much as a newly discoverable address.
// No signal is emitted for a material private both before and after.
function cms_core_event_public_material_changed(PDO $db,string $id,bool $before): void {
    if (!$db->inTransaction()) throw new LogicException('Material event transaction required.');
    if ($before||cms_core_event_public_material($db,$id)) cms_core_public_catalog_changed($db);
}
function cms_core_event_generation(PDO $db,string $kind): int {
    if (!isset(cms_core_event_catalog()[$kind])) throw new InvalidArgumentException('Unsupported event projection.');
    return (int)cms_query($db,'SELECT revision FROM core_operation_events WHERE kind=? ORDER BY event_id DESC LIMIT 1',[$kind])->fetchColumn();
}
// This is an internal server service for trusted installed PHP modules,
// not a user API, an AI grant, or a mechanism for isolating arbitrary PHP.
function cms_module_event_context(PDO $db,string $id): array {
    if (!$db->inTransaction()) throw new LogicException('Subscription transaction required.');
    require_once __DIR__.'/module-lifecycle.php';
    require_once __DIR__.'/module-store.php';
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid module identity.');
    $package=cms_module_package($id);$subscriptions=$package['event_subscriptions']??null;
    if ($subscriptions===null) throw new DomainException('No event subscription.');
    $subscriptions=cms_core_event_subscriptions($package['uses'],$subscriptions);
    $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $state=json_decode($raw===false?cms_store_defaults()['@core/module-state.dat']:$raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($state)||!cms_module_runtime_enabled($id,cms_module_raw_registry(),$state,$db))
        throw new DomainException('Module event subscription unavailable.');
    $key='events/'.$id.'.json';
    $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='private' AND record_key=?",[$key])->fetchColumn();
    $cursors=$raw===false?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($cursors)) throw new RuntimeException('Invalid event cursor record.');
    foreach($cursors as $kind=>$generation)
        if (!is_string($kind)||!is_int($generation)||$generation<0) throw new RuntimeException('Invalid event cursor.');
    return [$subscriptions,$key,$cursors];
}
function cms_module_event_projection(PDO $db,array $subscriptions,array $cursors): array {
    $out=[];
    foreach($subscriptions as $kind=>$version) {
        $generation=cms_core_event_generation($db,$kind);$ack=$cursors[$kind]??0;
        if ($ack>$generation) throw new RuntimeException('Event cursor exceeds the journal.');
        $out[$kind]=['generation'=>$generation,'acknowledged'=>$ack,'pending'=>$generation-$ack];
    }
    return $out;
}
function cms_module_event_inbox(PDO $db,string $id): array {
    $read=static function(PDO $db) use($id): array {
        [$subscriptions,,$cursors]=cms_module_event_context($db,$id);
        return cms_module_event_projection($db,$subscriptions,$cursors);
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
// Acknowledge only the generation actually reviewed. New arrivals remain
// pending. Acknowledgement is not proof of an external network side effect.
function cms_module_event_ack_inside(PDO $db,string $id,string $kind,int $expected,int $through): array {
    if (!$db->inTransaction()) throw new LogicException('Subscription transaction required.');
    if ($expected<0||$through<=$expected) throw new InvalidArgumentException('Invalid event acknowledgement.');
    // Reserve the writer before reading activation and cursor state, also
    // when the first acknowledgement has no existing record.
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
    [$subscriptions,$key,$cursors]=cms_module_event_context($db,$id);
    if (!isset($subscriptions[$kind])) throw new DomainException('Event is not subscribed.');
    $current=cms_module_event_projection($db,$subscriptions,$cursors)[$kind];
    if ($through===$current['acknowledged']) return $current;
    if ($expected!==$current['acknowledged']||$through>$current['generation'])
        throw new DomainException('Event acknowledgement changed.');
    $cursors[$kind]=$through;
    // A private logical record in the existing core record repository,
    // covered by the same database snapshot, not an external queue or file.
    $address=cms_store_address(DR.'/data/private/'.$key);
    if (!$address||$address['space']!=='private'||$address['key']!==$key) throw new LogicException('Invalid event cursor address.');
    cms_store_write_inside($db,$address,json_encode($cursors,JSON_THROW_ON_ERROR));
    return ['generation'=>$current['generation'],'acknowledged'=>$through,'pending'=>$current['generation']-$through];
}
function cms_module_event_ack(PDO $db,string $id,string $kind,int $expected,int $through): array {
    return $db->inTransaction()?cms_module_event_ack_inside($db,$id,$kind,$expected,$through):
        cms_transaction($db,static fn(PDO $db)=>cms_module_event_ack_inside($db,$id,$kind,$expected,$through));
}
