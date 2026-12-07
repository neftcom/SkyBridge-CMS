<?php
// SPDX-License-Identifier: MIT
// Native credentials are ephemeral core security state. They reference only
// the existing account identity and are never accepted as browser sessions.
require_once __DIR__.'/native-auth-format.php';
require_once __DIR__.'/account-session.php';
require_once __DIR__.'/db.php';

function cms_native_enabled(PDO $db): bool {
    return cms_login_public_accounts((object)cms_site_settings_read($db));
}
function cms_native_account(PDO $db,int $id,int $now): ?array {
    if($id<1||!cms_native_enabled($db)) return null;
    $row=cms_query($db,'SELECT a.id,a.login,a.email,a.password_hash,a.revision FROM core_accounts a WHERE a.id=? AND '.cms_access_public_actor_predicate('?'),[$id,$now])->fetch();
    return $row?:null;
}
function cms_native_stamp(array $account): string {
    // A changed identity/security revision invalidates all prior credentials.
    return hash('sha256',json_encode([$account['id'],$account['email'],$account['password_hash'],$account['revision']],JSON_THROW_ON_ERROR));
}
function cms_native_inside(PDO $db,int $now): void {
    if(!$db->inTransaction()) throw new LogicException('Native authorization transaction required.');
    cms_native_clock($now);
}
function cms_native_writer(PDO $db,int $now): void {
    cms_native_inside($db,$now);
    // Acquire the writer before reading state, including replay/rotation checks.
    cms_query($db,'DELETE FROM core_native_device_requests WHERE expires_at<=?',[$now]);
    cms_query($db,'DELETE FROM core_native_grants WHERE refresh_expires_at<=?',[$now]);
}
function cms_native_device_start_inside(PDO $db,string $client,string $origin,string $scope,int $now): array {
    cms_native_writer($db,$now);cms_native_client($client);cms_native_origin($origin);$scope=cms_native_scope($scope);
    if(!cms_native_enabled($db)) return ['error'=>'access_denied'];
    for($i=0;$i<8;++$i) {
        $device=cms_native_secret('device');$code=cms_native_user_code();
        $q=cms_query($db,"INSERT INTO core_native_device_requests(device_hash,user_hash,client_id,origin,scope,issued_at,expires_at,next_poll_at,poll_interval,state) VALUES(?,?,?,?,?,?,?,?,?,'pending') ON CONFLICT DO NOTHING",
            [cms_native_digest($device,'device'),cms_native_user_digest($code),$client,$origin,$scope,$now,$now+CMS_NATIVE_DEVICE_TTL,$now+CMS_NATIVE_POLL_INTERVAL,CMS_NATIVE_POLL_INTERVAL]);
        if($q->rowCount()===1) return ['device_code'=>$device,'user_code'=>$code,'verification_uri'=>$origin.'/account.php?tab=native','expires_in'=>CMS_NATIVE_DEVICE_TTL,'interval'=>CMS_NATIVE_POLL_INTERVAL];
    }
    throw new RuntimeException('Native request identity unavailable.');
}
function cms_native_device_review(PDO $db,int $actor,string $origin,$code,int $now): ?array {
    cms_native_clock($now);cms_native_origin($origin);
    if(!cms_native_account($db,$actor,$now)) return null;
    $code=cms_native_normalize_user_code($code);
    $row=cms_query($db,"SELECT client_id,scope,expires_at FROM core_native_device_requests WHERE user_hash=? AND origin=? AND state='pending' AND issued_at<=? AND expires_at>?",
        [cms_native_user_digest($code),$origin,$now,$now])->fetch();
    return $row?['user_code'=>$code,'client_id'=>$row['client_id'],'scope'=>explode(' ',cms_native_scope($row['scope'])),'expires_at'=>(int)$row['expires_at']]:null;
}
function cms_native_device_decide_inside(PDO $db,int $actor,string $origin,$code,bool $approve,int $now): bool {
    cms_native_writer($db,$now);cms_native_origin($origin);
    $account=cms_native_account($db,$actor,$now);if(!$account) return false;
    $q=cms_query($db,"UPDATE core_native_device_requests SET state=?,account_id=?,credential_stamp=? WHERE user_hash=? AND origin=? AND state='pending' AND issued_at<=? AND expires_at>?",
        [$approve?'approved':'denied',$approve?$actor:null,$approve?cms_native_stamp($account):null,cms_native_user_digest($code),$origin,$now,$now]);
    return $q->rowCount()===1;
}
function cms_native_token_result(string $access,string $refresh,string $scope,int $now,int $expires,int $absolute): array {
    return ['access_token'=>$access,'refresh_token'=>$refresh,'token_type'=>'Bearer','scope'=>$scope,
        'expires_in'=>$expires-$now,'refresh_expires_in'=>$absolute-$now];
}
function cms_native_device_poll_inside(PDO $db,string $client,string $origin,$device,int $now): array {
    cms_native_inside($db,$now);cms_native_client($client);cms_native_origin($origin);
    // Reserve the writer without removing the requested expired row before
    // we can return the explicit expired_token outcome.
    cms_query($db,'DELETE FROM core_native_device_requests WHERE 0');
    $hash=cms_native_digest($device,'device');
    if($hash===null) return ['error'=>'invalid_grant'];
    $row=cms_query($db,'SELECT * FROM core_native_device_requests WHERE device_hash=? AND client_id=? AND origin=?',[$hash,$client,$origin])->fetch();
    if(!$row||$row['issued_at']>$now) return ['error'=>'invalid_grant'];
    if($row['expires_at']<=$now) {
        cms_query($db,'DELETE FROM core_native_device_requests WHERE device_hash=?',[$hash]);
        return ['error'=>'expired_token'];
    }
    if(!cms_native_enabled($db)) return ['error'=>'access_denied'];
    if($row['next_poll_at']>$now) {
        $interval=min(CMS_NATIVE_DEVICE_TTL,(int)$row['poll_interval']+5);
        cms_query($db,'UPDATE core_native_device_requests SET poll_interval=?,next_poll_at=? WHERE device_hash=?',[$interval,$now+$interval,$hash]);
        return ['error'=>'slow_down'];
    }
    if($row['state']==='pending') {
        cms_query($db,'UPDATE core_native_device_requests SET next_poll_at=? WHERE device_hash=?',[$now+(int)$row['poll_interval'],$hash]);
        return ['error'=>'authorization_pending'];
    }
    if($row['state']==='denied') {
        cms_query($db,'DELETE FROM core_native_device_requests WHERE device_hash=?',[$hash]);return ['error'=>'access_denied'];
    }
    $account=cms_native_account($db,(int)$row['account_id'],$now);
    if(!$account||!hash_equals($row['credential_stamp'],cms_native_stamp($account))) {
        cms_query($db,'DELETE FROM core_native_device_requests WHERE device_hash=?',[$hash]);return ['error'=>'invalid_grant'];
    }
    $access=cms_native_secret('access');$refresh=cms_native_secret('refresh');
    $expires=$now+CMS_NATIVE_ACCESS_TTL;$absolute=$now+CMS_NATIVE_REFRESH_TTL;
    cms_query($db,'INSERT INTO core_native_grants(grant_id,account_id,credential_stamp,client_id,origin,scope,access_hash,refresh_hash,issued_at,access_expires_at,refresh_expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [bin2hex(random_bytes(16)),(int)$account['id'],$row['credential_stamp'],$client,$origin,cms_native_scope($row['scope']),cms_native_digest($access,'access'),cms_native_digest($refresh,'refresh'),$now,$expires,$absolute]);
    if(cms_query($db,'DELETE FROM core_native_device_requests WHERE device_hash=?',[$hash])->rowCount()!==1) throw new LogicException('Device request consumed concurrently.');
    return cms_native_token_result($access,$refresh,$row['scope'],$now,$expires,$absolute);
}
function cms_native_live_grant(PDO $db,array $grant,int $now): ?array {
    if($grant['issued_at']>$now||$grant['refresh_expires_at']<=$now) return null;
    $account=cms_native_account($db,(int)$grant['account_id'],$now);
    if(!$account||!hash_equals($grant['credential_stamp'],cms_native_stamp($account))) return null;
    return $account;
}
function cms_native_grant_lookup(PDO $db,$token,string $origin,int $now): ?array {
    cms_native_clock($now);cms_native_origin($origin);
    $hash=cms_native_digest($token,'access');if($hash===null) return null;
    $grant=cms_query($db,'SELECT * FROM core_native_grants WHERE access_hash=? AND origin=? AND client_id=? AND access_expires_at>?',[$hash,$origin,CMS_NATIVE_CLIENT,$now])->fetch();
    if(!$grant||!($account=cms_native_live_grant($db,$grant,$now))) return null;
    return ['grant_id'=>$grant['grant_id'],'account_id'=>(int)$account['id'],'login'=>$account['login'],'client_id'=>$grant['client_id'],
        'scope'=>cms_native_scope($grant['scope']),'access_expires_at'=>(int)$grant['access_expires_at'],'refresh_expires_at'=>(int)$grant['refresh_expires_at']];
}
function cms_native_refresh_inside(PDO $db,string $client,string $origin,$token,int $now): array {
    cms_native_writer($db,$now);cms_native_client($client);cms_native_origin($origin);
    $hash=cms_native_digest($token,'refresh');if($hash===null) return ['error'=>'invalid_grant'];
    $spent=cms_query($db,'SELECT g.grant_id FROM core_native_refresh_spent s JOIN core_native_grants g ON g.grant_id=s.grant_id WHERE s.token_hash=? AND g.client_id=? AND g.origin=?',[$hash,$client,$origin])->fetchColumn();
    if($spent!==false) {
        // Commit family revocation even though the response is an error.
        cms_query($db,'DELETE FROM core_native_grants WHERE grant_id=?',[$spent]);return ['error'=>'invalid_grant'];
    }
    $row=cms_query($db,'SELECT * FROM core_native_grants WHERE refresh_hash=? AND client_id=? AND origin=?',[$hash,$client,$origin])->fetch();
    if(!$row) return ['error'=>'invalid_grant'];
    if(!cms_native_live_grant($db,$row,$now)) {
        cms_query($db,'DELETE FROM core_native_grants WHERE grant_id=?',[$row['grant_id']]);return ['error'=>'invalid_grant'];
    }
    $absolute=(int)$row['refresh_expires_at'];$expires=min($now+CMS_NATIVE_ACCESS_TTL,$absolute);
    $access=cms_native_secret('access');$refresh=cms_native_secret('refresh');
    cms_query($db,'INSERT INTO core_native_refresh_spent(token_hash,grant_id) VALUES(?,?)',[$hash,$row['grant_id']]);
    if(cms_query($db,'UPDATE core_native_grants SET access_hash=?,refresh_hash=?,access_expires_at=? WHERE grant_id=? AND refresh_hash=?',
        [cms_native_digest($access,'access'),cms_native_digest($refresh,'refresh'),$expires,$row['grant_id'],$hash])->rowCount()!==1) throw new LogicException('Concurrent refresh.');
    return cms_native_token_result($access,$refresh,$row['scope'],$now,$expires,$absolute);
}
function cms_native_revoke_token_inside(PDO $db,string $client,string $origin,$token,int $now): void {
    cms_native_writer($db,$now);cms_native_client($client);cms_native_origin($origin);
    $access=cms_native_digest($token,'access');$refresh=cms_native_digest($token,'refresh');
    if($access!==null) cms_query($db,'DELETE FROM core_native_grants WHERE client_id=? AND origin=? AND access_hash=?',[$client,$origin,$access]);
    elseif($refresh!==null) cms_query($db,'DELETE FROM core_native_grants WHERE client_id=? AND origin=? AND (refresh_hash=? OR grant_id IN (SELECT grant_id FROM core_native_refresh_spent WHERE token_hash=?))',[$client,$origin,$refresh,$refresh]);
    // Unknown or already revoked credentials are indistinguishable.
}
function cms_native_account_grants(PDO $db,int $actor,string $origin,int $now): array {
    cms_native_clock($now);cms_native_origin($origin);
    $account=cms_native_account($db,$actor,$now);if(!$account) return [];
    return cms_query($db,'SELECT grant_id,client_id,scope,issued_at,refresh_expires_at FROM core_native_grants WHERE account_id=? AND origin=? AND credential_stamp=? AND issued_at<=? AND refresh_expires_at>? ORDER BY issued_at DESC,grant_id',
        [$actor,$origin,cms_native_stamp($account),$now,$now])->fetchAll();
}
function cms_native_account_revoke_inside(PDO $db,int $actor,string $origin,$id,int $now): bool {
    cms_native_writer($db,$now);cms_native_origin($origin);
    if(!cms_native_account($db,$actor,$now)) return false;
    return cms_query($db,'DELETE FROM core_native_grants WHERE grant_id=? AND account_id=? AND origin=?',[cms_native_grant_id($id),$actor,$origin])->rowCount()===1;
}
