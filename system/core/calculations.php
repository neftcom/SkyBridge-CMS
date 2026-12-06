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
    foreach(['calculations.php','calculation-format.php','api.php','api-types.php','api-read-plan.php','service-block-api.php','calculation-continuation.php','service-blocks.php',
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
function cms_calculation_submit_inside(PDO $db,int $actor,string $operation,int $version,array $inputs,string $requestKey,int $executeAt,int $now,string $executor='local'): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);cms_scheduler_key($requestKey);
    cms_store_reserve_inside($db);cms_calculation_account($db,$actor);cms_calculation_executor_mode($executor);
    $inputs=cms_calculation_inputs($operation,$version,$inputs);
    $digest=cms_calculation_digest($inputs);
    $old=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE actor_id=? AND request_key=?',[$actor,$requestKey])->fetch();
    if($old) {
        $meta=cms_calculation_metadata($old);
        if($meta['operation']!==$operation||$meta['operation_version']!==$version||$meta['input_sha256']!==$digest||
            $meta['total']!==count($inputs)||(int)$old['execute_at']!==$executeAt||$meta['executor']['mode']!==$executor)
            throw new DomainException('Idempotency key already used for a different calculation.');
        return cms_calculation_model($db,$old);
    }
    $maxSteps=cms_calculation_max_steps($operation,$version);
    // The existing store reservation serializes admission and insertion, also
    // across independent worker/web processes. Replays consume no new budget.
    cms_calculation_budget_admit($db,$actor,count($inputs),$maxSteps);
    $execution=['mode'=>$executor];
    if($executor==='remote') {
        require_once __DIR__.'/calculation-remote.php';
        $execution['pin']=cms_compute_client_snapshot($db,$operation,$version)['pin'];
    }
    $meta=['operation'=>$operation,'operation_version'=>$version,'input_sha256'=>$digest,'total'=>count($inputs),'max_steps_per_item'=>$maxSteps,
        'provenance'=>cms_calculation_provenance($db,$operation,$version),'executor'=>$execution];
    $reserved=cms_scheduler_reserve_inside($db,$actor,$requestKey,'calculation.batch',cms_calculation_json($meta),$executeAt,$now,0,
        static fn()=>cms_calculation_account($db,$actor));
    if(!$reserved['created']) throw new LogicException('Unexpected duplicate calculation reservation.');
    $row=$reserved['row'];$stmt=$db->prepare('INSERT INTO core_calculation_items(job_id,position,input_json) VALUES(?,?,?)');
    foreach($inputs as $pos=>$input) $stmt->execute([$row['job_id'],$pos,cms_calculation_json($input)]);
    cms_calculation_payload_check($db,$actor);
    return cms_calculation_model($db,$row);
}
// A claim's actual numerical work occurs without a writer lock. The short
// read snapshot provides coherent selection/settings for nested block calls.
// The common scheduler token and revision fence all later commits.
function cms_calculation_prepare_claim(PDO $db,string $job,string $token,int $now): ?array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $row=cms_scheduler_lock_claim($db,$job,$token,$now);
    if($row===null) return null;
    $meta=cms_calculation_authorize_run($db,$row);
    $def=cms_calculation_definition($meta['operation'],$meta['operation_version']);$step=$def['calculation']['step_items'];
    $items=cms_query($db,'SELECT position,input_json,steps,checkpoint_json,checkpoint_sha256 FROM core_calculation_items WHERE job_id=? AND result_json IS NULL ORDER BY position LIMIT ?',[$job,$step])->fetchAll();
    if(!$items) throw new DomainException('Calculation has no pending checkpoint.');
    // Bound a slice by both the operation granularity and byte budget.
    $bytes=0;$chunk=[];
    foreach($items as $item) {
        if($chunk&&$bytes+strlen($item['input_json'])>CMS_CALCULATION_SUBMISSION_BYTES/4) break;
        $bytes+=strlen($item['input_json']);$chunk[]=$item;
    }
    return ['row'=>$row,'meta'=>$meta,'items'=>$chunk];
}
function cms_calculation_execute_claim(PDO $db,array $claim,?callable $transport=null): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if($db->inTransaction()) throw new LogicException('Calculation worker requires idle database.');
    $prepared=cms_transaction($db,static function(PDO $db)use($claim): array {
        $original=$claim['row'];
        $live=cms_query($db,"SELECT * FROM core_scheduled_operations WHERE job_id=? AND state='leased' AND paused=0 AND lease_token=? AND revision=? AND lease_until>?",
            [$original['job_id'],$original['lease_token'],(int)$original['revision'],time()])->fetch();
        if(!$live) throw new DomainException('Calculation lease unavailable.');
        $meta=cms_calculation_authorize_run($db,$live);
        if($meta!==$claim['meta']) throw new DomainException('Calculation claim changed.');
        if($meta['executor']['mode']==='remote') {
            require_once __DIR__.'/calculation-remote.php';
            return ['remote'=>cms_compute_client_snapshot($db,$meta['operation'],$meta['operation_version']),
                'request'=>cms_compute_request($claim,time())];
        }
        return cms_calculation_execution_scope($db,(int)$live['actor_id'],static function()use($db,$meta,$claim):array {
            $def=cms_calculation_definition($meta['operation'],$meta['operation_version']);
            if(cms_calculation_continuation($def)!==null) return ['results'=>cms_calculation_continue_execute($db,$def,$meta,$claim['items'])];
            $inputs=array_map(static fn($r)=>json_decode($r['input_json'],true,32,JSON_THROW_ON_ERROR),$claim['items']);
            return ['results'=>cms_calculation_execute($db,$meta['operation'],$meta['operation_version'],$inputs)];
        });
    });
    // Never hold the site's SQLite transaction during external transport.
    if(isset($prepared['remote'])) return cms_compute_send($prepared['remote'],$prepared['request'],$transport);
    return $prepared['results'];
}
function cms_calculation_commit_claim(PDO $db,array $claim,array $results,int $now): string {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $original=$claim['row'];
    $row=cms_scheduler_lock_claim($db,$original['job_id'],$original['lease_token'],$now);
    if(!$row||(int)$row['revision']!==(int)$original['revision']) return 'stale';
    $meta=cms_calculation_authorize_run($db,$row);
    if($meta!==$claim['meta']||!array_is_list($results)||count($results)!==count($claim['items'])||!$results)
        throw new DomainException('Calculation result does not match claim.');
    $def=cms_calculation_definition($meta['operation'],$meta['operation_version']);
    $before=cms_calculation_payload_bytes($db,$row['job_id']);
    if(cms_calculation_continuation($def)!==null) {
        cms_calculation_continue_commit($db,$def,$row,$claim['items'],$results);
    } else foreach($claim['items'] as $i=>$item) {
        $value=$results[$i]['result']??null;
        if(!cms_core_api_type($value,$def['result'])) throw new DomainException('Invalid calculation result.');
        $json=cms_calculation_json($value);$hash=hash('sha256',$json);
        if(strlen($json)>CMS_CALCULATION_RESULT_BYTES||!hash_equals($hash,(string)($results[$i]['sha256']??'')))
            throw new DomainException('Invalid calculation result receipt.');
        if(cms_query($db,'UPDATE core_calculation_items SET result_json=?,result_sha256=? WHERE job_id=? AND position=? AND input_json=? AND result_json IS NULL AND steps=0 AND checkpoint_json IS NULL',
            [$json,$hash,$row['job_id'],(int)$item['position'],$item['input_json']])->rowCount()!==1)
            throw new DomainException('Calculation checkpoint changed.');
    }
    // A replacement checkpoint may shrink. Do not block a non-growing
    // slice after a quota reduction. Growing slices are checked atomically.
    if(cms_calculation_payload_bytes($db,$row['job_id'])>$before)
        cms_calculation_payload_check($db,(int)$row['actor_id']);
    $more=cms_query($db,'SELECT 1 FROM core_calculation_items WHERE job_id=? AND result_json IS NULL LIMIT 1',[$row['job_id']])->fetchColumn()!==false;
    cms_scheduler_finish($db,$row,$more?'queued':'completed',$now,null,$more);
    return $more?'yielded':'completed';
}
function cms_calculation_run_claim(PDO $db,string $job,string $token,?callable $transport=null): string {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if($db->inTransaction()) throw new LogicException('Calculation worker requires idle database.');
    try {
        $claim=cms_transaction($db,static fn(PDO $db)=>cms_calculation_prepare_claim($db,$job,$token,time()));
        if($claim===null) return 'stale';
        $results=cms_calculation_execute_claim($db,$claim,$transport);
        return cms_transaction($db,static fn(PDO $db)=>cms_calculation_commit_claim($db,$claim,$results,time()));
    } catch(Throwable $e) {
        $terminal=$e instanceof LogicException||$e instanceof JsonException||$e instanceof TypeError;
        error_log('CMS: calculation slice failed: '.get_class($e));
        return cms_transaction($db,static function(PDO $db)use($job,$token,$terminal):string {
            $row=cms_scheduler_lock_claim($db,$job,$token,time());
            if(!$row||$row['operation']!=='calculation.batch') return 'stale';
            cms_scheduler_finish($db,$row,$terminal?'denied':'queued',time());
            return $terminal?'denied':'retry';
        });
    }
}

function cms_calculation_control_inside(PDO $db,int $actor,string $job,string $operation,int $version,int $revision,string $action,int $now): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);cms_store_reserve_inside($db);
    $row=cms_calculation_owned_row($db,$actor,$job,$operation,$version);
    if($action==='purge') {
        // Terminal-only and owner-only. Keep immutable request identity and
        // provenance so an old retry cannot recreate deleted private bytes.
        $current=(int)$row['revision'];
        if(cms_calculation_purged($row)&&$current-1===$revision)
            return cms_calculation_model($db,$row);
        if(cms_calculation_purged($row)||$revision!==$current||
            !in_array($row['state'],['completed','denied','cancelled'],true))
            throw new DomainException('Terminal calculation revision unavailable.');
        if(cms_query($db,"UPDATE core_scheduled_operations SET last_result_json=?,revision=revision+1,updated_at=max(updated_at,?)
            WHERE job_id=? AND actor_id=? AND revision=? AND last_result_json IS NULL",
            ['{"payload_purged":true}',$now,$job,$actor,$revision])->rowCount()!==1)
            throw new DomainException('Calculation revision changed.');
        cms_query($db,'DELETE FROM core_calculation_items WHERE job_id=?',[$job]);
        cms_core_event_append($db,'scheduler.purged',$actor,$job,$revision+1,$now);
    } else cms_scheduler_control($db,$actor,$job,$revision,$now,$action);
    return cms_calculation_status($db,$actor,$job,$operation,$version);
}
