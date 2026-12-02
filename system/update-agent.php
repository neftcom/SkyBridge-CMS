<?php
// This interface sends only the authenticated owner's choice, never shell commands.
function sps_agent_registered(string $site): bool {
    $path=$site.'/.cms-update-agent';return is_file($path)&&!is_link($path)&&realpath($path)===$path;
}
function sps_agent_request(string $site,array $request): array {
    $socket='/run/skybridge-cms-updater/'.substr(hash('sha256',$site),0,24).'/agent.sock';
    $stream=@stream_socket_client('unix://'.$socket,$errno,$error,2,STREAM_CLIENT_CONNECT);
    if (!$stream) throw new RuntimeException('up_agent_offline');
    try {
        stream_set_timeout($stream,$request['operation']==='check'?50:5);
        $raw=json_encode($request,JSON_THROW_ON_ERROR)."\n";
        for($offset=0;$offset<strlen($raw);$offset+=$n) {
            $n=fwrite($stream,substr($raw,$offset));if (!$n) throw new RuntimeException('up_agent_offline');
        }
        $line=fgets($stream,262145);
        if (!is_string($line)||!str_ends_with($line,"\n")||stream_get_meta_data($stream)['timed_out']) throw new RuntimeException('up_agent_offline');
        $reply=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($reply)||($reply['ok']??null)!==true) throw new RuntimeException('up_agent_rejected');
        return $reply;
    } finally {fclose($stream);}
}
function sps_agent_phase_label(string $phase): string {
    return match($phase) {
        'idle'=>'up_agent_ready','offline'=>'up_agent_offline','queued'=>'mt_queued',
        'preparing'=>'up_agent_preparing','quiescing','backup'=>'mt_backup','switching','migrating'=>'mt_switching',
        'starting','committed'=>'up_agent_starting','reverting','restored'=>'mt_reverting',
        'accepted'=>'mt_accepted','rolled_back'=>'mt_rolled_back','failed'=>'mt_failed','recovery_required'=>'up_agent_recovery',
        default=>'up_agent_offline'
    };
}
function sps_agent_busy(string $phase): bool {return in_array($phase,['queued','preparing','quiescing','backup','switching','migrating','starting','committed','reverting','restored'],true);}
function sps_agent_normalize_status($value): array {
    $phase=is_array($value)&&is_string($value['phase']??null)?$value['phase']:'offline';
    if (sps_agent_phase_label($phase)==='up_agent_offline') $phase='offline';
    $build=is_array($value)&&is_int($value['build']??null)&&$value['build']>=0?$value['build']:0;
    return ['phase'=>$phase,'build'=>$build,'label'=>sps_agent_phase_label($phase),'busy'=>sps_agent_busy($phase)];
}
function sps_agent_status(string $site): array {
    try {return sps_agent_normalize_status(sps_agent_request($site,['operation'=>'status'])['status']??null);}
    catch(Throwable $e) {return sps_agent_normalize_status(null);}
}
function sps_agent_checked_offer(string $site): array {
    $reply=sps_agent_request($site,['operation'=>'check']);return sps_release_offer(json_encode($reply['offer']??null,JSON_THROW_ON_ERROR));
}
function sps_agent_apply(string $site,array $offer,$build,$sha): array {
    if (!is_string($build)||$build!==(string)$offer['build']||!is_string($sha)||!hash_equals($offer['sha256'],$sha)) throw new RuntimeException('mt_stale');
    $reply=sps_agent_request($site,['operation'=>'apply','build'=>$offer['build'],'sha256'=>$offer['sha256']]);
    $status=sps_agent_normalize_status($reply['status']??null);
    if ($status['phase']!=='queued'||$status['build']!==$offer['build']) throw new RuntimeException('up_agent_rejected');
    return $status;
}
