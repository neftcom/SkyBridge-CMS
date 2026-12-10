<?php
// Included after the actual prepared disjoint PDF selection completes.
require_once $root.'/system/core/site-editor/document-vision-batch-plan.php';
$visionAccess=['provider'=>'openai','model'=>'gpt-4.1','stamp'=>str_repeat('a',64)];
$visionBudget=['currency'=>'USD','estimate_per_page_micros'=>12500,'max_estimated_micros'=>37500,'max_requests'=>3];
$visionRevision=(int)$read($id)['revision'];$visionJob=$id;
$visionCounts=static fn()=>[(int)$db->query('SELECT count(*) FROM core_scheduled_operations')->fetchColumn(),
    (int)$db->query('SELECT count(*) FROM core_operation_events')->fetchColumn(),
    (int)$db->query("SELECT count(*) FROM core_records WHERE space='private'")->fetchColumn()];
$visionBefore=$visionCounts();
$visionPreview=static fn(array $budget,?array $access=null,int $actor=1,?int $revision=null)=>
    cms_document_vision_batch_preview($db,$actor,$visionJob,$revision??$visionRevision,$access??$visionAccess,$budget);
$visionPlan=$visionPreview($visionBudget);$summary=cms_document_vision_batch_summary($visionPlan);
dp_check($visionPlan['prepared']===$plan&&$summary['ranges']===[[1,2],[4,4]]&&$summary['planned_requests']===3,'recognition uses real completed selection');
dp_check($summary['estimated_total_micros']===37500&&$summary['budget']===$visionBudget&&!$summary['provider_cost_verified']&&
    !$summary['dispatch_authorized']&&$summary['mode']==='preview-only','exact integer estimate, explicitly not a provider quote or grant');
dp_check(!str_contains(json_encode($summary),$visionAccess['stamp'])&&!isset($summary['grant_fingerprint'])&&
    $visionPlan['binding']['grant_fingerprint']!==$visionAccess['stamp'],'preview does not reveal the grant stamp');
foreach([['max_requests'=>2],['max_estimated_micros'=>37499],['estimate_per_page_micros'=>PHP_INT_MAX],
    ['estimate_per_page_micros'=>0],['estimate_per_page_micros'=>'12500'],['currency'=>'usd'],['max_requests'=>2147483648],
    ['unexpected'=>true]] as $bad) dp_reject(fn()=>$visionPreview(array_replace($visionBudget,$bad)));
dp_reject(fn()=>cms_document_vision_batch_preview($db,1,$visionJob,$visionRevision,null,$visionBudget));
dp_reject(fn()=>$visionPreview($visionBudget,array_replace($visionAccess,['stamp'=>'bad'])));
dp_reject(fn()=>$visionPreview($visionBudget,null,2));
dp_reject(fn()=>$visionPreview($visionBudget,null,1,$visionRevision-1));
dp_reject(fn()=>cms_document_vision_batch_preview($db,1,str_repeat('0',32),$visionRevision,$visionAccess,$visionBudget));
$visionCheck=static fn(array $p,?array $a,int $actor=1)=>cms_transaction($db,
    static fn(PDO $db)=>cms_document_vision_batch_assert_current_inside($db,$actor,$p,$a));
$visionCheck($visionPlan,$visionAccess);dp_check(true,'live completed preparation and grant rechecked');
dp_reject(fn()=>$visionCheck($visionPlan,array_replace($visionAccess,['stamp'=>str_repeat('b',64)])));
dp_reject(fn()=>$visionCheck($visionPlan,array_replace($visionAccess,['model'=>'different-model'])));
dp_reject(fn()=>$visionCheck($visionPlan,null));
dp_reject(fn()=>$visionCheck($visionPlan,$visionAccess,2));
$tampered=$visionPlan;$tampered['prepared']['ranges']=[[1,1]];
dp_reject(fn()=>$visionCheck($tampered,$visionAccess));
$huge=['currency'=>'EUR','estimate_per_page_micros'=>1,'max_estimated_micros'=>2147483647,'max_requests'=>2147483647];
dp_check(cms_document_vision_batch_budget($huge,2147483647)===$huge,'large bounded selection is not expanded');
dp_reject(fn()=>cms_document_vision_batch_budget(array_replace($huge,['estimate_per_page_micros'=>PHP_INT_MAX]),2));
dp_check($visionCounts()===$visionBefore,'preview and all rejected cases write no scheduler, journal or archive records');
