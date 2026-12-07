<?php
// SPDX-License-Identifier: MIT
// Shared execution service; algorithms remain in the typed block API.
// No new scheduler, caller-supplied executable, or cross-account cache.
require_once __DIR__.'/api.php';
require_once __DIR__.'/scheduler.php';
require_once __DIR__.'/component-settings.php';
require_once __DIR__.'/owner.php';
require_once __DIR__.'/resource-access.php';
require_once __DIR__.'/calculation-continuation.php';
require_once __DIR__.'/calculation-budget.php';

function cms_calculation_account(PDO $db,int $actor): void {
    if(!$db->inTransaction()) throw new LogicException('Calculation snapshot required.');
    if($actor<1||!cms_login_public_accounts((object)cms_site_settings_read($db))||!cms_access_public_actor($db,$actor))
        throw new DomainException('Calculation account unavailable.');
}
function cms_calculation_code_digest(string $path): string {
    if(!is_file($path)||realpath($path)!==$path||!is_readable($path)||!is_string($hash=hash_file('sha256',$path)))
        throw new DomainException('Calculation implementation unavailable.');
    return $hash;
}
function cms_calculation_provenance(PDO $db,string $operation,int $version): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Calculation snapshot required.');
    $def=cms_calculation_definition($operation,$version);$id=$def['block_owner'];
    $known=cms_core_service_blocks();
    $selected=array_values(array_intersect(cms_core_site_block_selection($db),cms_core_service_block_selection()));
    $closure=cms_core_service_block_report([$id],$selected);
    $blocks=[];
    foreach($closure as $key=>$state) {
        if($state['state']!=='ready') throw new DomainException('Calculation dependency unavailable: '.$key);
        $files=[];
        foreach(cms_core_service_block_files($key) as $path) $files[basename($path)]=cms_calculation_code_digest(dirname(__DIR__,2).'/'.$path);
        $settings=cms_component_block_values($key,$db);
        $blocks[$key]=['api'=>$known[$key]['api'],'version'=>$known[$key]['version'],
            'contract_sha256'=>cms_calculation_digest($known[$key]),'files'=>$files,'settings_sha256'=>cms_calculation_digest($settings)];
    }
    $engine=[];
    foreach(['calculations.php','calculation-jobs.php','calculation-format.php','api.php','api-execution.php','api-handlers.php','api-types.php','api-read-plan.php','service-block-api.php','calculation-continuation.php','service-blocks.php','service-block-modules.php','services.php','service-catalog.php',
        'component-settings.php','component-settings-format.php','calculation-remote-format.php','calculation-remote.php','calculation-budget.php'] as $name) $engine[$name]=cms_calculation_code_digest(__DIR__.'/'.$name);
    $metadata=$def['calculation'];
    return cms_calculation_canonical(['format'=>1,'operation'=>$operation,'operation_version'=>$version,
        'data_revision'=>$metadata['data_revision'],'units'=>$metadata['units'],'precision'=>$metadata['precision'],
        'engine_sha256'=>cms_calculation_digest($engine),'runtime_sha256'=>cms_calculation_digest([PHP_VERSION,PHP_INT_SIZE,PHP_OS_FAMILY,php_uname('m')]),
        'blocks'=>$blocks]);
}
function cms_calculation_available_definitions(PDO $db): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Calculation snapshot required.');
    $out=[];
    foreach(cms_core_block_api_definitions() as $op=>$def)
        if(isset($def['calculation'])&&cms_core_service_block_state($def['block_owner'],$db)==='ready') $out[$op]=$def;
    return $out;
}
function cms_calculation_catalogue(PDO $db,int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_calculation_account($db,$actor);$out=[];
    require_once __DIR__.'/calculation-remote.php';
    foreach(cms_calculation_available_definitions($db) as $op=>$def) {
        $user=cms_calculation_user_contract($def);
        $out[]=['operation'=>$op,'operation_version'=>$def['version'],'description'=>$def['description'],
            'fields'=>$user['fields'],'required'=>$user['required'],'result'=>$user['result'],
            'execution'=>array_diff_key($def['calculation'],['continuation'=>true])+(cms_calculation_continuation($def)!==null?['continuation'=>true,'max_steps'=>$def['calculation']['continuation']['max_steps']]:[]),
            'modes'=>cms_calculation_continuation($def)!==null?['scheduled']:['synchronous','scheduled'],
            'executors'=>cms_compute_client_available($db,$op,$def['version'])?['local','remote']:['local']];
    }
    return $out;
}
function cms_calculation_execute(PDO $db,string $operation,int $version,array $inputs): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Pure calculation read snapshot required.');
    $inputs=cms_calculation_inputs($operation,$version,$inputs,true);
    // The existing scalar/batch/read graph dispatches the same operation as
    // an ordinary module call. No owner/session privilege is given to a block.
    $out=cms_core_api_read_many($operation,$inputs,CmsCoreApiContext::session($db));
    $result=[];$bytes=0;
    foreach($out as $row) {
        $json=cms_calculation_json($row);
        if(strlen($json)>CMS_CALCULATION_RESULT_BYTES||($bytes+=strlen($json))>CMS_CALCULATION_SUBMISSION_BYTES/2) throw new DomainException('Calculation result exceeds inline byte budget.');
        $result[]=['result'=>cms_calculation_canonical($row),'sha256'=>hash('sha256',$json)];
    }
    return $result;
}
function cms_calculation_run(PDO $db,int $actor,string $operation,int $version,array $inputs): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_calculation_account($db,$actor);
    $inputs=cms_calculation_inputs($operation,$version,$inputs,true);
    return cms_calculation_execution_scope($db,$actor,static function()use($db,$operation,$version,$inputs):array {
        $provenance=cms_calculation_provenance($db,$operation,$version);
        $results=cms_calculation_execute($db,$operation,$version,$inputs);
        if($provenance!==cms_calculation_provenance($db,$operation,$version)) throw new DomainException('Calculation implementation changed.');
        return ['operation'=>$operation,'operation_version'=>$version,'input_sha256'=>cms_calculation_digest($inputs),
            'provenance'=>$provenance,'results'=>$results];
    });
}
function cms_calculation_metadata(array $row): array {
    if(($row['operation']??null)!=='calculation.batch'||($row['actor_id']??null)===null||(int)$row['repeat_seconds']!==0)
        throw new DomainException('Calculation unavailable.');
    $meta=json_decode($row['input_json'],true,32,JSON_THROW_ON_ERROR);
    if(!is_array($meta)||count($meta)!==7||!is_string($meta['operation']??null)||!is_int($meta['operation_version']??null)||
        $meta['operation_version']<1||!is_int($meta['total']??null)||$meta['total']<1||$meta['total']>CMS_CALCULATION_SUBMISSION_ITEMS||
        !is_int($meta['max_steps_per_item']??null)||$meta['max_steps_per_item']<1||$meta['max_steps_per_item']>1000000||
        !is_string($meta['input_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$meta['input_sha256'])||
        !is_array($meta['provenance']??null)||($meta['provenance']['operation']??null)!==$meta['operation']||
        ($meta['provenance']['operation_version']??null)!==$meta['operation_version']) throw new DomainException('Invalid calculation reservation.');
    cms_calculation_executor_record($meta['executor']??null);
    return $meta;
}
function cms_calculation_authorize_run(PDO $db,array $row): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $meta=cms_calculation_metadata($row);
    cms_calculation_account($db,(int)$row['actor_id']);
    if($meta['max_steps_per_item']!==cms_calculation_max_steps($meta['operation'],$meta['operation_version'])||
        $meta['provenance']!==cms_calculation_provenance($db,$meta['operation'],$meta['operation_version']))
        throw new DomainException('Calculation engine, data or settings changed; submit a new run.');
    if($meta['executor']['mode']==='remote') {
        require_once __DIR__.'/calculation-remote.php';
        $snapshot=cms_compute_client_snapshot($db,$meta['operation'],$meta['operation_version']);
        if(!hash_equals($meta['executor']['pin'],$snapshot['pin'])) throw new DomainException('External calculation deployment or route changed.');
    }
    return $meta;
}
function cms_calculation_purged(array $row): bool {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if($row['last_result_json']===null) return false;
    if($row['last_result_json']!=='{"payload_purged":true}'||
        !in_array($row['state'],['completed','denied','cancelled'],true))
        throw new DomainException('Invalid calculation retention receipt.');
    return true;
}
function cms_calculation_model(PDO $db,array $row): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $meta=cms_calculation_metadata($row);
    $counts=cms_query($db,'SELECT count(*) AS total,count(result_sha256) AS completed,coalesce(sum(steps),0) AS checkpoint_steps FROM core_calculation_items WHERE job_id=?',[$row['job_id']])->fetch();
    $purged=cms_calculation_purged($row);
    if($purged?(int)$counts['total']!==0:
        ((int)$counts['total']!==$meta['total']||($row['state']==='completed'&&(int)$counts['completed']!==$meta['total'])))
        throw new DomainException('Calculation checkpoint is incomplete.');
    return ['job_id'=>$row['job_id'],'operation'=>$meta['operation'],'operation_version'=>$meta['operation_version'],
        'state'=>$purged?'purged':((int)$row['paused']===1?'paused':$row['state']),'revision'=>(int)$row['revision'],
        'total'=>$meta['total'],'completed'=>(int)$counts['completed'],'checkpoint_steps'=>(int)$counts['checkpoint_steps'],'executor'=>$meta['executor']['mode'],'input_sha256'=>$meta['input_sha256'],'provenance'=>$meta['provenance']];
}
function cms_calculation_owned_row(PDO $db,int $actor,string $job,string $operation,int $version): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_calculation_account($db,$actor);cms_scheduler_key($job);
    $row=cms_query($db,"SELECT * FROM core_scheduled_operations WHERE job_id=? AND actor_id=? AND operation='calculation.batch'",[$job,$actor])->fetch();
    if(!$row) throw new DomainException('Calculation unavailable.');
    $meta=cms_calculation_metadata($row);
    if($meta['operation']!==$operation||$meta['operation_version']!==$version) throw new DomainException('Calculation unavailable.');
    return $row;
}
function cms_calculation_status(PDO $db,int $actor,string $job,string $operation,int $version): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_calculation_model($db,cms_calculation_owned_row($db,$actor,$job,$operation,$version));
}
function cms_calculation_results(PDO $db,int $actor,string $job,string $operation,int $version,int $after,int $size): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $row=cms_calculation_owned_row($db,$actor,$job,$operation,$version);
    if($after< -1||$size<1||$size>128) throw new InvalidArgumentException('Invalid calculation result page.');
    $items=[];$bytes=0;$next=$after;
    foreach(cms_query($db,'SELECT position,result_json,result_sha256 FROM core_calculation_items WHERE job_id=? AND position>? AND result_json IS NOT NULL ORDER BY position LIMIT ?',[$job,$after,$size]) as $r) {
        if($bytes+strlen($r['result_json'])>2*CMS_CALCULATION_RESULT_BYTES&&$items) break;
        if(!hash_equals($r['result_sha256'],hash('sha256',$r['result_json']))) throw new DomainException('Calculation result integrity failed.');
        $bytes+=strlen($r['result_json']);$next=(int)$r['position'];
        $items[]=['position'=>$next,'result'=>json_decode($r['result_json'],true,32,JSON_THROW_ON_ERROR),'sha256'=>$r['result_sha256']];
    }
    return ['run'=>cms_calculation_model($db,$row),'items'=>$items,'next'=>$next];
}
require_once __DIR__.'/calculation-jobs.php';
