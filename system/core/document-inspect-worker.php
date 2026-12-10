<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-inspect-job.php';

// CLI only. The original source is verified in a DB snapshot. No transaction
// spans pdfinfo; the active lease and original revision gate the handoff.
function cms_document_inspect_run_claim(PDO $db,string $job,string $token,?callable $inspect=null,?callable $clock=null): string {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document inspection only.');
    $clock??=static fn()=>time();$site=defined('DR')?DR:dirname(__DIR__,2);
    $start=cms_transaction($db,static function(PDO $db)use($job,$token,$clock,$site): ?array {
        $now=$clock();$row=cms_scheduler_lock_claim($db,$job,$token,$now);
        if ($row===null||$row['operation']!==CMS_DOCUMENT_INSPECT_OPERATION) return null;
        try {
            $input=cms_document_inspect_row_input($row);
            $live=cms_document_prepare_authorize_inside($db,(int)$row['actor_id'],$input);
            $path=cms_media_materialize($db,$live['row'],$site);
        } catch(InvalidArgumentException|DomainException|JsonException) {
            cms_scheduler_finish($db,$row,'denied',$now,cms_document_inspect_result('changed'));return ['denied'=>true];
        } catch(Throwable) {
            cms_scheduler_finish($db,$row,'denied',$now,cms_document_inspect_result('error'));return ['denied'=>true];
        }
        return compact('row','input','path');
    });
    if ($start===null) return 'stale';if (isset($start['denied'])) return 'denied';
    ['row'=>$row,'input'=>$input,'path'=>$path]=$start;$plan=null;$issue='failed';
    try {
        if ((new finfo(FILEINFO_MIME_TYPE))->file($path)==='application/pdf') {
            if ($inspect===null&&(!cms_pdf_info_binary()||!function_exists('proc_open'))) $issue='unavailable';
            else {
                $count=($inspect??'cms_pdf_info_pages')($path);
                if (is_int($count)) {
                    try {
                        $plan=cms_document_prepare_plan_validate(['schema'=>1,'source'=>$input['source'],'page_count'=>$count,
                            'ranges'=>cms_pdf_page_ranges($input['selection'],$count)]);
                        $issue=null;
                    } catch(InvalidArgumentException) {$issue='invalid-selection';}
                }
            }
        }
    } catch(Throwable) {$issue='error';}
    finally {CmsMediaProjections::release($path);}
    // Child reservation and parent completion commit together. A lost lease
    // or failed transaction can never leave a duplicate/partial handoff.
    return cms_transaction($db,static function(PDO $db)use($row,$input,$plan,$issue,$clock): string {
        $now=$clock();cms_database_reserve_writer($db,'scheduler');
        $live=cms_scheduler_lock_claim($db,$row['job_id'],$row['lease_token'],$now);
        if ($live===null||(int)$live['revision']!==(int)$row['revision']) return 'stale';
        try {
            if (cms_document_inspect_row_input($live)!==$input) throw new DomainException('Inspection request changed.');
            cms_document_prepare_authorize_inside($db,(int)$row['actor_id'],$input);
        } catch(InvalidArgumentException|DomainException|JsonException) {$issue='changed';}
        if ($issue!==null) {
            cms_scheduler_finish($db,$live,'denied',$now,cms_document_inspect_result($issue));return 'denied';
        }
        $key=substr(hash('sha256','cms.document.inspect.child.v1/'.$row['job_id']),0,32);
        $child=cms_document_prepare_enqueue_inside($db,(int)$row['actor_id'],$key,$plan,$now);
        cms_scheduler_finish($db,$live,'completed',$now,cms_document_inspect_result(null,$child['job_id'],$plan['page_count']));
        return 'completed';
    });
}
