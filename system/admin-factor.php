<?php
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

function sps_factor_marker() {
    $file=sps_data_path('config/admin-factor.dat');
    if (!file_exists($file)) {
        // A content-only restore or a new release may omit the local marker.
        $dir=sps_data_path('private/login');
        if (file_exists($dir) && !is_dir($dir)) throw new RuntimeException('Проверьте состояние защиты входа.');
        $states=is_dir($dir)?glob($dir.'/on-*.json'):[];
        if ($states===false || count($states)>1) throw new RuntimeException('Проверьте состояние защиты входа.');
        if (!$states) return '';
        $marker=basename($states[0],'.json');
    } else {
        if (!is_file($file) || ($marker=@file_get_contents($file))===false)
            throw new RuntimeException('Проверьте настройки защиты входа.');
    }
    if (!preg_match('/^(on|off)-[0-9a-f]{32}$/D',$marker)) throw new RuntimeException('Проверьте настройки защиты входа.');
    if (str_starts_with($marker,'on-') && !is_file(sps_data_path('private/login/'.$marker.'.json')))
        throw new RuntimeException('Проверьте состояние защиты входа.');
    return $marker;
}
function sps_factor_lock() {
    return sps_storage_lock(sps_data_path('config/admin-factor.lock'),true);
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
    $lock=sps_factor_lock();
    try {
        if ($expected!==sps_factor_marker() || str_starts_with($expected,'on-')) throw new RuntimeException('Обновите страницу настроек.');
        if (!is_string($secret) || !preg_match('/^[A-Z2-7]{32}$/D',$secret))
            throw new RuntimeException('Некорректный ключ приложения.');
        $step=sps_factor_step($secret,$code,-1,time());
        if ($step===null) throw new RuntimeException('Код не подходит. Проверьте время и код в приложении.');
        $codes=[];$hashes=[];
        for ($i=0;$i<8;$i++) {
            $raw=strtoupper(bin2hex(random_bytes(10)));
            $codes[]=implode('-',str_split($raw,5));$hashes[]=hash('sha256',$raw);
        }
        $marker='on-'.bin2hex(random_bytes(16));$path=sps_private_area('login').'/'.$marker.'.json';
        sps_storage_atomic($path,json_encode(['secret'=>$secret,'last'=>$step,'codes'=>$hashes],JSON_THROW_ON_ERROR));
        try { sps_storage_atomic(sps_data_path('config/admin-factor.dat'),$marker); }
        catch (Throwable $e) {unlink($path);throw $e;}
        return [$marker,$codes];
    } finally {fclose($lock);}
}
// The state update makes both time codes and recovery codes single-use.
function sps_factor_auth($code,$disable=false,$expected=null) {
    $initial=sps_factor_marker();
    if (!$disable && $expected===null && !str_starts_with($initial,'on-')) return $initial;
    $lock=sps_factor_lock();
    try {
        $marker=sps_factor_marker();
        if ($expected!==null && $marker!==$expected) return false;
        if (!str_starts_with($marker,'on-')) return $disable?false:$marker;
        $path=sps_private_area('login').'/'.$marker.'.json';
        $state=sps_storage_json_read($path);
        if (!is_string($state['secret'] ?? null) || !preg_match('/^[A-Z2-7]{32}$/D',$state['secret'])
            || !is_int($state['last'] ?? null) || $state['last']<0
            || !is_array($state['codes'] ?? null) || !array_is_list($state['codes']) || count($state['codes'])>8)
            throw new RuntimeException('Проверьте состояние защиты входа.');
        foreach ($state['codes'] as $digest)
            if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest))
                throw new RuntimeException('Проверьте состояние защиты входа.');
        $code=is_string($code)?strtoupper(trim($code)):'';
        $step=sps_factor_step($state['secret'],$code,$state['last'],time());
        if ($step!==null) $state['last']=$step;
        else {
            $hash=hash('sha256',str_replace('-','',$code));
            $found=array_search($hash,$state['codes'],true);
            if ($found===false) return false;
            array_splice($state['codes'],$found,1);
        }
        if ($disable) {
            $marker='off-'.bin2hex(random_bytes(16));
            sps_storage_atomic(sps_data_path('config/admin-factor.dat'),$marker);
            unlink($path);
        } else sps_storage_atomic($path,json_encode($state,JSON_THROW_ON_ERROR));
        return $marker;
    } finally {fclose($lock);}
}
