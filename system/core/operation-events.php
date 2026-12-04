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
function cms_core_event_append(PDO $db,string $kind,?int $actor,string $subject,int $revision,int $now): void {
    if (!$db->inTransaction()) throw new LogicException('Event transaction required.');
    $valid=match($kind) {
        'ai.api.read.completed','ai.api.read.failed'=>preg_match('~^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/[a-z][a-z0-9]*(?:-[a-z0-9]+)*/[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+/[a-f0-9]{32}$~D',$subject)===1,
        'types.rules.changed'=>preg_match('/^[a-z][a-z0-9_-]*$/D',$subject)===1,
        'placements.submission.changed','placements.sources.changed'=>preg_match('/^[1-9][0-9]*$/D',$subject)===1,
        'content.archived','content.published'=>preg_match('/^c-[a-f0-9]{32}$/D',$subject)===1,
        'module.package.committed','scheduler.created','scheduler.claimed','scheduler.retry','scheduler.cancelled','scheduler.completed','scheduler.denied','scheduler.paused','scheduler.resumed','scheduler.recurred'=>preg_match('/^[a-f0-9]{32}$/D',$subject)===1,
        default=>false
    };
    if (!$valid||$revision<1||$now<0||($actor!==null&&$actor<1)) throw new InvalidArgumentException('Invalid event identity.');
    cms_query($db,'INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES(?,?,?,?,?)',[$kind,$actor,$subject,$revision,$now]);
}
// A separate sequence for public changes does not reveal the number of
// internal events between two notifications. The journal index serves the
// latest-generation lookup; no per-module fan-out is needed on writes.
function cms_core_public_catalog_changed(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Event transaction required.');
    cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at)
        SELECT 'public.catalog.changed',NULL,'catalog',coalesce((SELECT revision FROM core_operation_events WHERE kind='public.catalog.changed' ORDER BY event_id DESC LIMIT 1),0)+1,?",[time()]);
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
    // Obtain the SQLite write lock before reading activation and cursor state.
    // This statement also serializes first-use acknowledgements with no row yet.
    cms_query($db,"UPDATE core_records SET revision=revision WHERE space='private' AND record_key=?",['events/'.$id.'.json']);
    [$subscriptions,$key,$cursors]=cms_module_event_context($db,$id);
    if (!isset($subscriptions[$kind])) throw new DomainException('Event is not subscribed.');
    $current=cms_module_event_projection($db,$subscriptions,$cursors)[$kind];
    if ($through===$current['acknowledged']) return $current;
    if ($expected!==$current['acknowledged']||$through>$current['generation'])
        throw new DomainException('Event acknowledgement changed.');
    $cursors[$kind]=$through;
    // A private logical record in the existing core record repository,
    // covered by the same SQLite snapshot, not an external queue or file.
    $address=cms_store_address(DR.'/data/private/'.$key);
    if (!$address||$address['space']!=='private'||$address['key']!==$key) throw new LogicException('Invalid event cursor address.');
    cms_store_write_inside($db,$address,json_encode($cursors,JSON_THROW_ON_ERROR));
    return ['generation'=>$current['generation'],'acknowledged'=>$through,'pending'=>$current['generation']-$through];
}
function cms_module_event_ack(PDO $db,string $id,string $kind,int $expected,int $through): array {
    return $db->inTransaction()?cms_module_event_ack_inside($db,$id,$kind,$expected,$through):
        cms_transaction($db,static fn(PDO $db)=>cms_module_event_ack_inside($db,$id,$kind,$expected,$through));
}
