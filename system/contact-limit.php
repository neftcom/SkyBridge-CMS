<?php
// Bound public form traffic and the size of its on-disk rate log.
function sps_contact_allowed($dir,$ip,$now) {
    $fd=fopen($dir.'/rate.lock','c+');
    if (!$fd || !flock($fd,LOCK_EX)) return false;
    try {
        $log=json_decode(stream_get_contents($fd),true) ?: [];
        $key=hash('sha256',$ip); $active=[];
        foreach ($log as $entry) if ($entry[1]>$now-600) $active[]=$entry;
        $perClient=count(array_filter($active,static fn($entry)=>$entry[0]===$key));
        if ($perClient>=5 || count($active)>=200) return false;
        $active[]=[$key,$now]; rewind($fd); ftruncate($fd,0);
        return fwrite($fd,json_encode($active))!==false;
    } finally { flock($fd,LOCK_UN); fclose($fd); }
}
