<?php
// SPDX-License-Identifier: MIT
// One broker for selected core and module data, with a fixed source catalogue.
// The receipt is a selector, never a permission, and stays server-side.
const CMS_SELECTED_EVIDENCE_BYTES=16384;
function cms_selected_evidence_core_sources(): array {
    $base=['version'=>1,'access'=>'account','effect'=>'read'];
    return [
        'scheduler.task_analysis'=>$base+['service'=>'scheduler','description'=>'Analyze exact owned task revisions and user-declared advisory dependencies; no execution or payload disclosure.',
            'fields'=>['tasks'=>['$list'=>['job_id'=>'string','revision'=>'positive']],
                'dependencies'=>['$list'=>['before'=>'integer','after'=>'integer']]],
            'required'=>['tasks','dependencies'],
            'result'=>['graph_kind'=>'string','tasks'=>['$list'=>['index'=>'integer','operation'=>'string','state'=>'string',
                'execute_at'=>'positive','available_at'=>'positive','attempts'=>'integer','revision'=>'positive',
                'repeat_seconds'=>'integer','occurrence_at'=>'positive','result_state'=>'string','total_items'=>'nullable_integer',
                'recorded_items'=>'nullable_integer','waiting_for'=>['$list'=>'integer'],'prerequisites_satisfied'=>'boolean']],
                'dependencies'=>['$list'=>['before'=>'integer','after'=>'integer']],'topological_order'=>['$list'=>'integer']],
            'handler'=>'cms_selected_scheduler_source'],
        'calculation.spatial_points'=>$base+['service'=>'visualizer','description'=>'Exact selected rows and columns of a saved Geometry circle-points calculation with its source provenance.',
            'fields'=>['calculation'=>['operation'=>'string','operation_version'=>'positive','job_id'=>'string','revision'=>'positive',
                'position'=>'integer','result_sha256'=>'string'],'columns'=>['$list'=>'string'],'rows'=>['$list'=>'integer']],
            'required'=>['calculation','columns','rows'],
            'result'=>['calculation_operation'=>'string','calculation_version'=>'positive','calculation_sha256'=>'string',
                'data_revision'=>'string','units'=>'string','precision'=>'string',
                'dataset'=>['format'=>'positive','columns'=>['$list'=>['id'=>'string','label'=>'string','kind'=>'string']],
                    'rows'=>['$list'=>['$list'=>'nullable_string']]],'dataset_sha256'=>'string',
                'source_sha256'=>'string','source_rows'=>['$list'=>'integer']],
            'handler'=>'cms_selected_spatial_source'],
        'workspace.file_text'=>$base+['service'=>'files','description'=>'One current small UTF-8 text file owned by the account.',
            'fields'=>['workspace_id'=>'string','node_id'=>'string','node_revision'=>'positive','version'=>'positive','sha256'=>'string'],
            'required'=>['workspace_id','node_id','node_revision','version','sha256'],
            'result'=>['text'=>'string','version'=>'positive'],'handler'=>'cms_selected_file_source'],
        'structures.type_schema'=>$base+['service'=>'content_types','description'=>'Public active field definitions of one type with delegated view and settings rights.',
            'fields'=>['type_key'=>'string','revision'=>'positive'],'required'=>['type_key','revision'],
            'result'=>['title'=>'string','fields'=>['$list'=>['key'=>'string','title'=>'string','kind'=>'string',
                'required'=>'flag','searchable'=>'flag','author_input'=>'flag']]],
            'handler'=>'cms_selected_type_source']
    ];
}
function cms_selected_evidence_ref(array $in): array {
    $def=cms_core_builtin_api_definitions()['evidence.read'];
    cms_core_api_input_definition($def,$in);
    if((!isset(cms_selected_evidence_core_sources()[$in['operation']])&&cms_module_api_name($in['operation'])===null)||
        !preg_match('/^[a-f0-9]{64}$/D',$in['result_sha256'])||
        !$in['input']||array_is_list($in['input'])||strlen(cms_calculation_json($in))>2048)
        throw new InvalidArgumentException('Invalid selected evidence reference.');
    return cms_calculation_canonical($in);
}
function cms_selected_evidence_definition(array $ref): array {
    $def=cms_selected_evidence_core_sources()[$ref['operation']]??null;
    if($def===null) {
        $def=cms_core_api_definitions()[$ref['operation']]??null;
        if(!$def||($def['ai_evidence']??false)!==true||!isset($def['module_owner']))
            throw new DomainException('Selected evidence unavailable.');
    }
    if(($def['effect']??null)!=='read'||($def['access']??null)!=='account'||
        $def['version']!==$ref['operation_version']||isset($def['transport']))
        throw new DomainException('Selected evidence unavailable.');
    cms_core_api_input_definition($def,$ref['input']);
    return $def;
}
function cms_selected_evidence_receipt(string $operation,int $version,array $input,array $result): array {
    $ref=cms_selected_evidence_ref(['operation'=>$operation,'operation_version'=>$version,'input'=>$input,
        'result_sha256'=>cms_calculation_digest($result)]);
    $def=cms_selected_evidence_definition($ref);
    if(!cms_core_api_type($result,$def['result'])||strlen(cms_calculation_json($result))>CMS_SELECTED_EVIDENCE_BYTES)
        throw new DomainException('Selected evidence unavailable.');
    return $ref;
}
function cms_core_api_selected_evidence(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    if($context->isNative()) throw new DomainException('Selected evidence transport unavailable.');
    $ref=cms_selected_evidence_ref($input);
    $def=cms_selected_evidence_definition($ref);
    if(!isset($def['module_owner'])) require_once __DIR__.'/evidence-sources.php';
    // Ordinary module dispatch still verifies state and module permission;
    // fixed core providers use the same domain ACL and read snapshot.
    $result=cms_core_api_dispatch($def,[$ref['input']],$context,$db,$actor)[0];
    $json=cms_calculation_json($result);
    if(strlen($json)>CMS_SELECTED_EVIDENCE_BYTES||!hash_equals($ref['result_sha256'],hash('sha256',$json)))
        throw new DomainException('Selected evidence unavailable.');
    return ['operation'=>$ref['operation'],'operation_version'=>$ref['operation_version'],'result'=>$result];
}
function cms_selected_evidence_catalogue(array $packages): array {
    $out=[];
    foreach(cms_selected_evidence_core_sources() as $name=>$spec)
        $out[$name]=['source'=>'core','contract'=>array_diff_key($spec,['handler'=>true])];
    foreach($packages as $id=>$p) foreach($p['provides_operations']??[] as $name=>$spec)
        if(($spec['ai_evidence']??false)===true)
            $out['module.'.$id.'.'.$name]=['package_version'=>$p['version'],'schema_version'=>$p['schema_version'],'contract'=>$spec];
    ksort($out,SORT_STRING);return $out;
}
