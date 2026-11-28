<?php
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

require_once __DIR__.'/core/owner.php';
function sps_factor_marker() {
    $marker=cms_owner_row()['factor_marker']??'';
    if ($marker!==''&&!preg_match('/^(on|off)-[a-f0-9]{32}$/D',$marker)) throw new RuntimeException('Invalid second-factor state.');
    return $marker;
}
function sps_factor_secret() {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';
    foreach (str_split(random_bytes(32)) as $byte) $secret.=$alphabet[ord($byte)&31];
    return $secret;
}
function sps_factor_code($secret,$step,$digits=6) {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';
    foreach (str_split($secret) as $c) {
        $i=strpos($alphabet,$c);
        if ($i===false) throw new RuntimeException('Некорректный ключ приложения.');
        $bits.=str_pad(decbin($i),5,'0',STR_PAD_LEFT);
    }
    $key='';
    foreach (str_split($bits,8) as $chunk) if (strlen($chunk)===8) $key.=chr(bindec($chunk));
    $mac=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$key,true);
    $offset=ord($mac[19])&15;
    $value=unpack('N',substr($mac,$offset,4))[1]&0x7fffffff;
    return str_pad((string)($value%(10**$digits)),$digits,'0',STR_PAD_LEFT);
}
function sps_factor_step($secret,$code,$last,$now) {
    if (!is_string($code) || !preg_match('/^[0-9]{6}$/D',$code)) return null;
    $step=intdiv($now,30);
    foreach ([$step,$step-1,$step+1] as $candidate)
        if ($candidate>$last && hash_equals(sps_factor_code($secret,$candidate),$code)) return $candidate;
    return null;
}
function sps_factor_enable($expected,$secret,$code) {
    if (!is_string($secret)||!preg_match('/^[A-Z2-7]{32}$/D',$secret)) throw new InvalidArgumentException('Invalid authenticator key.');
    return cms_transaction(cms_db(),static function(PDO $db) use($expected,$secret,$code) {
        $owner=cms_owner_row($db);
        if (!$owner||$owner['factor_marker']!==$expected||str_starts_with($expected,'on-')) throw new DomainException('Second-factor settings changed.');
        $step=sps_factor_step($secret,$code,-1,time());
        if ($step===null) throw new DomainException('Invalid authenticator code.');
        $codes=[];$hashes=[];
        for ($i=0;$i<8;$i++) {
            $raw=strtoupper(bin2hex(random_bytes(10)));
            $codes[]=implode('-',str_split($raw,5));$hashes[]=hash('sha256',$raw);
        }
        $marker='on-'.bin2hex(random_bytes(16));
        cms_query($db,'UPDATE core_site_owner SET factor_marker=?,factor_json=? WHERE singleton=1',
            [$marker,json_encode(['secret'=>$secret,'last'=>$step,'codes'=>$hashes],JSON_THROW_ON_ERROR)]);
        return [$marker,$codes];
    });
}
// TOTP and recovery codes are consumed in the same SQL transaction.
function sps_factor_auth($code,$disable=false,$expected=null) {
    if (!cms_db_exists()) return false;
    return cms_transaction(cms_db(),static function(PDO $db) use($code,$disable,$expected) {
        $owner=cms_owner_row($db);
        if (!$owner) return false;
        $marker=$owner['factor_marker'];
        if ($expected!==null&&$marker!==$expected) return false;
        if ($marker!==''&&!preg_match('/^(on|off)-[a-f0-9]{32}$/D',$marker)) throw new RuntimeException('Invalid second-factor state.');
        if (!str_starts_with($marker,'on-')) return $disable?false:$marker;
        $state=json_decode($db->query('SELECT factor_json FROM core_site_owner WHERE singleton=1')->fetchColumn(),true,32,JSON_THROW_ON_ERROR);
        if (!is_string($state['secret']??null)||!preg_match('/^[A-Z2-7]{32}$/D',$state['secret'])||!is_int($state['last']??null)||$state['last']<0||
            !is_array($state['codes']??null)||!array_is_list($state['codes'])||count($state['codes'])>8) throw new RuntimeException('Invalid second-factor state.');
        foreach($state['codes'] as $digest) if (!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new RuntimeException('Invalid second-factor state.');
        $code=is_string($code)?strtoupper(trim($code)):'';
        $step=sps_factor_step($state['secret'],$code,$state['last'],time());
        if ($step!==null) $state['last']=$step;
        else {
            $hash=hash('sha256',str_replace('-','',$code));
            $found=array_search($hash,$state['codes'],true);
            if ($found===false) return false;
            array_splice($state['codes'],$found,1);
        }
        if ($disable) {$marker='off-'.bin2hex(random_bytes(16));$state=(object)[];}
        cms_query($db,'UPDATE core_site_owner SET factor_marker=?,factor_json=? WHERE singleton=1',[$marker,json_encode($state,JSON_THROW_ON_ERROR)]);
        return $marker;
    });
}
