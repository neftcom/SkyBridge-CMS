<?php
// The current catalogue is authoritative; this is only an execution cursor and
// last observation per configured source, not a second source or job registry.
require_once __DIR__.'/source-catalog.php';
function sps_digest_scan_clock(): int {return (int)(microtime(true)*1000000);}
function sps_digest_scan_order_guard(array $state,string $source,int $started): void {
    if ($started<1||($state['source_observations'][$source]['started']??0)>$started)
        throw new RuntimeException('A newer source observation is already committed.');
}
function sps_digest_record_scan(array &$state,string $source,string $type,string $stamp,int $started,string $status,array $result): void {
    sps_digest_require_source($state,$source,$type,$stamp);
    sps_digest_scan_order_guard($state,$source,$started);
    if (!in_array($status,['ok','partial','unavailable','interrupted'],true)) throw new LogicException('Invalid scan status.');
    $row=['type'=>$type,'stamp'=>$stamp,'started'=>$started,'checked_at'=>time(),'state'=>$status];
    foreach(['found','selected','added','updated','known','transferred','past','filtered','duplicates'] as $key)
        $row[$key]=is_int($result[$key]??null)&&$result[$key]>=0?$result[$key]:null;
    $row['errors']=isset($result['errors'])&&is_array($result['errors'])?count($result['errors']):null;
    $row['warnings']=isset($result['warnings'])&&is_array($result['warnings'])?count($result['warnings']):null;
    $state['source_observations'][$source]=$row;
}
function sps_digest_scan_observation(array $state,string $source): ?array {
    $row=$state['source_observations'][$source]??null;
    if (!is_array($row)||!in_array($row['state']??null,['ok','partial','unavailable','interrupted'],true)||!is_int($row['checked_at']??null)) return null;
    $row['current']=($row['stamp']??null)===sps_digest_scan_stamp($state,$source,$state['source_types'][$source]??'auto');
    return $row;
}
function sps_digest_scan_cycle(array $state,int $now): array {
    $cycle=$state['scan_cycle']??null;$epoch=$state['settings_epoch']??'';
    if ($cycle!==null) {
        if (!is_array($cycle)||!is_string($cycle['epoch']??null)||!is_int($cycle['cursor']??null)||$cycle['cursor']<0||
            !is_int($cycle['started_at']??null)||!is_int($cycle['failed']??null)||$cycle['failed']<0||
            !array_key_exists('pending',$cycle)) throw new RuntimeException('Invalid source scan checkpoint.');
        // Pending attempts must first be reconciled in the common receipt store.
        if ($cycle['pending']!==null) return $cycle;
        if ($cycle['epoch']===$epoch&&$cycle['cursor']<count($state['sources'])) return $cycle;
    }
    return ['epoch'=>$epoch,'cursor'=>0,'started_at'=>$now,'failed'=>0,'pending'=>null];
}
function sps_digest_scan_next_source(array $state,array &$cycle): ?array {
    if ($cycle['pending']!==null||$cycle['epoch']!==($state['settings_epoch']??'')) throw new LogicException('Source cycle not ready.');
    while ($cycle['cursor']<count($state['sources'])) {
        $source=$state['sources'][$cycle['cursor']];$type=$state['source_types'][$source]??'auto';
        if (sps_digest_source_active($state,$source,$type)) return ['source'=>$source,'type'=>$type,'stamp'=>sps_digest_scan_stamp($state,$source,$type)];
        ++$cycle['cursor'];
    }
    return null;
}
function sps_digest_scan_advance(array &$state,array $job,bool $failed): array {
    $cycle=$state['scan_cycle'];
    if (($cycle['pending']??null)!==$job) throw new DomainException('Source attempt changed.');
    ++$cycle['cursor'];$cycle['pending']=null;if($failed) ++$cycle['failed'];
    $state['scan_cycle']=$cycle;
    // Do not immediately replay the whole cycle after a failed source. The
    // scheduler recurrence controls the next round, while other sources run.
    $more=$cycle['epoch']===($state['settings_epoch']??'')&&$cycle['cursor']<count($state['sources']);
    return ['more'=>$more,'result'=>['outcome'=>$failed?'source-unavailable':'source-processed','source_failures'=>$cycle['failed'],'attempted'=>$cycle['cursor'],'total'=>count($state['sources'])]];
}
