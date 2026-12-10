<?php
// SPDX-License-Identifier: MIT
// Internal service; no HTTP route exposes its writers. Trusted server
// consumers resolve exact resources and authoritative settled payments.
require_once __DIR__.'/paid-access.php';
require_once __DIR__.'/access.php';
require_once __DIR__.'/module-store.php';
function cms_paid_resource(array $resource): array {
    if (count($resource)!==2||array_diff(array_keys($resource),['kind','id'])||
        !is_string($resource['kind'])||strlen($resource['kind'])>96||
        !preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D',$resource['kind'])||
        !is_string($resource['id'])||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D',$resource['id']))
        throw new InvalidArgumentException('Invalid paid resource identity.');
    return ['kind'=>$resource['kind'],'id'=>$resource['id']];
}
function cms_paid_receipt_hash($value): string {
    if (!is_string($value)||!preg_match('/^[a-f0-9]{64}$/D',$value)) throw new InvalidArgumentException('Invalid paid receipt identity.');
    return $value;
}
function cms_paid_entitlement_clock(int $now): void {
    if ($now<0) throw new InvalidArgumentException('Invalid entitlement clock.');
}
// Verifier reads an authoritative durable settlement by fulfillment ID in
// this writer transaction. No network I/O; null for an unverified payment.
// Neither the quote nor a request-supplied boolean is settlement evidence.
function cms_paid_fulfill_inside(PDO $db,string $id,callable $verify,int $now): string {
    cms_paid_id($id);cms_paid_entitlement_clock($now);cms_store_reserve_inside($db);
    $v=$verify($db,$id);
    if (!is_array($v)) throw new DomainException('Verified settlement required.');
    if (count($v)!==4||array_diff(array_keys($v),['quote','resource','receipt_sha256','paid_at'])||
        !is_array($v['quote'])||!is_array($v['resource'])||!is_int($v['paid_at'])||$v['paid_at']<0||$v['paid_at']>$now)
        throw new InvalidArgumentException('Invalid verified settlement.');
    $q=$v['quote'];$digest=cms_paid_quote_digest($q);$t=cms_paid_terms($q['terms']);
    $r=cms_paid_resource($v['resource']);$receipt=cms_paid_receipt_hash($v['receipt_sha256']);$start=$v['paid_at'];
    $duration=$t['duration_seconds'];if ($duration>PHP_INT_MAX-$start) throw new InvalidArgumentException('Entitlement expiry overflow.');
    $end=$duration?$start+$duration:null;
    $identity=[$id,$receipt,$q['account_id'],$q['origin'],$t['service_id'],$t['revision'],$digest,$r['kind'],$r['id'],$t['access_mode'],$start,$end,$t['units']];
    $fields='entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,expires_at,units_total';
    $old=cms_query($db,'SELECT '.$fields.' FROM core_paid_entitlements WHERE entitlement_id=? OR receipt_sha256=?',[$id,$receipt])->fetchAll();
    if ($old) {
        if (count($old)!==1||array_values($old[0])!==$identity) throw new DomainException('Fulfillment identity already used.');
        // Replays never change expiry, balance or revocation.
        return $id;
    }
    if (cms_query($db,'SELECT 1 FROM core_accounts WHERE id=?',[$q['account_id']])->fetchColumn()===false)
        throw new DomainException('Settlement account no longer exists.');
    cms_query($db,'INSERT INTO core_paid_entitlements('.$fields.',issued_at,units_left) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$identity,$now,$t['units']]);
    return $id;
}
function cms_paid_target(int $actor,string $origin,string $service,array $resource): array {
    if ($actor<1) throw new InvalidArgumentException('Registered account required.');
    $r=cms_paid_resource($resource);
    return [$actor,cms_paid_origin($origin),cms_paid_id($service),$r['kind'],$r['id']];
}
// The resource resolver must apply existing domain ACL, resource existence
// and the exact action in this snapshot. Purchase never creates a role.
function cms_paid_live_acl(PDO $db,array $target,callable $acl): bool {
    if (!$db->inTransaction()) throw new LogicException('Paid resource snapshot required.');
    [$actor,$origin,$service,$kind,$id]=$target;
    return cms_access_public_actor($db,$actor)&&$acl($db,$actor,$origin,$service,['kind'=>$kind,'id'=>$id])===true;
}
function cms_paid_candidate(PDO $db,array $target,int $now): ?string {
    $id=cms_query($db,'SELECT entitlement_id FROM core_paid_entitlements
        WHERE grant_source='payment' AND account_id=? AND origin=? AND service_id=? AND resource_kind=? AND resource_id=?
        AND revoked_at IS NULL AND issued_at<=? AND (expires_at IS NULL OR expires_at>?) AND (units_total=0 OR units_left>0)
        ORDER BY CASE WHEN units_total>0 THEN 1 ELSE 0 END,CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END,expires_at,entitlement_id LIMIT 1',[...$target,$now,$now])->fetchColumn();
    return $id===false?null:(string)$id;
}
// Read-only preview; actual use must pass the writer again.
function cms_paid_access_allowed(PDO $db,int $actor,string $origin,string $service,array $resource,callable $acl,int $now): bool {
    cms_paid_entitlement_clock($now);$target=cms_paid_target($actor,$origin,$service,$resource);
    return cms_paid_live_acl($db,$target,$acl)&&cms_paid_candidate($db,$target,$now)!==null;
}
// Returns a receipt, not a reusable authorization. Execute the local domain
// mutation only for replayed=false in this same transaction. External work
// requires a durable reservation and claim; never redispatch on replay.
function cms_paid_use_inside(PDO $db,int $actor,string $origin,string $service,array $resource,string $request,callable $acl,int $now): array {
    cms_paid_id($request);cms_paid_entitlement_clock($now);$target=cms_paid_target($actor,$origin,$service,$resource);
    cms_store_reserve_inside($db);
    if (!cms_paid_live_acl($db,$target,$acl)) throw new DomainException('Paid resource unavailable.');
    $old=cms_query($db,'SELECT e.account_id,e.origin,e.service_id,e.resource_kind,e.resource_id,e.entitlement_id
        FROM core_paid_uses u JOIN core_paid_entitlements e USING(entitlement_id) WHERE u.request_key=?',[$request])->fetch(PDO::FETCH_NUM);
    if ($old!==false) {
        if (array_slice($old,0,5)!==$target) throw new DomainException('Usage identity already used.');
        return ['entitlement_id'=>$old[5],'replayed'=>true];
    }
    $id=cms_paid_candidate($db,$target,$now);
    if ($id===null) throw new DomainException('Paid resource unavailable.');
    // One INSERT and its trigger are atomic; rollback rolls back debit.
    cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,?)',[$request,$id,$now]);
    return ['entitlement_id'=>$id,'replayed'=>false];
}
// Authorization resolves a trusted owner operation or verified refund/dispute
// for this exact entitlement and receipt. Renew using a new settlement.
function cms_paid_revoke_inside(PDO $db,string $id,string $reason,string $receipt,callable $authorize,int $now): void {
    cms_paid_id($id);cms_paid_receipt_hash($receipt);cms_paid_entitlement_clock($now);cms_store_reserve_inside($db);
    if (!in_array($reason,['refund','dispute','administrative'],true)) throw new InvalidArgumentException('Invalid revocation reason.');
    $row=cms_query($db,'SELECT * FROM core_paid_entitlements WHERE entitlement_id=?',[$id])->fetch();
    if (!$row||$row['grant_source']!=='payment'||$now<(int)$row['issued_at']||$authorize($db,$row,$reason,$receipt)!==true) throw new DomainException('Revocation unavailable.');
    if ($row['revoked_at']!==null) {
        if ($row['revoke_reason']!==$reason||$row['revoke_receipt_sha256']!==$receipt) throw new DomainException('Entitlement already revoked.');
        return;
    }
    if (cms_query($db,'UPDATE core_paid_entitlements SET revoked_at=?,revoke_reason=?,revoke_receipt_sha256=? WHERE entitlement_id=? AND revoked_at IS NULL',
        [$now,$reason,$receipt,$id])->rowCount()!==1) throw new DomainException('Entitlement changed.');
}
