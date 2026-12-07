<?php
// SPDX-License-Identifier: MIT
// A reviewed calculation is an opt-in pure operation in the existing block
// API. The declaration supplies resource granularity, not executable paths.
require_once __DIR__.'/api-types.php';
const CMS_CALCULATION_CHECKPOINT_BYTES=524288;
const CMS_CALCULATION_INPUT_BYTES=131072;
const CMS_CALCULATION_RESULT_BYTES=524288;
const CMS_CALCULATION_SUBMISSION_BYTES=16777216;
const CMS_CALCULATION_SUBMISSION_ITEMS=10000;
function cms_calculation_declaration($value,?array $operation=null): array {
    $keys=['format','data_revision','units','precision','step_items'];
    if(!is_array($value)||array_diff(array_keys($value),[...$keys,'continuation'])||array_diff($keys,array_keys($value))||
        $value['format']!==1||!is_int($value['step_items'])||$value['step_items']<1||$value['step_items']>128||
        !is_string($value['data_revision'])||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}$/D',$value['data_revision']))
        throw new InvalidArgumentException('Invalid calculation declaration.');
    foreach(['units','precision'] as $name)
        if(!is_string($value[$name])||trim($value[$name])===''||strlen($value[$name])>256||
            !preg_match('//u',$value[$name])||preg_match('/[\x00-\x1f\x7f]/',$value[$name]))
            throw new InvalidArgumentException('Invalid calculation metadata.');
    if(array_key_exists('continuation',$value)) {
        $c=$value['continuation'];
        if(!is_array($c)||array_diff(array_keys($c),['initial','max_steps'])||count($c)!==2||
            !is_array($c['initial']??null)||!is_int($c['max_steps']??null)||$c['max_steps']<1||$c['max_steps']>1000000||
            $value['step_items']!==1)
            throw new InvalidArgumentException('Invalid calculation continuation declaration.');
        if($operation!==null) {
            $fields=$operation['fields'];$required=$operation['required'];$result=$operation['result'];
            $state=$fields['checkpoint']??null;
            if(!is_array($state)||!$state||array_is_list($state)||isset($state['$list'])||
                !in_array('checkpoint',$required,true)||count($result)!==3||
                ($result['done']??null)!=='boolean'||($result['checkpoint']??null)!==$state||
                !is_array($result['value']??null)||!$result['value']||array_is_list($result['value'])||isset($result['value']['$list'])||
                !cms_core_api_type($c['initial'],$state)||strlen(cms_calculation_json($c['initial']))>CMS_CALCULATION_CHECKPOINT_BYTES)
                throw new InvalidArgumentException('Incompatible calculation continuation schema.');
        }
    }
    return $value;
}
function cms_calculation_continuation(array $def): ?array {return $def['calculation']['continuation']??null;}
function cms_calculation_user_contract(array $def): array {
    if(cms_calculation_continuation($def)!==null) {
        unset($def['fields']['checkpoint']);
        $def['required']=array_values(array_diff($def['required'],['checkpoint']));
        $def['result']=$def['result']['value'];
    }
    return $def;
}
function cms_calculation_canonical($value): mixed {
    if(is_array($value)) {
        if(!array_is_list($value)) ksort($value,SORT_STRING);
        foreach($value as &$item) $item=cms_calculation_canonical($item);
        unset($item);
    } elseif(!is_string($value)&&!is_int($value)&&!is_bool($value)&&$value!==null)
        throw new InvalidArgumentException('Unsupported calculation value.');
    return $value;
}
function cms_calculation_json($value): string {
    return json_encode(cms_calculation_canonical($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
function cms_calculation_digest($value): string {return hash('sha256',cms_calculation_json($value));}
function cms_calculation_definition(string $operation,int $version): array {
    $def=cms_core_block_api_definitions()[$operation]??null;
    if(!$def||!isset($def['calculation'])||$def['version']!==$version||$def['effect']!=='read'||$def['access']!=='public'||
        isset($def['transport'])||isset($def['module_owner'])) throw new InvalidArgumentException('Unregistered calculation or incompatible version.');
    return $def;
}
function cms_calculation_inputs(string $operation,int $version,array $inputs,bool $sync=false): array {
    $def=cms_calculation_definition($operation,$version);
    if($sync&&cms_calculation_continuation($def)!==null) throw new InvalidArgumentException('Continuing calculation requires a scheduled run.');
    $limit=$sync?$def['calculation']['step_items']:CMS_CALCULATION_SUBMISSION_ITEMS;
    $def=cms_calculation_user_contract($def);
    if(!array_is_list($inputs)||!$inputs||count($inputs)>$limit) throw new InvalidArgumentException('Calculation submission exceeds its request budget.');
    $bytes=0;$out=[];
    foreach($inputs as $input) {
        if(!is_array($input)) throw new InvalidArgumentException('Invalid calculation input.');
        $row=cms_calculation_canonical(cms_core_api_input_definition($def,$input));
        $json=cms_calculation_json($row);
        if(strlen($json)>CMS_CALCULATION_INPUT_BYTES||($bytes+=strlen($json))>CMS_CALCULATION_SUBMISSION_BYTES)
            throw new InvalidArgumentException('Calculation input exceeds its byte budget.');
        $out[]=$row;
    }
    return $out;
}
function cms_calculation_assert_api_caller(string $name,array $input,string $file,array $bindings=[]): void {
    if(!str_starts_with($name,'calculation.')) return;
    if(cms_core_service_block_caller($file)!==null) throw new DomainException('Pure block cannot submit calculations.');
    $module=cms_module_api_caller($file,dirname(__DIR__,2));
    if($module===null) return;
    $p=cms_module_package($module);
    if(!in_array('calculations',$p['uses']??[],true)||($p['api_operations'][$name]??null)!==1)
        throw new DomainException('Undeclared calculation service.');
    if($name==='calculation.catalog') throw new DomainException('Module uses its declared calculation contracts.');
    $op=$input['operation']??null;$version=$input['operation_version']??null;
    if(isset($bindings['operation'])||isset($bindings['operation_version'])||!is_string($op)||!is_int($version))
        throw new DomainException('Calculation target must be an explicit declared operation.');
    cms_core_block_api_assert_caller($op,$file,$version);
    if(($p['api_operations'][$op]??null)!==$version) throw new DomainException('Undeclared calculation target.');
    cms_calculation_definition($op,$version);
}

function cms_calculation_executor_mode(string $mode): string {
    if(!in_array($mode,['local','remote'],true)) throw new InvalidArgumentException('Invalid calculation executor.');
    return $mode;
}
function cms_calculation_executor_record($row): array {
    if(!is_array($row)||!is_string($row['mode']??null)) throw new DomainException('Invalid calculation executor record.');
    if($row['mode']==='local'&&count($row)===1) return $row;
    if($row['mode']==='remote'&&count($row)===2&&is_string($row['pin']??null)&&preg_match('/^[a-f0-9]{64}$/D',$row['pin'])) return $row;
    throw new DomainException('Invalid calculation executor record.');
}

// Exact user-selected receipt, not a model-selected search of the archive.
function cms_calculation_evidence_ref(array $in): array {
    $def=cms_calculation_api_definitions()['calculation.evidence'];
    cms_core_api_input_definition($def,$in);
    if(!preg_match('/^block\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/D',$in['operation'])||
        !preg_match('/^[a-f0-9]{32}$/D',$in['job_id'])||$in['position']<0||
        $in['position']>=CMS_CALCULATION_SUBMISSION_ITEMS||
        !preg_match('/^[a-f0-9]{64}$/D',$in['result_sha256']))
        throw new InvalidArgumentException('Invalid calculation evidence reference.');
    ksort($in,SORT_STRING);return $in;
}
function cms_calculation_api_definitions(): array {
    $target=['operation'=>'string','operation_version'=>'positive'];
    $run=$target+['job_id'=>'string','state'=>'string','revision'=>'positive','total'=>'positive','completed'=>'integer','checkpoint_steps'=>'integer','executor'=>'string','provenance'=>'array','input_sha256'=>'string'];
    $base=['service'=>'calculations','version'=>1,'access'=>'account','effect'=>'read'];
    return [
        'calculation.catalog'=>$base+['description'=>'Available declared pure calculations.','fields'=>[],'required'=>[],'result'=>['operations'=>'array'],'handler'=>'cms_core_api_calculation_catalog'],
        'calculation.run'=>$base+['description'=>'Execute a bounded batch of a registered pure operation.','fields'=>$target+['inputs'=>'array'],'required'=>['operation','operation_version','inputs'],'result'=>$target+['input_sha256'=>'string','provenance'=>'array','results'=>'array'],'handler'=>'cms_core_api_calculation_run'],
        'calculation.status'=>$base+['description'=>'Read current owned calculation status and provenance.','fields'=>$target+['job_id'=>'string'],'required'=>['operation','operation_version','job_id'],'result'=>$run,'handler'=>'cms_core_api_calculation_status'],
        'calculation.results'=>$base+['description'=>'Read a bounded page of committed owned calculation results.','fields'=>$target+['job_id'=>'string','after'=>'integer','size'=>'positive'],'required'=>['operation','operation_version','job_id','after','size'],'result'=>['run'=>$run,'items'=>'array','next'=>'integer'],'handler'=>'cms_core_api_calculation_results'],
        'calculation.evidence'=>$base+['ai_account'=>true,'description'=>'Read one explicitly selected completed owned result at its exact revision, position and SHA-256. No input, archive listing or execution.',
            'fields'=>$target+['job_id'=>'string','revision'=>'positive','position'=>'integer','result_sha256'=>'string'],
            'required'=>['operation','operation_version','job_id','revision','position','result_sha256'],
            'result'=>$target+['position'=>'integer','result_sha256'=>'string','result'=>'array','data_revision'=>'string','units'=>'string','precision'=>'string'],
            'handler'=>'cms_core_api_calculation_evidence'],
        'calculation.submit'=>array_replace($base,['effect'=>'write','transport'=>'browser_post'])+['description'=>'Submit a durable pure calculation batch to the shared scheduler.','fields'=>$target+['inputs'=>'array','request_key'=>'string','execute_at'=>'positive','executor'=>'string'],'required'=>['operation','operation_version','inputs','request_key','execute_at'],'result'=>$run,'handler'=>'cms_core_api_calculation_submit'],
        'calculation.control'=>array_replace($base,['effect'=>'write','transport'=>'browser_post'])+['description'=>'Pause, resume, cancel or purge a terminal owned calculation at its current revision.','fields'=>$target+['job_id'=>'string','revision'=>'positive','action'=>'string'],'required'=>['operation','operation_version','job_id','revision','action'],'result'=>$run,'handler'=>'cms_core_api_calculation_control'],
        'calculation.export'=>array_replace($base,['effect'=>'write','transport'=>'browser_post'])+['description'=>'Export completed owned calculation results to a private workspace file.','fields'=>$target+['job_id'=>'string','revision'=>'positive','workspace_id'=>'string','workspace_revision'=>'positive','name'=>'string'],'required'=>['operation','operation_version','job_id','revision','workspace_id','workspace_revision','name'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive','version'=>'positive','bytes'=>'integer','sha256'=>'string'],'handler'=>'cms_core_api_calculation_export']
    ];
}
