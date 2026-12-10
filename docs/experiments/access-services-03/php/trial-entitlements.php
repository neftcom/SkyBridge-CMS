<?php
// SPDX-License-Identifier: MIT
// Core-only draft; no HTTP route or payment settlement is authorized here.
require_once __DIR__.'/paid-entitlements.php';

// A trusted owner operation resolves an immutable approval by ID in the
// same writer transaction; the caller must not provide a browser-derived verifier.
function cms_trial_approval(array $approval,int $now): array {
    $keys=['issuer_id','account_id','origin','service_id','resource','approved_at','expires_at','units','receipt_sha256'];
    if(count($approval)!==count($keys)||array_diff(array_keys($approval),$keys))
        throw new InvalidArgumentException('Invalid trial approval fields.');
    foreach(['issuer_id','account_id','approved_at','units'] as $k)
        if(!is_int($approval[$k])||$approval[$k]<0) throw new InvalidArgumentException('Invalid trial integer.');
    foreach(['origin','service_id','receipt_sha256'] as $k)
        if(!is_string($approval[$k])) throw new InvalidArgumentException('Invalid trial text identity.');
    $issuer=$approval['issuer_id'];$actor=$approval['account_id'];$start=$approval['approved_at'];
    $end=$approval['expires_at'];$units=$approval['units'];
    if($issuer<1||$actor<1||$issuer===$actor||$start>$now||
        ($end!==null&&(!is_int($end)||$end<=$start))||($end===null&&$units===0)||!is_array($approval['resource']))
        throw new InvalidArgumentException('Invalid trial bounds.');
    $target=cms_paid_target($actor,$approval['origin'],$approval['service_id'],$approval['resource']);
    $receipt=cms_paid_receipt_hash($approval['receipt_sha256']);
    return [$issuer,$receipt,...$target,$start,$end,$units,$units>0?'metered':'timed'];
}
function cms_trial_issue_inside(PDO $db,string $id,callable $verify,callable $acl,int $now): string {
    cms_paid_id($id);cms_paid_entitlement_clock($now);cms_store_reserve_inside($db);
    $v=$verify($db,$id);
    if(!is_array($v)) throw new DomainException('Verified owner approval required.');
    $identity=cms_trial_approval($v,$now);
    [$issuer,$receipt,$actor,$origin,$service,$kind,$resource,$start,$end,$units,$mode]=$identity;
    if(!cms_access_owner($db,$issuer)) throw new DomainException('Trial issuer unavailable.');
    $fields='trial_issuer_id,trial_receipt_sha256,account_id,origin,service_id,resource_kind,resource_id,starts_at,expires_at,units_total,access_mode';
    $old=cms_query($db,'SELECT entitlement_id,grant_source,'.$fields.' FROM core_paid_entitlements
        WHERE entitlement_id=? OR trial_receipt_sha256=?',[$id,$receipt])->fetchAll(PDO::FETCH_NUM);
    if($old) {
        if(count($old)!==1||$old[0]!==[$id,'trial',...$identity]) throw new DomainException('Trial identity already used.');
        // Never refresh the expiry, replace the issuer, credit balance or undo revocation.
        return $id;
    }
    if(($end!==null&&$end<=$now)||!cms_paid_live_acl($db,[$actor,$origin,$service,$kind,$resource],$acl))
        throw new DomainException('Trial resource unavailable.');
    cms_query($db,'INSERT INTO core_paid_entitlements(entitlement_id,grant_source,'.$fields.',issued_at,units_left)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,'trial',...$identity,$now,$units]);
    return $id;
}
