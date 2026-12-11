<?php
// SPDX-License-Identifier: MIT
// Durable administrative trials and the common local-use boundary.
// Trusted core callers own the approval and resource resolver. No HTTP
// grant route, payment substitute or external AI dispatch is provided.
require_once __DIR__.'/service-trial.php';

function cms_trial_policy_terms(array $row): array {
    $terms=cms_trial_terms(['schema'=>1,'source'=>'administrative-trial','grant_id'=>$row['grant_id'],
        'revision'=>(int)$row['revision'],'issuer_account_id'=>(int)$row['issuer_account_id'],'origin'=>$row['origin'],
        'principal'=>$row['principal'],'account_id'=>(int)$row['principal_account_id'],'site_group_id'=>$row['site_group_id'],
        'scope'=>json_decode($row['scope_json'],true,16,JSON_THROW_ON_ERROR),'starts_at'=>(int)$row['starts_at'],
        'expires_at'=>$row['expires_at']===null?null:(int)$row['expires_at'],'units_total'=>(int)$row['units_total']]);
    if(!hash_equals($row['terms_sha256'],cms_trial_terms_digest($terms)))throw new DomainException('Stored trial terms differ.');
    return $terms;
}

// The verifier resolves the trusted, durable administrator approval in
// this writer transaction. The ID and terms alone confer no authority.
function cms_trial_issue_inside(PDO $db,string $id,callable $verify,int $now): string {
    cms_paid_id($id);cms_paid_entitlement_clock($now);cms_store_reserve_inside($db);
    $approval=$verify($db,$id);
    if(!is_array($approval))throw new DomainException('Verified owner approval required.');
    $t=cms_trial_terms($approval);
    if($t['grant_id']!==$id||!cms_access_owner($db,$t['issuer_account_id']))
        throw new DomainException('Trial issuer unavailable.');
    $sha=cms_trial_terms_digest($t);
    $old=cms_query($db,'SELECT * FROM core_service_trials WHERE grant_id=? OR terms_sha256=?',[$id,$sha])->fetchAll();
    if($old){
        if(count($old)!==1||$old[0]['grant_id']!==$id||cms_trial_policy_terms($old[0])!==$t)
            throw new DomainException('Trial approval identity already used.');
        // Replaying the same approval never changes a detached principal,
        // balances, the immutable revision or terminal revocation.
        return $id;
    }
    if($t['expires_at']!==null&&$t['expires_at']<=$now)throw new DomainException('Trial already expired.');
    $account=$group=null;
    if($t['principal']==='account'){
        $account=$t['account_id'];
        if(!cms_access_public_actor($db,$account))throw new DomainException('Trial recipient unavailable.');
    }else{
        $group=$t['site_group_id'];
        if(cms_query($db,"SELECT 1 FROM core_group_records WHERE kind='site' AND group_id=? AND state='active'",[$group])->fetchColumn()===false)
            throw new DomainException('Trial group unavailable.');
    }
    cms_query($db,'INSERT INTO core_service_trials(grant_id,terms_sha256,revision,issuer_account_id,origin,principal,
        principal_account_id,site_group_id,live_account_id,live_group_id,scope_json,starts_at,expires_at,units_total,issued_at)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$sha,$t['revision'],$t['issuer_account_id'],$t['origin'],$t['principal'],
        $t['account_id'],$t['site_group_id'],$account,$group,json_encode($t['scope'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        $t['starts_at'],$t['expires_at'],$t['units_total'],$now]);
    return $id;
}

function cms_trial_revoke_inside(PDO $db,string $id,string $receipt,int $issuer,callable $authorize,int $now): void {
    cms_paid_id($id);cms_paid_receipt_hash($receipt);cms_paid_entitlement_clock($now);cms_store_reserve_inside($db);
    $row=cms_query($db,'SELECT * FROM core_service_trials WHERE grant_id=?',[$id])->fetch();
    if(!$row||!cms_access_owner($db,$issuer)||$now<(int)$row['issued_at']||$authorize($db,cms_trial_policy_terms($row),$receipt)!==true)
        throw new DomainException('Trial revocation unavailable.');
    if($row['revoked_at']!==null){
        if($row['revoke_receipt_sha256']!==$receipt)throw new DomainException('Trial already revoked.');
        return;
    }
    if(cms_query($db,'UPDATE core_service_trials SET revoked_at=?,revoke_receipt_sha256=? WHERE grant_id=? AND revoked_at IS NULL',
        [$now,$receipt,$id])->rowCount()!==1)throw new DomainException('Trial changed.');
}

function cms_trial_allowance(PDO $db,array $t,int $actor): ?array {
    $row=cms_query($db,"SELECT * FROM core_paid_entitlements WHERE grant_source='trial' AND trial_grant_id=? AND trial_subject_id=?",
        [$t['grant_id'],$actor])->fetch();
    if(!$row)return null;
    return cms_trial_validate_allowance($row,$t);
}
function cms_trial_validate_allowance(array $row,array $t): array {
    if($row['origin']!==$t['origin']||(int)$row['starts_at']!==$t['starts_at']||
        ($row['expires_at']===null?null:(int)$row['expires_at'])!==$t['expires_at']||(int)$row['units_total']!==$t['units_total'])
        throw new DomainException('Trial allowance terms differ.');
    return $row;
}

// Disjoint account/group branches use the existing partial scope indexes.
// The schema forbids simultaneous live account and group principals.
// Join the exact per-account allowance once in the same read snapshot.
// The canonical preview below still rechecks the digest, live ACL,
// membership, scope and revocation; SQL narrowing grants no authority.
function cms_trial_candidate_query(array $target,int $now): array {
    [$actor,$origin]=$target;
    $where="p.origin=? AND p.revoked_at IS NULL AND p.issued_at<=? AND p.starts_at<=?
        AND (p.expires_at IS NULL OR p.expires_at>?)";
    $args=[$origin,$now,$now,$now,$actor];
    return ["SELECT p.*,a.entitlement_id AS allowance_id,a.account_id AS allowance_account_id,
        a.origin AS allowance_origin,a.starts_at AS allowance_starts_at,a.expires_at AS allowance_expires_at,
        a.units_total AS allowance_units_total,a.units_left AS allowance_units_left,a.revoked_at AS allowance_revoked_at
        FROM (SELECT p.* FROM core_service_trials p WHERE $where AND p.live_account_id=?
        UNION ALL SELECT p.* FROM core_service_trials p WHERE $where
        AND p.live_group_id IN (SELECT m.group_id FROM (".cms_access_memberships_sql('site','?').") m)) p
        LEFT JOIN core_paid_entitlements a ON a.grant_source='trial' AND a.trial_grant_id=p.grant_id AND a.trial_subject_id=?
        ORDER BY CASE WHEN p.units_total>0 THEN 1 ELSE 0 END,
                 CASE WHEN p.expires_at IS NULL THEN 1 ELSE 0 END,p.expires_at,p.grant_id",
        [...$args,...$args,$actor]];
}
// Existing canonical preview policy is reused with a server-owned
// snapshot of the common balance row, not a second usage counter.
function cms_trial_candidate(PDO $db,array $target,callable $acl,int $now): ?array {
    [$actor,$origin,$service,$kind,$id]=$target;
    $resource=['kind'=>$kind,'id'=>$id];
    [$sql,$args]=cms_trial_candidate_query($target,$now);
    $rows=cms_query($db,$sql,$args);
    foreach($rows as $policy){
        $t=cms_trial_policy_terms($policy);
        $allowance=$policy['allowance_id']===null?null:cms_trial_validate_allowance([
            'entitlement_id'=>$policy['allowance_id'],'account_id'=>$policy['allowance_account_id'],
            'origin'=>$policy['allowance_origin'],'starts_at'=>$policy['allowance_starts_at'],
            'expires_at'=>$policy['allowance_expires_at'],'units_total'=>$policy['allowance_units_total'],
            'units_left'=>$policy['allowance_units_left'],'revoked_at'=>$policy['allowance_revoked_at']],$t);
        if($allowance!==null&&$allowance['account_id']!==$actor)continue;
        $preview=cms_trial_preview($db,$t,$actor,$origin,$service,$resource,
            static fn()=>['terms_sha256'=>$policy['terms_sha256'],'account_id'=>$actor,
                'used'=>$allowance===null?0:$t['units_total']-(int)$allowance['units_left'],
                'revoked_at'=>$allowance===null||$allowance['revoked_at']===null?null:(int)$allowance['revoked_at']],$acl,$now);
        if($preview!==null)return ['terms'=>$t,'preview'=>$preview,'entitlement'=>$allowance['entitlement_id']??null];
    }
    return null;
}

function cms_service_access_allowed(PDO $db,int $actor,string $origin,string $service,array $resource,callable $acl,int $now): bool {
    cms_paid_entitlement_clock($now);$target=cms_paid_target($actor,$origin,$service,$resource);
    return cms_paid_live_acl($db,$target,$acl)&&
        (cms_paid_candidate($db,$target,$now)!==null||cms_trial_candidate($db,$target,$acl,$now)!==null);
}

function cms_trial_materialize_inside(PDO $db,array $candidate,int $actor,int $now): string {
    if($candidate['entitlement']!==null)return $candidate['entitlement'];
    $t=$candidate['terms'];$id=bin2hex(random_bytes(16));
    cms_query($db,"INSERT INTO core_paid_entitlements(entitlement_id,account_id,origin,access_mode,starts_at,issued_at,expires_at,
        units_total,units_left,grant_source,trial_grant_id,trial_subject_id)
        VALUES(?,?,?,?,?,?,?,?,?,'trial',?,?)",[$id,$actor,$t['origin'],$t['units_total']?'metered':'timed',
        $t['starts_at'],$now,$t['expires_at'],$t['units_total'],$t['units_total'],$t['grant_id'],$actor]);
    return $id;
}

// Use the single request identity across payment and trial sources.
// This is a local transaction receipt; callers must not redispatch an
// external service on replay. Durable external reservation is separate.
function cms_service_use_inside(PDO $db,int $actor,string $origin,string $service,array $resource,string $request,callable $acl,int $now): array {
    cms_paid_id($request);cms_paid_entitlement_clock($now);$target=cms_paid_target($actor,$origin,$service,$resource);
    cms_store_reserve_inside($db);
    if(!cms_paid_live_acl($db,$target,$acl))throw new DomainException('Service resource unavailable.');
    $old=cms_query($db,'SELECT e.account_id,e.origin,COALESCE(u.service_id,e.service_id),
        COALESCE(u.resource_kind,e.resource_kind),COALESCE(u.resource_id,e.resource_id),e.entitlement_id,e.grant_source
        FROM core_paid_uses u JOIN core_paid_entitlements e USING(entitlement_id) WHERE u.request_key=?',[$request])->fetch(PDO::FETCH_NUM);
    if($old!==false){
        if(array_slice($old,0,5)!==$target)throw new DomainException('Usage identity already used.');
        return ['entitlement_id'=>$old[5],'source'=>$old[6],'replayed'=>true];
    }
    $paid=cms_paid_candidate($db,$target,$now);
    $trial=cms_trial_candidate($db,$target,$acl,$now);
    if($paid===null&&$trial===null)throw new DomainException('Service resource unavailable.');
    // Prefer a right without a debit. If both require a debit, consume
    // the trial first. Among unlimited-by-count rights prefer expiry.
    if($paid!==null&&$trial!==null){
        $p=cms_query($db,'SELECT units_total,expires_at FROM core_paid_entitlements WHERE entitlement_id=?',[$paid])->fetch();
        $t=$trial['terms'];$pt=(int)$p['units_total'];$tt=$t['units_total'];
        if(($pt===0&&$tt>0)||($pt===0&&$tt===0&&
            (($p['expires_at']===null?PHP_INT_MAX:(int)$p['expires_at'])<($t['expires_at']??PHP_INT_MAX))))$trial=null;
    }
    if($trial===null)return cms_paid_use_inside($db,$actor,$origin,$service,$resource,$request,$acl,$now)+['source'=>'payment'];
    $id=cms_trial_materialize_inside($db,$trial,$actor,$now);
    cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at,service_id,resource_kind,resource_id)
        VALUES(?,?,?,?,?,?)',[$request,$id,$now,$service,$target[3],$target[4]]);
    return ['entitlement_id'=>$id,'source'=>'trial','replayed'=>false];
}
