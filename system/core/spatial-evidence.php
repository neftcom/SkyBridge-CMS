<?php
// SPDX-License-Identifier: MIT
// Only a reviewed saved Geometry result is accepted, never browser supplied
// coordinates, a free-form field selector or a technical block invocation.
require_once __DIR__.'/calculation-evidence.php';
require_once __DIR__.'/visualizer/evidence.php';
require_once __DIR__.'/scheduler-analysis.php';
require_once __DIR__.'/module-evidence.php';
require_once dirname(__DIR__).'/database/adapter.php';
const CMS_SPATIAL_PREVIEW_ROWS=32;
const CMS_SPATIAL_PREVIEW_RESULTS=4;
function cms_selected_spatial_read(PDO $db,int $actor,array $input): array {
    cms_core_api_input_definition(cms_selected_evidence_core_sources()['calculation.spatial_points'],$input);
    $receipt=cms_calculation_evidence_ref($input['calculation']);
    if($receipt['operation']!=='block.geometry.circle_points'||$receipt['operation_version']!==1)
        throw new DomainException('Spatial result unavailable.');
    $source=cms_calculation_evidence($db,$actor,$receipt);
    return cms_selected_spatial_project($source,$input['columns'],$input['rows']);
}
function cms_selected_spatial_project(array $source,array $columns,array $rows): array {
    $data=cms_visualizer_project_rows(['rows'=>$source['result']['points'],'columns'=>[
        ['id'=>'x','label'=>'X (caller coordinate units)','kind'=>'number','field'=>'x'],
        ['id'=>'y','label'=>'Y (caller coordinate units)','kind'=>'number','field'=>'y']]]);
    $selected=cms_visualizer_select_data($data+['columns'=>$columns,'rows'=>$rows]);
    // Preserve saved provenance and source positions; no geometric inference.
    return ['calculation_operation'=>$source['operation'],'calculation_version'=>$source['operation_version'],
        'calculation_sha256'=>$source['result_sha256'],'data_revision'=>$source['data_revision'],
        'units'=>$source['units'],'precision'=>$source['precision']]+$selected;
}
function cms_selected_spatial_source(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_core_api_require_context($context,$db,$actor,false,true);
    return cms_selected_spatial_read($db,$actor,$input);
}

// The browser offers only the user's completed reviewed saved results, not
// a free-form operation, an input archive, or a fresh technical calculation.
function cms_spatial_preview_input(array $receipt,array $source): array {
    $n=min(CMS_SPATIAL_PREVIEW_ROWS,count($source['result']['points']));
    if($n<1) throw new DomainException('No spatial points available.');
    return ['calculation'=>$receipt,'columns'=>['x','y'],'rows'=>range(0,$n-1)];
}
function cms_spatial_preview_candidates(PDO $db,int $actor): array {
    cms_scheduler_analysis_browser_actor($db,$actor);
    cms_calculation_account($db,$actor);
    $op='block.geometry.circle_points';
    $operation=cms_database_json_text_sql($db,'j.input_json','operation',true);
    $sql="SELECT j.job_id,j.revision,j.execute_at,i.position,i.result_sha256
        FROM core_scheduled_operations j JOIN core_calculation_items i ON i.job_id=j.job_id
        WHERE j.actor_id=? AND j.operation='calculation.batch' AND j.state='completed'
        AND j.last_result_json IS NULL AND $operation=?
        AND i.result_sha256 IS NOT NULL AND i.result_json IS NOT NULL AND length(i.result_json)<=?
        ORDER BY j.created_at DESC,j.job_id,i.position LIMIT ?";
    $out=[];
    foreach(cms_query($db,$sql,[$actor,$op,CMS_CALCULATION_EVIDENCE_BYTES,CMS_SPATIAL_PREVIEW_RESULTS])->fetchAll() as $row) {
        try {
            $ref=['operation'=>$op,'operation_version'=>1,'job_id'=>$row['job_id'],
                'revision'=>(int)$row['revision'],'position'=>(int)$row['position'],'result_sha256'=>$row['result_sha256']];
            $source=cms_calculation_evidence($db,$actor,$ref);
            $input=cms_spatial_preview_input($ref,$source);
            $result=cms_selected_spatial_project($source,$input['columns'],$input['rows']);
            $out[]=['receipt'=>cms_selected_evidence_receipt('calculation.spatial_points',1,$input,$result),
                'dataset'=>$result['dataset'],'execute_at'=>(int)$row['execute_at'],'position'=>(int)$row['position'],
                'total'=>count($source['result']['points']),'units'=>$result['units'],'precision'=>$result['precision']];
        } catch(DomainException|InvalidArgumentException|JsonException $e) {
            // An unavailable or corrupt source must never become an option.
            continue;
        }
    }
    return $out;
}
// 1-based visible row numbers only, no ranges, expressions or unseen points.
// Preserve source order even when a user enters numbers in another order.
function cms_spatial_preview_rows(string $raw,array $visible): array {
    if(strlen($raw)>128) throw new InvalidArgumentException('Spatial row selection budget.');
    if(trim($raw)==='') return $visible;
    $chosen=[];
    foreach(explode(',',$raw) as $part) {
        if(!preg_match('/^\s*([1-9][0-9]?)\s*$/D',$part,$m)) throw new InvalidArgumentException('Invalid spatial row.');
        $i=(int)$m[1]-1;
        if(!isset($visible[$i])||isset($chosen[$i])) throw new InvalidArgumentException('Spatial row unavailable or repeated.');
        $chosen[$i]=$visible[$i];
    }
    ksort($chosen,SORT_NUMERIC);return array_values($chosen);
}
function cms_spatial_preview_select(PDO $db,int $actor,string $raw,string $rows): array {
    cms_scheduler_analysis_browser_actor($db,$actor);
    if(strlen($raw)>2048) throw new InvalidArgumentException('Invalid spatial receipt.');
    $decoded=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($decoded)||array_is_list($decoded)) throw new InvalidArgumentException('Invalid spatial receipt.');
    $ref=cms_selected_evidence_ref($decoded);
    if($ref['operation']!=='calculation.spatial_points'||$ref['operation_version']!==1)
        throw new InvalidArgumentException('Invalid spatial source.');
    cms_selected_evidence_definition($ref);$input=$ref['input'];
    $calc=cms_calculation_evidence_ref($input['calculation']);
    if($calc['operation']!=='block.geometry.circle_points'||$calc['operation_version']!==1)
        throw new DomainException('Spatial result unavailable.');
    $source=cms_calculation_evidence($db,$actor,$calc);
    $preview=cms_spatial_preview_input($calc,$source);
    if(cms_calculation_canonical($preview)!==$input)
        throw new DomainException('Spatial preview changed.');
    $projected=cms_selected_spatial_project($source,$preview['columns'],$preview['rows']);
    if(!hash_equals($ref['result_sha256'],cms_calculation_digest($projected)))
        throw new DomainException('Spatial preview changed.');
    $preview['rows']=cms_spatial_preview_rows($rows,$preview['rows']);
    $result=cms_selected_spatial_project($source,$preview['columns'],$preview['rows']);
    return cms_selected_evidence_receipt('calculation.spatial_points',1,$preview,$result);
}
