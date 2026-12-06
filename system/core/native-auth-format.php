<?php
// SPDX-License-Identifier: MIT
// Native device authorization format. No browser cookie or client secret is
// an application credential. Public client identity does not attest a binary.
require_once __DIR__.'/security.php';

const CMS_NATIVE_CLIENT='skybridge-android';
const CMS_NATIVE_DEVICE_TTL=600;
const CMS_NATIVE_ACCESS_TTL=900;
const CMS_NATIVE_REFRESH_TTL=2592000;
const CMS_NATIVE_POLL_INTERVAL=5;

function cms_native_client($client): string {
    if($client!==CMS_NATIVE_CLIENT) throw new InvalidArgumentException('Invalid native client.');
    return $client;
}
function cms_native_scope_catalog(): array {
    return ['account.read'=>'native_scope_account','structures.read'=>'native_scope_structures','calculations.read'=>'native_scope_calculations_read','calculations.execute'=>'native_scope_calculations_execute'];
}
function cms_native_scope($scope): string {
    if(!is_string($scope)||$scope===''||strlen($scope)>128) throw new InvalidArgumentException('Invalid native scope.');
    $parts=explode(' ',$scope);
    if(count($parts)!==count(array_unique($parts))||array_diff($parts,array_keys(cms_native_scope_catalog())))
        throw new InvalidArgumentException('Invalid native scope.');
    sort($parts,SORT_STRING);return implode(' ',$parts);
}
function cms_native_scope_has(string $granted,string $required): bool {
    return in_array($required,explode(' ',cms_native_scope($granted)),true);
}
function cms_native_operation_scope(string $operation): ?string {
    // The core dispatcher independently rejects all other native operations.
    return match($operation) {
        'structures.catalog'=>'structures.read',
        'calculation.catalog','calculation.status','calculation.results'=>'calculations.read',
        'calculation.run'=>'calculations.execute',default=>null
    };
}
function cms_native_write_scope(string $operation): ?string {
    return match($operation) {'calculation.submit','calculation.control'=>'calculations.execute',default=>null};
}
function cms_native_origin(string $origin): string {
    if(!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin)
        throw new InvalidArgumentException('Invalid native origin.');
    return $origin;
}
function cms_native_clock(int $now): void {
    if($now<1||$now>PHP_INT_MAX-CMS_NATIVE_REFRESH_TTL) throw new InvalidArgumentException('Invalid native clock.');
}
function cms_native_secret(string $kind): string {
    $prefix=match($kind){'device'=>'sbd_','access'=>'sba_','refresh'=>'sbr_',default=>throw new LogicException('Invalid credential kind.')};
    return $prefix.bin2hex(random_bytes(32));
}
function cms_native_digest($token,string $kind): ?string {
    $prefix=match($kind){'device'=>'sbd_','access'=>'sba_','refresh'=>'sbr_',default=>throw new LogicException('Invalid credential kind.')};
    return is_string($token)&&preg_match('/^'.$prefix.'[a-f0-9]{64}$/D',$token)?hash('sha256',$token):null;
}
function cms_native_user_code(): string {
    $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // 32 characters, no I/O/0/1
    $raw=random_bytes(8);$code='';
    for($i=0;$i<8;++$i) $code.=$alphabet[ord($raw[$i])&31];
    return substr($code,0,4).'-'.substr($code,4);
}
function cms_native_normalize_user_code($code): string {
    if(!is_string($code)||strlen($code)>16) throw new InvalidArgumentException('Invalid device code.');
    $code=strtoupper(trim($code));
    if(!preg_match('/^[A-HJ-NP-Z2-9]{4}-?[A-HJ-NP-Z2-9]{4}$/D',$code)) throw new InvalidArgumentException('Invalid device code.');
    $code=str_replace('-','',$code);return substr($code,0,4).'-'.substr($code,4);
}
function cms_native_user_digest($code): string {return hash('sha256',cms_native_normalize_user_code($code));}
function cms_native_grant_id($id): string {
    if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid native grant.');
    return $id;
}
function cms_native_bearer(array $server): ?string {
    if(isset($server['PHP_AUTH_USER'])||isset($server['PHP_AUTH_PW'])) return null;
    $direct=$server['HTTP_AUTHORIZATION']??null;$redirect=$server['REDIRECT_HTTP_AUTHORIZATION']??null;
    if($direct!==null&&$redirect!==null&&$direct!==$redirect) return null;
    $header=$direct??$redirect;
    if(!is_string($header)||!preg_match('/^Bearer (sba_[a-f0-9]{64})$/iD',$header,$m)) return null;
    return cms_native_digest($m[1],'access')===null?null:$m[1];
}

final class CmsNativeAuthorizationError extends DomainException {
    public function __construct(public readonly string $reason) {parent::__construct('Native authorization denied.');}
}

function cms_native_review_proof(array $review,int $actor,string $origin,$session): string {
    if($actor<1||cms_security_token_digest($session)===null) throw new DomainException('Invalid browser session.');
    return hash_hmac('sha256',json_encode(['native-device-review',cms_native_origin($origin),$actor,$review],JSON_THROW_ON_ERROR),$session);
}
