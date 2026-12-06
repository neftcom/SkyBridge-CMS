<?php
// SPDX-License-Identifier: MIT
// An explicit export is an ordinary private workspace file. The result
// rows remain canonical; no calculation-specific file or quota system.
require_once __DIR__.'/calculations.php';
require_once __DIR__.'/workspaces.php';

function cms_calculation_export_inside(PDO $db,int $actor,array $input): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_scheduler_transaction($db);cms_store_reserve_inside($db);
    $input=cms_core_api_input_definition(cms_calculation_api_definitions()['calculation.export'],$input);
    $row=cms_calculation_owned_row($db,$actor,$input['job_id'],$input['operation'],$input['operation_version']);
    if($row['state']!=='completed'||cms_calculation_purged($row)||(int)$row['revision']!==$input['revision'])
        throw new DomainException('Completed calculation revision unavailable.');
    $model=cms_calculation_model($db,$row);
    // Always a new root file in the caller's own workspace. No arbitrary
    // folder, foreign destination, URL, physical path or inherited sharing.
    $name=cms_workspace_name($input['name']);
    if(!str_ends_with($name,'.jsonl')) throw new InvalidArgumentException('Use a .jsonl result file name.');
    $workspace=cms_query($db,"SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=? AND state='active'",[$actor])->fetch();
    if(($workspace['workspace_id']??'')!==$input['workspace_id']||(int)($workspace['revision']??1)!==$input['workspace_revision'])
        throw new DomainException('Workspace root changed.');
    $budget=cms_workspace_storage_budget($db,$actor,$actor);
    $digest=new CmsFileDigest($budget);$inputHash=hash_init('sha256');$position=0;
    $stream=cms_file_stream_temp();
    $write=static function(array $record)use($stream,$digest):void {
        $line=cms_calculation_json($record)."\n";$digest->add($line);cms_file_stream_write($stream,$line);
    };
    try {
        $write(['format'=>'skybridge.calculation.jsonl','version'=>1,'run'=>$model]);
        hash_update($inputHash,'[');
        foreach(cms_query($db,'SELECT position,input_json,result_json,result_sha256 FROM core_calculation_items WHERE job_id=? ORDER BY position',[$row['job_id']]) as $item) {
            if((int)$item['position']!==$position||!is_string($item['result_json'])||!is_string($item['result_sha256'])||
                !hash_equals($item['result_sha256'],hash('sha256',$item['result_json']))) throw new DomainException('Calculation result integrity failed.');
            $in=json_decode($item['input_json'],true,32,JSON_THROW_ON_ERROR);
            $result=json_decode($item['result_json'],true,32,JSON_THROW_ON_ERROR);
            if(cms_calculation_json($in)!==$item['input_json']||cms_calculation_json($result)!==$item['result_json'])
                throw new DomainException('Calculation result is not canonical.');
            hash_update($inputHash,($position===0?'':',').$item['input_json']);
            $write(['position'=>$position,'input'=>$in,'result'=>$result,'sha256'=>$item['result_sha256']]);
            ++$position;
        }
        hash_update($inputHash,']');
        if($position!==$model['total']||!hash_equals($model['input_sha256'],hash_final($inputHash)))
            throw new DomainException('Calculation input integrity failed.');
        if(!rewind($stream)) throw new RuntimeException('Calculation export stream unavailable.');
        $file=cms_workspace_insert_node_inside($db,$actor,$input['workspace_id'],$input['workspace_revision'],'',$name,'file',$stream,'text/plain');
        $receipt=cms_file_record_current($db,$file['workspace_id'],$file['node_id']);
        $digest->verify((int)$receipt['bytes'],$receipt['sha256']);
        return $file+['version'=>(int)$receipt['version'],'bytes'=>(int)$receipt['bytes'],'sha256'=>$receipt['sha256']];
    } catch(LengthException $e) {throw new DomainException('Calculation export exceeds workspace storage policy.',0,$e);}
    finally {fclose($stream);}
}
