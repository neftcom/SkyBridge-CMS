<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/document-prepare-job.php';
require_once __DIR__.'/document-vision.php';

// A read-only planning contract, not a provider quotation or permission to
// send anything. One selected prepared page corresponds to one planned
// external attempt. No scheduler reservation or provider I/O occurs here.
function cms_document_vision_batch_budget($budget,int $pages): array {
    cms_pdf_raster_page($pages);
    $keys=['currency','estimate_per_page_micros','max_estimated_micros','max_requests'];
    if (!is_array($budget)||!cms_document_structure_keys($budget,$keys)||
        !is_string($budget['currency'])||!preg_match('/^[A-Z]{3}$/D',$budget['currency']))
        throw new InvalidArgumentException('Invalid recognition budget.');
    foreach(array_slice($keys,1) as $k)
        if (!is_int($budget[$k])||$budget[$k]<1) throw new InvalidArgumentException('Invalid recognition budget amount.');
    if ($budget['max_requests']>2147483647) throw new InvalidArgumentException('Invalid recognition request allowance.');
    // Use division before multiplication: an untrusted amount must never
    // overflow into a float. All amounts use 10^-6 currency units.
    if ($pages>$budget['max_requests']||$pages>intdiv($budget['max_estimated_micros'],$budget['estimate_per_page_micros']))
        throw new DomainException('Selected pages exceed the recognition budget.');
    $out=[];foreach($keys as $k) $out[$k]=$budget[$k];
    return $out;
}
function cms_document_vision_batch_binding(?array $access): array {
    if ($access===null||!cms_document_structure_keys($access,['provider','model','stamp'])||
        !is_string($access['provider'])||!preg_match('/^[a-z][a-z0-9-]{0,63}$/D',$access['provider'])||
        !is_string($access['model'])||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$access['model'])||
        !is_string($access['stamp'])||!preg_match('/^[a-f0-9]{64}$/D',$access['stamp']))
        throw new DomainException('Current Vision grant unavailable.');
    return ['provider'=>$access['provider'],'model'=>$access['model'],
        'grant_fingerprint'=>hash('sha256','cms.document.vision.batch.grant.v1/'.$access['stamp'])];
}
function cms_document_vision_batch_plan_validate($plan): array {
    if (!is_array($plan)||!cms_document_structure_keys($plan,['schema','actor','preparation','prepared','binding','budget'])||
        ($plan['schema']??null)!==1||!is_int($plan['actor'])||$plan['actor']<1)
        throw new InvalidArgumentException('Invalid recognition batch plan.');
    $p=$plan['preparation'];$b=$plan['binding'];
    if (!is_array($p)||!cms_document_structure_keys($p,['job_id','revision'])||
        !is_string($p['job_id'])||!is_int($p['revision'])||$p['revision']<1)
        throw new InvalidArgumentException('Invalid preparation receipt.');
    cms_scheduler_key($p['job_id']);
    if (!is_array($b)||!cms_document_structure_keys($b,['provider','model','grant_fingerprint'])||
        !is_string($b['provider'])||!preg_match('/^[a-z][a-z0-9-]{0,63}$/D',$b['provider'])||
        !is_string($b['model'])||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$b['model'])||
        !is_string($b['grant_fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$b['grant_fingerprint']))
        throw new InvalidArgumentException('Invalid recognition binding.');
    $prepared=cms_document_prepare_plan_validate($plan['prepared']);
    $budget=cms_document_vision_batch_budget($plan['budget'],cms_pdf_page_ranges_total($prepared['ranges']));
    return ['schema'=>1,'actor'=>$plan['actor'],'preparation'=>['job_id'=>$p['job_id'],'revision'=>$p['revision']],
        'prepared'=>$prepared,'binding'=>['provider'=>$b['provider'],'model'=>$b['model'],'grant_fingerprint'=>$b['grant_fingerprint']],
        'budget'=>$budget];
}
// Only an actual completed internal preparation receipt can supply the
// page count and selection. Do not accept client-supplied plans or counts.
function cms_document_vision_batch_preview_inside(PDO $db,int $actor,string $job,int $revision,?array $access,array $budget): array {
    cms_document_prepare_owner($db,$actor);cms_scheduler_key($job);
    if ($revision<1) throw new InvalidArgumentException('Invalid preparation revision.');
    $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=? AND actor_id=? AND operation=?',
        [$job,$actor,CMS_DOCUMENT_PREPARE_OPERATION])->fetch();
    if (!$row||$row['state']!=='completed'||(int)$row['paused']!==0||(int)$row['revision']!==$revision)
        throw new DomainException('Completed document preparation unavailable or changed.');
    $prepared=cms_document_prepare_row_plan($row);$progress=cms_document_prepare_row_progress($row,$prepared);
    if ($progress['remaining']!==0||$progress['issue']!==null) throw new DomainException('Document preparation incomplete.');
    cms_document_prepare_authorize_inside($db,$actor,$prepared);
    return cms_document_vision_batch_plan_validate(['schema'=>1,'actor'=>$actor,'preparation'=>['job_id'=>$job,'revision'=>$revision],
        'prepared'=>$prepared,'binding'=>cms_document_vision_batch_binding($access),'budget'=>$budget]);
}
function cms_document_vision_batch_preview(PDO $db,int $actor,string $job,int $revision,?array $access,array $budget): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_vision_batch_preview_inside($db,$actor,$job,$revision,$access,$budget));
}
// Recheck the exact plan against the live source, preparation receipt and
// current grant inside the caller's transaction. Future execution must
// additionally verify the current raster for each page, explicit consent,
// remaining allowance, exclusive lease and durable attempt identity.
function cms_document_vision_batch_assert_current_inside(PDO $db,int $actor,array $plan,?array $access): void {
    $plan=cms_document_vision_batch_plan_validate($plan);
    if ($plan['actor']!==$actor||cms_document_vision_batch_preview_inside($db,$actor,$plan['preparation']['job_id'],
        $plan['preparation']['revision'],$access,$plan['budget'])!==$plan)
        throw new DomainException('Recognition plan or grant changed.');
}
function cms_document_vision_batch_summary(array $plan): array {
    $plan=cms_document_vision_batch_plan_validate($plan);$budget=$plan['budget'];
    $pages=cms_pdf_page_ranges_total($plan['prepared']['ranges']);
    return ['mode'=>'preview-only','preparation'=>$plan['preparation'],'source'=>$plan['prepared']['source'],
        'page_count'=>$plan['prepared']['page_count'],'ranges'=>$plan['prepared']['ranges'],'planned_requests'=>$pages,
        'provider'=>$plan['binding']['provider'],'model'=>$plan['binding']['model'],'budget'=>$budget,
        'estimated_total_micros'=>$pages*$budget['estimate_per_page_micros'],
        'estimate_basis'=>'operator-supplied-per-page','provider_cost_verified'=>false,'dispatch_authorized'=>false];
}
