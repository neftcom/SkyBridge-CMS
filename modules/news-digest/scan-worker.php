<?php
require_once __DIR__.'/source-scan.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
// One source per scheduler invocation. The durable cursor is saved in the
// existing catalogue header; the common journal owns the execution phase.
function sps_digest_scan_poll(PDO $db,?callable $fetch=null): array {
    if ($db->inTransaction()) throw new LogicException('Digest scan requires idle database.');
    if (!class_exists('Module')||!Module::enabled('news-digest')) return ['more'=>false,'result'=>['outcome'=>'disabled']];
    $adapter='news-digest.scan';
    $reserved=sps_digest_change(static function(array &$state,PDO $db) use($adapter): array {
        $now=time();$cycle=sps_digest_scan_cycle($state,$now);$state['scan_cycle']=$cycle;
        $job=$cycle['pending'];
        if ($job!==null) {
            if (!is_array($job)||!cms_core_event_detail_id($job['attempt']??null)||!is_string($job['source']??null)||
                !is_string($job['type']??null)||!cms_core_event_detail_id($job['stamp']??null,64)||!is_int($job['started']??null)||!is_int($job['reserved_at']??null))
                throw new RuntimeException('Invalid source attempt.');
            if ($now-$job['reserved_at']<180) return ['out'=>['more'=>false,'result'=>['outcome'=>'source-busy']]];
            $scope=hash('sha256',$job['source']);$phase=cms_external_attempt_phase($db,$adapter,$scope,$job['attempt']);
            if ($phase==='started') {
                if (!cms_external_expire_unclaimed_inside($db,$adapter,$scope,$job['attempt'],null,$now,$now-180))
                    return ['out'=>['more'=>false,'result'=>['outcome'=>'source-busy']]];
            } elseif ($phase==='claimed') cms_external_receipt_inside($db,$adapter,$scope,$job['attempt'],null,'abandoned',$now);
            elseif (!in_array($phase,['expired','abandoned','cancelled','failed','completed'],true)) throw new RuntimeException('Missing source receipt.');
            try {sps_digest_record_scan($state,$job['source'],$job['type'],$job['stamp'],$job['started'],'interrupted',[]);} catch(RuntimeException) {}
            return ['out'=>sps_digest_scan_advance($state,$job,true)];
        }
        $next=sps_digest_scan_next_source($state,$cycle);$state['scan_cycle']=$cycle;
        if ($next===null) return ['out'=>['more'=>false,'result'=>['outcome'=>'idle','source_failures'=>$cycle['failed']]]];
        $job=$next+['attempt'=>bin2hex(random_bytes(16)),'started'=>sps_digest_scan_clock(),'reserved_at'=>$now];
        $state['scan_cycle']['pending']=$job;
        cms_external_receipt_inside($db,$adapter,hash('sha256',$job['source']),$job['attempt'],null,'started',$now);
        return ['job'=>$job,'settings'=>array_diff_key($state,['items'=>true])];
    },$db,[]);
    if (isset($reserved['out'])) return $reserved['out'];
    $job=$reserved['job'];$source=$job['source'];$type=$job['type'];$stamp=$job['stamp'];$id=$job['attempt'];$scope=hash('sha256',$source);
    $guard=static function()use($db,$job,$source,$type,$stamp): void {
        if (!Module::enabled('news-digest')) throw new DomainException('Digest module disabled.');
        $state=sps_digest_header($db);sps_digest_require_source($state,$source,$type,$stamp);
        if (($state['scan_cycle']['pending']??null)!==$job) throw new DomainException('Source attempt changed.');
    };
    $failure=null;
    $finish=static function(?array $collected)use($db,$adapter,$job,$source,$type,$stamp,$id,$scope): array {
        return sps_digest_change(static function(array &$state,PDO $db)use($collected,$adapter,$job,$source,$type,$stamp,$id,$scope): array {
            if (($state['scan_cycle']['pending']??null)!==$job) throw new DomainException('Source attempt changed.');
            $failed=$collected===null;
            if ($failed) {
                try {sps_digest_record_scan($state,$source,$type,$stamp,$job['started'],'unavailable',[]);} catch(RuntimeException) {}
            } else {
                $result=sps_digest_scan_apply($state,$source,$type,$stamp,$job['started'],$collected,$db);
                $failed=!empty($result['errors']);
            }
            cms_external_receipt_inside($db,$adapter,$scope,$id,null,$failed?'failed':'completed',time());
            $out=sps_digest_scan_advance($state,$job,$failed);
            if (!$failed||isset($result)) $out['result']['added']=$result['added'];
            return $out;
        },$db,$collected===null?[]:sps_digest_import_selection($collected['entries']));
    };
    try {
        return cms_external_run_reserved($db,$adapter,$scope,$id,null,$guard,static fn()=>null,
            static function()use($job,$fetch,$reserved): ?array {
                $deadline=hrtime(true)+45_000_000_000;
                $read=$fetch??static function(string $url)use($deadline): array {
                    $remaining=(int)(($deadline-hrtime(true))/1_000_000);
                    if ($remaining<1) throw new RuntimeException('Source scan budget exhausted.');
                    return sps_digest_fetch_document($url,false,null,min(18000,$remaining));
                };
                try {return sps_digest_scan_collect($job['source'],$job['type'],null,$read,$reserved['settings']);}
                catch(Throwable $e) {error_log('CMS: digest source unavailable: '.get_class($e));return null;}
            },$finish,static function()use($db,$adapter,$scope,$id,$finish,&$failure): void {
                if (cms_external_attempt_phase($db,$adapter,$scope,$id)==='claimed') $failure=$finish(null);
            });
    } catch(Throwable $e) {
        if ($failure!==null) return $failure;
        throw $e;
    }
}
