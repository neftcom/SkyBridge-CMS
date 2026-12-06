<?php
// Internal public-account session persistence. Owner and guest credentials
// have different lifetimes and are not represented in this table.
function cms_session_revoke(PDO $db,string $scope,array $keys=[]): int {
    if (!array_is_list($keys)) throw new InvalidArgumentException('Invalid session revocation.');
    $text=static fn($v)=>is_string($v)&&$v!=='';
    $positive=static fn($v)=>is_int($v)&&$v>0;
    $where=match($scope) {
        'all'=>!$keys?'1':null,
        'account'=>count($keys)===1&&$positive($keys[0])?'account_id=?':null,
        'origin'=>count($keys)===1&&$text($keys[0])?'origin=?':null,
        'expired'=>count($keys)===1&&is_int($keys[0])&&$keys[0]>=0?'expires_at<=?':null,
        'token'=>count($keys)===2&&$text($keys[0])&&preg_match('/^[a-f0-9]{64}$/D',$keys[0])&&$text($keys[1])?'token_hash=? AND origin=?':null,
        'role'=>count($keys)===1&&$text($keys[0])?'account_id IN (SELECT account_id FROM core_account_roles WHERE role_id=? UNION SELECT ag.account_id FROM core_account_groups ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE gr.role_id=?)':null,
        'group'=>count($keys)===1&&$text($keys[0])?'account_id IN (SELECT account_id FROM core_account_groups WHERE group_id=?)':null,
        default=>null
    };
    if ($where===null) throw new InvalidArgumentException('Invalid session revocation.');
    if ($scope==='role') $keys[]=$keys[0];
    // Browser logout revokes only the supplied browser token. Account, role,
    // group, host and site-wide security revocation also terminates native grants.
    if (!in_array($scope,['token','expired'],true)) {
        if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_session_revoke($db,$scope,$scope==='role'?[$keys[0]]:$keys));
        cms_query($db,'DELETE FROM core_native_device_requests WHERE '.$where,$keys);
        cms_query($db,'DELETE FROM core_native_grants WHERE '.$where,$keys);
    }
    return cms_query($db,'DELETE FROM core_user_sessions WHERE '.$where,$keys)->rowCount();
}
