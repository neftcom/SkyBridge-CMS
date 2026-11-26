<?php
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/private-storage.php';
// Reserve an attempt under a file lock before password verification.
function sps_login_window($dir,$ip,$now,$success=false) {
    $key=hash('sha256',$ip); $window=600; $limit=8;
    sps_private_mkdir($dir);
    $f=sps_storage_lock($dir.'/'.substr($key,0,2).'.dat',true,true);
    try {
        $raw=stream_get_contents($f);
        if ($raw===false) throw new RuntimeException('Не удалось прочитать счетчик входа.');
        $records=$raw==='' ? [] : json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($records)) throw new RuntimeException('Поврежден счетчик входа.');
        foreach ($records as $k=>$timestamps) {
            if (!is_string($k) || !preg_match('/^[a-f0-9]{64}$/D',$k) || !is_array($timestamps) || !array_is_list($timestamps))
                throw new RuntimeException('Поврежден счетчик входа.');
            foreach ($timestamps as $t) if (!is_int($t) || $t<0)
                throw new RuntimeException('Поврежден счетчик входа.');
            $timestamps=array_values(array_filter($timestamps,static fn($t)=>$t>$now-$window));
            if ($timestamps) $records[$k]=$timestamps;
            else unset($records[$k]);
        }
        if ($success) unset($records[$key]);
        else {
            $times=$records[$key] ?? [];
            if (count($times)>=$limit) return max(1,$times[0]+$window-$now);
            $records[$key][]=$now;
        }
        $update=json_encode($records,JSON_THROW_ON_ERROR);
        rewind($f);
        if (fwrite($f,$update)!==strlen($update) || !ftruncate($f,strlen($update)) || !fflush($f)) throw new RuntimeException('Не удалось записать счетчик входа.');
        return 0;
    } finally {flock($f,LOCK_UN);fclose($f);}
}
