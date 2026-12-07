<?php
// The ordinary core scheduler advances one read-only PageSpeed request at a
// time. Explicit per-origin opt-in; no query-bearing URL is sent externally.
// No browser process, provider credential or automatic uncertain replay.
require_once __DIR__.'/crawl.php';
require_once __DIR__.'/browser.php';

function cms_diag_psi_targets(array $crawl,string $mode): iterable {
    if(!in_array($mode,['mobile','desktop','both'],true)) throw new InvalidArgumentException('Invalid browser strategy.');
    $devices=$mode==='both'?['mobile','desktop']:[$mode];
    foreach($crawl['pages'] as $row) {
        if(($row['kind']??null)!=='page'||!in_array($row['status']??null,['ok','warning'],true)||
            !is_string($row['url']??null)||str_contains($row['url'],'?')||cms_diag_url($row['url'],$crawl['origin'])!==$row['url']||
            cms_security_origin($row['url'],true)!==$crawl['origin']) continue;
        foreach($devices as $device) yield ['url'=>$row['url'],'device'=>$device];
    }
}
function cms_diag_psi_endpoint(string $url,string $device): string {
    if(cms_diag_url($url,$url)!==$url||!in_array($device,['mobile','desktop'],true)) throw new InvalidArgumentException('Invalid PageSpeed target.');
    return 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url='.rawurlencode($url).'&strategy='.$device.'&category=performance&category=accessibility&category=best-practices&category=seo&locale=en';
}
class CmsDiagPsiBackoff extends RuntimeException {
    public function __construct(public readonly int $seconds) {parent::__construct('PageSpeed rate limited.');}
}
function cms_diag_psi_request(string $url,string $device,?callable $lookup=null): array {
    if(function_exists('cms_db_exists')&&cms_db_exists()&&cms_db()->inTransaction())
        throw new LogicException('PageSpeed transport requires idle database.');
    $endpoint=cms_diag_psi_endpoint($url,$device);
    $r=cms_net_attempt($endpoint,'GET',['Accept: application/json'],null,[
        'trust'=>'public-dns','ips'=>cms_net_public_dns($endpoint,$lookup),'connect_ms'=>4000,'timeout_ms'=>40000,
        'limit'=>16*1024*1024,'decode'=>true,'capture'=>['retry-after']]);
    if(in_array($r['http']??null,[429,503],true)) {
        $after=$r['headers']['retry-after']??null;$delay=is_string($after)&&ctype_digit($after)?(int)$after:3600;
        throw new CmsDiagPsiBackoff(max(60,min(86400,$delay)));
    }
    if(!$r['ok']||$r['oversize']||$r['http']!==200) throw new RuntimeException('PageSpeed unavailable.');
    $raw=json_decode($r['body'],true,128,JSON_THROW_ON_ERROR);
    if(!is_array($raw)||!str_starts_with(ltrim($r['body']),'{')) throw new RuntimeException('Invalid PageSpeed result.');
    return $raw;
}
function cms_diag_psi_unavailable(string $snapshot,array $crawl,array $target,string $reason): array {
    return cms_diag_fact('unavailable',['version'=>1,'source'=>'pagespeed-api','origin'=>$crawl['origin'],'crawl_snapshot'=>$snapshot,
        'url'=>$target['url'],'final_url'=>null,'observed_at'=>time(),'device'=>$target['device'],'lighthouse_version'=>null,
        'lab'=>[],'lab_coverage'=>'partial','field_url'=>null,'field_origin'=>null,'security'=>[],'audits'=>[],
        'trusted_types'=>'unavailable','webmcp'=>'unavailable','reason'=>$reason]);
}
function cms_diag_psi_measure(string $snapshot,array $crawl,array $target,?callable $request=null): array {
    $request??='cms_diag_psi_request';
    try {
        $raw=$request($target['url'],$target['device']);
        $fact=cms_diag_browser_lighthouse($raw,$snapshot,$crawl,time());
        if($fact['value']['url']!==$target['url']||$fact['value']['device']!==$target['device']) throw new RuntimeException('PageSpeed target mismatch.');
        $fact['value']['source']='pagespeed-api';return $fact;
    } catch(CmsDiagPsiBackoff $e) {throw $e;}
    catch(Throwable) {return cms_diag_psi_unavailable($snapshot,$crawl,$target,'provider-unavailable');}
}
// Caller holds monitor and module-state locks; select one target without
// a duplicated list or a separate queue. Cursor changes only after publish.
function cms_diag_psi_step(array $p,array $crawl,?callable $request=null): array {
    $job=$p['browser_job'];$target=null;$i=0;
    foreach(cms_diag_psi_targets($crawl,$job['mode']) as $row) {if($i++===$job['cursor']) {$target=$row;break;}}
    if($target===null) throw new RuntimeException('Invalid browser cursor.');
    if($job['pending']!==null) {
        // Recover an already published result or record uncertainty; never
        // repeat a possibly dispatched provider request.
        $found=false;
        foreach(cms_diag_history_ids('browser') as $id) {
            if((cms_diag_snapshot($id)['browser_attempt']??null)===$job['pending']) {$found=true;break;}
        }
        if(!$found) cms_diag_browser_store(cms_diag_psi_unavailable($job['snapshot'],$crawl,$target,'interrupted-request'),$job['pending']);
    } else {
        $job['pending']=bin2hex(random_bytes(16));$p['browser_job']=$job;cms_diag_crawl_save($p);
        try {$fact=cms_diag_psi_measure($job['snapshot'],$crawl,$target,$request);}
        catch(CmsDiagPsiBackoff $e) {
            $job['pending']=null;$job['not_before']=time()+$e->seconds;$job['touched']=time();$p['browser_job']=$job;cms_diag_crawl_save($p);
            return ['more'=>false,'result'=>['outcome'=>'browser-backoff','attempted'=>$job['cursor'],'total'=>$job['total']]];
        }
        cms_diag_browser_store($fact,$job['pending']);
    }
    ++$job['cursor'];$job['pending']=null;$job['touched']=time();$p['browser_job']=$job;cms_diag_crawl_save($p);
    return ['more'=>$job['cursor']<$job['total'],'result'=>['outcome'=>'browser-progress','attempted'=>$job['cursor'],'total'=>$job['total']]];
}
function cms_diag_psi_poll(PDO $db,?callable $request=null): array {
    if(PHP_SAPI!=='cli'||$db->inTransaction()) throw new LogicException('Browser worker requires idle CLI.');
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if($guard===null) return ['more'=>false,'result'=>['outcome'=>'busy']];
    $lock=null;
    try {
        if(!Module::enabled('site-diagnostics')) return ['more'=>false,'result'=>['outcome'=>'disabled']];
        $lock=cms_diag_lock();$profiles=cms_diag_crawl_profiles();
        uasort($profiles,static fn($a,$b)=>($a['browser_job']['touched']??0)<=>($b['browser_job']['touched']??0)?:strcmp($a['origin'],$b['origin']));
        foreach($profiles as $p) {
            if($p['browser_mode']==='off'||$p['last_snapshot']===null) continue;
            $job=$p['browser_job'];
            $active=$job!==null&&$job['mode']===$p['browser_mode']&&$job['cursor']<$job['total'];
            $id=$active?$job['snapshot']:$p['last_snapshot'];$crawl=cms_diag_snapshot($id)['facts']['site_crawl']['value']??null;
            if(!is_array($crawl)||$crawl['origin']!==$p['origin']||$crawl['scope']!==$p['scope']||$crawl['outcome']!=='complete'||empty($crawl['coverage']['complete'])) continue;
            if($job!==null&&$job['snapshot']===$id&&$job['mode']===$p['browser_mode']&&$job['cursor']===$job['total']) continue;
            $stamp=cms_transaction($db,static fn(PDO $db)=>cms_diag_crawl_stamp($db,$p['origin']));
            if($stamp===null||!hash_equals($crawl['catalog_stamp'],$stamp)) {
                if($active) {$p['browser_job']=null;cms_diag_crawl_save($p);}continue;
            }
            if($job===null||$job['snapshot']!==$id||$job['mode']!==$p['browser_mode']) {
                $total=iterator_count(cms_diag_psi_targets($crawl,$p['browser_mode']));
                $p['browser_job']=['snapshot'=>$id,'mode'=>$p['browser_mode'],'cursor'=>0,'total'=>$total,'pending'=>null];
                cms_diag_crawl_save($p);if($total===0) continue;
            }
            // Yield after a single provider operation. The existing recurrence
            // controls pacing; the scheduler is not a second browser queue.
            if(($p['browser_job']['not_before']??0)>time()) continue;
            $result=cms_diag_psi_step($p,$crawl,$request);$result['more']=false;return $result;
        }
        return ['more'=>false,'result'=>['outcome'=>'idle']];
    } finally {if(is_resource($lock)) fclose($lock);fclose($guard);}
}
