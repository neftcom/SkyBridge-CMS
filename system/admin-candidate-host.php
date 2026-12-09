<?php
// The development host gate is separate from signed updates.
function sps_candidate_host_socket(string $site): string {
    return '/run/skybridge-cms-candidates/'.substr(hash('sha256',$site),0,24).'/candidate.sock';
}
function sps_candidate_host_enabled(string $site): bool {
    foreach (['.cms-update-agent','.cms-update-fence'] as $name)
        if(file_exists($site.'/'.$name)||is_link($site.'/'.$name)) return false;
    return file_exists(sps_candidate_host_socket($site));
}
function sps_candidate_host_request(string $site,array $request): array {
    if(!sps_candidate_host_enabled($site)) throw new RuntimeException('up_agent_offline');
    $socket=@stream_socket_client('unix://'.sps_candidate_host_socket($site),$errno,$error,1,STREAM_CLIENT_CONNECT);
    if(!$socket) throw new RuntimeException('up_agent_offline');
    try {
        stream_set_timeout($socket,3);
        $raw=json_encode($request,JSON_THROW_ON_ERROR)."\n";
        for($i=0;$i<strlen($raw);$i+=$n) {
            $n=fwrite($socket,substr($raw,$i));
            if(!$n) throw new RuntimeException('up_agent_offline');
        }
        $line=fgets($socket,65537);
        if(!is_string($line)||!str_ends_with($line,"\n")||stream_get_meta_data($socket)['timed_out'])
            throw new RuntimeException('up_agent_offline');
        $reply=json_decode($line,true,24,JSON_THROW_ON_ERROR);
        if(!is_array($reply)||($reply['ok']??null)!==true) throw new RuntimeException('up_agent_rejected');
        return $reply;
    } finally {fclose($socket);}
}
function sps_candidate_host_model(array $reply): array {
    $labels=['unapproved'=>'up_candidate_host_unapproved','available'=>'up_candidate_host_available',
        'preparing'=>'mt_queued','prepared'=>'up_candidate_host_prepared','applying'=>'mt_queued',
        'accepted'=>'mt_accepted','failed'=>'mt_failed','recovery_required'=>'up_agent_recovery','offline'=>'up_agent_offline'];
    $phase=$reply['phase']??null;
    if(!is_string($phase)||!isset($labels[$phase])) $phase='offline';
    $offer=null;
    if(is_array($reply['offer']??null)) {
        try {$offer=sps_release_candidate_offer(json_encode($reply['offer'],JSON_THROW_ON_ERROR));}
        catch(Throwable $e) {$phase='offline';}
    }
    if(!in_array($phase,['unapproved','offline'],true)&&$offer===null) $phase='offline';
    return ['phase'=>$phase,'label'=>$labels[$phase],'offer'=>$offer];
}
function sps_candidate_host_status(string $site): array {
    try {return sps_candidate_host_model(sps_candidate_host_request($site,['operation'=>'status']));}
    catch(Throwable $e) {return sps_candidate_host_model(['phase'=>'offline']);}
}
function sps_candidate_host_action(string $site,array $model,string $operation,$build,$sha): void {
    $offer=$model['offer']??null;$phase=$model['phase']??'offline';
    if(!is_array($offer)||!is_string($build)||$build!==(string)$offer['build']||
        !is_string($sha)||!hash_equals($offer['sha256'],$sha)||
        !(($operation==='prepare'&&in_array($phase,['available','failed'],true))||
            ($operation==='apply'&&$phase==='prepared'))) throw new RuntimeException('mt_stale');
    $reply=sps_candidate_host_model(sps_candidate_host_request($site,['operation'=>$operation,'build'=>$offer['build'],'sha256'=>$sha]));
    if($reply['phase']!==($operation==='prepare'?'preparing':'applying')||$reply['offer']!==$offer)
        throw new RuntimeException('up_agent_rejected');
}
