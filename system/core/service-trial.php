<?php
// SPDX-License-Identifier: MIT
// Common administrative-trial contract. No writer, settlement, HTTP
// endpoint or runtime grant is introduced here. The future durable store
// supplies the trusted terms and usage snapshot in the caller's transaction.
require_once __DIR__.'/paid-entitlements.php';

// Exact service/resource pairs are reusable for trial and subscription
// scope. Canonical order is independent of administrator selection order.
function cms_service_scope(array $targets): array {
    if(!array_is_list($targets)||!$targets)throw new InvalidArgumentException('Empty service scope.');
    $out=[];
    foreach($targets as $target){
        if(!is_array($target)||count($target)!==2||array_diff(array_keys($target),['service_id','resource'])||
            !is_array($target['resource']??null))throw new InvalidArgumentException('Invalid service scope target.');
        $service=cms_paid_id($target['service_id']??null);$resource=cms_paid_resource($target['resource']);
        $key=$service."\n".$resource['kind']."\n".$resource['id'];
        if(isset($out[$key]))throw new InvalidArgumentException('Duplicate service scope target.');
        $out[$key]=['service_id'=>$service,'resource'=>$resource];
    }
    ksort($out,SORT_STRING);return array_values($out);
}
function cms_service_scope_contains(array $scope,string $service,array $resource): bool {
    $target=['service_id'=>cms_paid_id($service),'resource'=>cms_paid_resource($resource)];
    return in_array($target,cms_service_scope($scope),true);
}
// Immutable non-payment terms. Issuer and revision are provenance, not
// evidence of authorization: the future writer must check actual owner.
function cms_trial_terms(array $value): array {
    $keys=['schema','source','grant_id','revision','issuer_account_id','origin','principal','account_id','site_group_id',
        'scope','starts_at','expires_at','units_total'];
    if(count($value)!==count($keys)||array_diff(array_keys($value),$keys)||$value['schema']!==1||
        $value['source']!=='administrative-trial'||!is_array($value['scope']))
        throw new InvalidArgumentException('Invalid administrative trial terms.');
    foreach(['revision','issuer_account_id','account_id','starts_at','units_total'] as $k)
        if(!is_int($value[$k])||$value[$k]<0)throw new InvalidArgumentException('Invalid trial integer.');
    $end=$value['expires_at'];
    if($value['revision']<1||$value['issuer_account_id']<1||
        ($end!==null&&(!is_int($end)||$end<=$value['starts_at']))||
        ($end===null&&$value['units_total']===0))throw new InvalidArgumentException('Trial must be bounded.');
    $principal=$value['principal'];$account=$value['account_id'];$group=$value['site_group_id'];
    if(!is_string($group)||!match($principal){
        'account'=>$account>0&&$group==='',
        'site_group'=>$account===0&&$group!==''&&cms_access_key($group)===$group,
        default=>false
    })throw new InvalidArgumentException('Invalid trial principal.');
    return ['schema'=>1,'source'=>'administrative-trial','grant_id'=>cms_paid_id($value['grant_id']),
        'revision'=>$value['revision'],'issuer_account_id'=>$value['issuer_account_id'],
        'origin'=>cms_paid_origin($value['origin']),'principal'=>$principal,'account_id'=>$account,
        'site_group_id'=>$group,'scope'=>cms_service_scope($value['scope']),'starts_at'=>$value['starts_at'],
        'expires_at'=>$end,'units_total'=>$value['units_total']];
}
function cms_trial_terms_digest(array $value): string {
    return hash('sha256',json_encode(cms_trial_terms($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
// A read-only preview, never a reusable authorization or debit. The
// server-owned reader returns the exact grant/account state, or null.
// For a group, used counts are per account. No client-supplied remaining
// balance, membership, issuer, ACL flag or payment proof is accepted.
function cms_trial_preview(PDO $db,array $trustedTerms,int $actor,string $origin,string $service,array $resource,
    callable $readUsage,callable $acl,int $now): ?array {
    if(!$db->inTransaction())throw new LogicException('Trial access snapshot required.');
    cms_paid_entitlement_clock($now);$terms=cms_trial_terms($trustedTerms);
    $target=cms_paid_target($actor,$origin,$service,$resource);
    if($terms['origin']!==$target[1]||$now<$terms['starts_at']||
        ($terms['expires_at']!==null&&$now>=$terms['expires_at'])||
        !cms_service_scope_contains($terms['scope'],$service,$resource)||
        !cms_paid_live_acl($db,$target,$acl))return null;
    if($terms['principal']==='account'){
        if($actor!==$terms['account_id'])return null;
    }elseif(cms_query($db,'SELECT 1 FROM ('.cms_access_memberships_sql('site','?').') m WHERE m.group_id=?',
        [$actor,$terms['site_group_id']])->fetchColumn()===false)return null;
    $digest=cms_trial_terms_digest($terms);
    $state=$readUsage($db,$terms['grant_id'],$actor);
    if($state===null)return null;
    $keys=['terms_sha256','account_id','used','revoked_at'];
    if(!is_array($state)||count($state)!==count($keys)||array_diff(array_keys($state),$keys)||
        $state['terms_sha256']!==$digest||$state['account_id']!==$actor||
        !is_int($state['used'])||$state['used']<0||
        ($state['revoked_at']!==null&&(!is_int($state['revoked_at'])||$state['revoked_at']<0)))
        throw new DomainException('Trial usage identity unavailable.');
    if($state['revoked_at']!==null)return null;
    $left=$terms['units_total']===0?null:max(0,$terms['units_total']-$state['used']);
    if($left===0)return null;
    return ['grant_id'=>$terms['grant_id'],'terms_sha256'=>$digest,'account_id'=>$actor,
        'units_left'=>$left,'expires_at'=>$terms['expires_at']];
}
