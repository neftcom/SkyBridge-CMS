<?php
// SPDX-License-Identifier: MIT
// A continuation is a pure transition in the existing block read dispatcher.
// The scheduler owns leases, cancellation, recovery and committed progress.
function cms_calculation_continue_state(array $def,array $item): array {
    $spec=cms_calculation_continuation($def);
    $steps=(int)$item['steps'];
    if($spec===null||$steps<0||$steps>=$spec['max_steps']) throw new DomainException('Calculation continuation step budget exhausted.');
    if($steps===0) {
        if($item['checkpoint_json']!==null||$item['checkpoint_sha256']!==null)
            throw new DomainException('Invalid initial checkpoint.');
        $state=$spec['initial'];
    } else {
        $json=$item['checkpoint_json'];$digest=$item['checkpoint_sha256'];
        if(!is_string($json)||!is_string($digest)||strlen($json)>CMS_CALCULATION_CHECKPOINT_BYTES||!hash_equals($digest,hash('sha256',$json)))
            throw new DomainException('Calculation checkpoint integrity failed.');
        $state=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if(cms_calculation_json($state)!==$json) throw new DomainException('Noncanonical calculation checkpoint.');
    }
    if(!cms_core_api_type($state,$def['fields']['checkpoint'])) throw new DomainException('Invalid calculation checkpoint type.');
    return cms_calculation_canonical($state);
}
function cms_calculation_continue_transition(array $def,array $item,array $output): array {
    $previous=cms_calculation_continue_state($def,$item);
    if(!cms_core_api_type($output,$def['result'])) throw new DomainException('Invalid continuation transition.');
    $checkpoint=cms_calculation_json($output['checkpoint']);
    $value=cms_calculation_json($output['value']);
    if(strlen($checkpoint)>CMS_CALCULATION_CHECKPOINT_BYTES||strlen($value)>CMS_CALCULATION_RESULT_BYTES)
        throw new DomainException('Calculation continuation exceeds byte budget.');
    if(!$output['done']&&($previous===cms_calculation_canonical($output['checkpoint'])||
        (int)$item['steps']+1>=cms_calculation_continuation($def)['max_steps']))
        throw new DomainException('Calculation did not complete within its declared progress budget.');
    return ['done'=>$output['done'],'checkpoint'=>$checkpoint,'value'=>$value];
}
function cms_calculation_continue_execute(PDO $db,array $def,array $meta,array $items): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()||count($items)!==1) throw new LogicException('Continuation snapshot and single item required.');
    $item=$items[0];$state=cms_calculation_continue_state($def,$item);
    $input=json_decode($item['input_json'],true,32,JSON_THROW_ON_ERROR);
    $input=cms_calculation_inputs($meta['operation'],$meta['operation_version'],[$input])[0];
    $output=cms_core_api_call($meta['operation'],$input+['checkpoint'=>$state],CmsCoreApiContext::session($db),$meta['operation_version']);
    cms_calculation_continue_transition($def,$item,$output);
    return [$output];
}
function cms_calculation_continue_commit(PDO $db,array $def,array $row,array $items,array $results): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()||count($items)!==1||count($results)!==1) throw new LogicException('Invalid continuation commit.');
    $item=$items[0];$out=cms_calculation_continue_transition($def,$item,$results[0]);
    $next=(int)$item['steps']+1;
    $checkpoint=$out['done']?null:$out['checkpoint'];$result=$out['done']?$out['value']:null;
    $changed=cms_query($db,'UPDATE core_calculation_items SET steps=?,checkpoint_json=?,checkpoint_sha256=?,result_json=?,result_sha256=?
        WHERE job_id=? AND position=? AND input_json=? AND steps=? AND checkpoint_json IS ? AND checkpoint_sha256 IS ? AND result_json IS NULL',
        [$next,$checkpoint,$checkpoint===null?null:hash('sha256',$checkpoint),$result,$result===null?null:hash('sha256',$result),
            $row['job_id'],(int)$item['position'],$item['input_json'],(int)$item['steps'],$item['checkpoint_json'],$item['checkpoint_sha256']])->rowCount();
    if($changed!==1) throw new DomainException('Calculation checkpoint changed.');
}
