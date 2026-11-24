<?php
// Reserve an attempt under a file lock before password verification.
function sps_login_window($dir,$ip,$now,$success=false) {
    $key=hash('sha256',$ip); $window=600; $limit=8;
    if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('Не удалось открыть счетчик входа.');
    $f=@fopen($dir.'/'.substr($key,0,2).'.dat','c+');
    if (!$f || !flock($f,LOCK_EX)) throw new RuntimeException('Не удалось открыть счетчик входа.');
    try {
        $raw=stream_get_contents($f);
        $records=$raw==='' ? [] : json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        foreach ($records as $k=>$timestamps) {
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
