<?php
require_once __DIR__.'/storage-atomic.php';

// Keep the existing rate log and lock inode. A damaged log or failed write
// must not reset the limiter or admit a request without recording it.
function sps_contact_allowed($dir,$ip,$now) {
    $fd=null;
    try {
        $fd=sps_storage_lock($dir.'/rate.lock',true,true);
        $raw=stream_get_contents($fd);
        if ($raw===false) throw new RuntimeException('Contact rate log unavailable.');
        $log=$raw===''?[]:json_decode($raw,false,32,JSON_THROW_ON_ERROR);
        if (!is_array($log) || !array_is_list($log) || count($log)>200)
            throw new RuntimeException('Invalid contact rate log.');
        $key=hash('sha256',$ip);$active=[];$perClient=0;
        foreach ($log as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || count($entry)!==2
                || !is_string($entry[0]) || !preg_match('/^[a-f0-9]{64}$/D',$entry[0])
                || !is_int($entry[1]) || $entry[1]<0)
                throw new RuntimeException('Invalid contact rate record.');
            if ($entry[1]<=$now-600) continue;
            $active[]=$entry;
            if ($entry[0]===$key) ++$perClient;
        }
        if ($perClient>=5 || count($active)>=200) return false;
        $active[]=[$key,$now];
        $next=json_encode($active,JSON_THROW_ON_ERROR);
        if (!rewind($fd) || fwrite($fd,$next)!==strlen($next)
            || !ftruncate($fd,strlen($next)) || !fflush($fd))
            throw new RuntimeException('Contact rate log write failed.');
        return true;
    } catch (Throwable $error) {
        error_log('SPS: contact rate state unavailable');
        return false;
    } finally {if (is_resource($fd)) fclose($fd);}
}
