<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-prepare-job.php';

// Every invocation advances at most one page. Only the current lease may
// record progress. A late local computation may leave an ordinary private
// derivative, but it cannot revive a paused, cancelled or superseded job.
function cms_document_prepare_claim_live_inside(PDO $db,array $claimed,array $plan,int $now): ?array {
    $row=cms_scheduler_lock_claim($db,$claimed['job_id'],$claimed['lease_token'],$now);
    if ($row===null||(int)$row['revision']!==(int)$claimed['revision']||cms_document_prepare_row_plan($row)!==$plan) return null;
    return cms_document_prepare_authorize_inside($db,(int)$row['actor_id'],$plan);
}
function cms_document_prepare_run_claim(PDO $db,string $job,string $token,?callable $render=null,?callable $clock=null): string {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document preparation only.');
    $clock??=static fn()=>time();$site=defined('DR')?DR:dirname(__DIR__,2);
    $start=cms_transaction($db,static function(PDO $db)use($job,$token,$clock): ?array {
        $now=$clock();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
        if ($row===null||$row['operation']!==CMS_DOCUMENT_PREPARE_OPERATION) return null;
        try {
            $plan=cms_document_prepare_row_plan($row);$p=cms_document_prepare_row_progress($row,$plan);
            if ($p['next_page']===null) throw new DomainException('Document preparation already complete.');
        } catch(InvalidArgumentException|DomainException|JsonException) {
            cms_scheduler_finish($db,$row,'denied',$now);return ['denied'=>true];
        }
        try {cms_document_prepare_authorize_inside($db,(int)$row['actor_id'],$plan);}
        catch(InvalidArgumentException|DomainException) {
            cms_scheduler_finish($db,$row,'denied',$now,cms_document_prepare_progress($plan,$p['ready'],'changed'));return ['denied'=>true];
        }
        return compact('row','plan','p');
    });
    if ($start===null) return 'stale';if (isset($start['denied'])) return 'denied';
    ['row'=>$row,'plan'=>$plan,'p'=>$progress]=$start;
    $page=$progress['next_page'];$address=$plan['source']['address'];
    // Existing raster processor performs bounded Poppler I/O outside the DB
    // transaction. Resolve only the source pinned by this job and its lease.
    $resolve=static function(bool $materialize)use($db,$row,$plan,$site,$clock): ?array {
        return cms_transaction($db,static function(PDO $db)use($row,$plan,$site,$clock,$materialize): ?array {
            $live=cms_document_prepare_claim_live_inside($db,$row,$plan,$clock());
            if ($live===null) return null;
            $descriptor=$live['descriptor'];
            if ($materialize) $descriptor['path']=cms_media_materialize($db,$live['row'],$site);
            return $descriptor;
        });
    };
    $current=static fn(array $source)=>$resolve(false)===$source;
    try {$status=($render??'cms_pdf_raster_prepare')($site,$address,$page,$resolve,$current);}
    catch(DomainException|InvalidArgumentException) {$status='changed';}
    catch(Throwable) {$status='error';}
    return cms_transaction($db,static function(PDO $db)use($row,$plan,$progress,$page,$site,$status,$clock): string {
        $now=$clock();cms_database_reserve_writer($db,'scheduler');
        $liveRow=cms_scheduler_lock_claim($db,$row['job_id'],$row['lease_token'],$now);
        if ($liveRow===null||(int)$liveRow['revision']!==(int)$row['revision']) return 'stale';
        try {
            if (cms_document_prepare_row_plan($liveRow)!==$plan||cms_document_prepare_row_progress($liveRow,$plan)!==$progress)
                throw new DomainException('Job progress changed.');
            $live=cms_document_prepare_authorize_inside($db,(int)$row['actor_id'],$plan);
        }
        catch(InvalidArgumentException|DomainException) {
            cms_scheduler_finish($db,$liveRow,'denied',$now,cms_document_prepare_progress($plan,$progress['ready'],'changed'));return 'denied';
        }
        // A successful processor report is insufficient: require the actual
        // current validated raster before marking this page prepared.
        if (in_array($status,['ready','created'],true)) {
            try {$present=cms_pdf_raster_cached($site,$live['descriptor'],$page)!==null;}
            catch(Throwable) {$present=false;$status='error';}
            if (!$present) $status=$status==='error'?'error':'failed';
            else {
                $p=cms_document_prepare_progress($plan,$progress['ready']+1);
                $done=$p['remaining']===0;cms_scheduler_finish($db,$liveRow,$done?'completed':'queued',$now,$p,!$done);
                return $done?'completed':'yielded';
            }
        }
        $issue=in_array($status,['busy','unavailable','failed','unsupported','changed','error'],true)?$status:'error';
        // Only explicit cache-lock contention retries automatically. A
        // definitive failure stops at the current page; operator may submit
        // a new selection, reusing already prepared current derivatives.
        $retry=$issue==='busy';
        cms_scheduler_finish($db,$liveRow,$retry?'queued':'denied',$now,cms_document_prepare_progress($plan,$progress['ready'],$issue));
        return $retry?'retry':'denied';
    });
}
