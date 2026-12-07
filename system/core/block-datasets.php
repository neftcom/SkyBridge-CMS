<?php
// SPDX-License-Identifier: MIT
// Core-owned, immutable, reviewed input datasets for typed block operations.
// Data, not code. No new storage backend or public/AI/native grant.
require_once __DIR__.'/api.php';
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/db.php';

const CMS_BLOCK_DATASET_MAX_BYTES=2097152;
function cms_block_dataset_digest(string $digest): string {
    if(!preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new InvalidArgumentException('Invalid dataset SHA-256.');
    return $digest;
}
function cms_block_dataset_contract(string $operation): array {
    $def=cms_core_block_api_definitions()[$operation]??null;
    if(!$def||!isset($def['dataset_fields'])||($def['effect']??null)!=='read'||isset($def['calculation']))
        throw new InvalidArgumentException('Operation does not accept installed datasets.');
    return $def;
}
function cms_block_dataset_address(string $operation,string $digest): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $def=cms_block_dataset_contract($operation);cms_block_dataset_digest($digest);
    $a=cms_store_address(sps_data_path('private/service-data/'.$def['block_owner'].'/'.$digest.'.json'));
    if(!$a||$a['space']!=='private'||$a['key']!=='service-data/'.$def['block_owner'].'/'.$digest.'.json')
        throw new LogicException('Dataset address is not a core record.');
    return $a;
}
function cms_block_dataset_keys(array $v,array $keys): bool {
    return count($v)===count($keys)&&!array_diff($keys,array_keys($v));
}
function cms_block_dataset_input(array $def,array $data,array $input): array {
    if(array_intersect_key($data,$input)) throw new InvalidArgumentException('Installed dataset fields cannot be overridden.');
    return cms_core_api_input_definition($def,$data+$input);
}
// The caller must obtain the expected digest by an independent review.
// A valid hash proves byte identity, not scientific accuracy or rights.
function cms_block_dataset_review(string $bytes,string $expected): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_block_dataset_digest($expected);
    if(strlen($bytes)<2||strlen($bytes)>CMS_BLOCK_DATASET_MAX_BYTES||!hash_equals($expected,hash('sha256',$bytes)))
        throw new InvalidArgumentException('Dataset bytes do not match reviewed SHA-256 or size limit.');
    $r=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($r)||!cms_block_dataset_keys($r,['format','operation','version','provenance','data','probe'])||
        $r['format']!==1||!is_string($r['operation'])||!is_int($r['version'])||
        !is_array($r['provenance'])||!is_array($r['data'])||!is_array($r['probe']))
        throw new InvalidArgumentException('Invalid dataset envelope.');
    $def=cms_block_dataset_contract($r['operation']);
    if($r['version']!==$def['version']||!cms_block_dataset_keys($r['data'],$def['dataset_fields']))
        throw new InvalidArgumentException('Dataset operation version or bound fields differ.');
    $p=$r['provenance'];
    if(!cms_block_dataset_keys($p,['source','sha256'])||!is_string($p['source'])||$p['source']===''||
        strlen($p['source'])>512||preg_match('/[\x00-\x1f\x7f]/',$p['source'])||!is_string($p['sha256']))
        throw new InvalidArgumentException('Invalid dataset provenance.');
    cms_block_dataset_digest($p['sha256']);
    // Validate the complete typed probe without executing any provider.
    cms_block_dataset_input($def,$r['data'],$r['probe']);
    return ['record'=>$r,'receipt'=>['sha256'=>$expected,'bytes'=>strlen($bytes),'operation'=>$r['operation'],
        'version'=>$r['version'],'fields'=>$def['dataset_fields'],'provenance'=>$p,'state'=>'reviewed-not-installed']];
}
function cms_block_dataset_execute(PDO $db,array $r,array $input): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $def=cms_block_dataset_contract($r['operation']);
    if($def['version']!==$r['version']||cms_core_service_block_state($def['block_owner'],$db)!=='ready')
        throw new DomainException('Dataset operation is unavailable.');
    return cms_core_api_call($r['operation'],cms_block_dataset_input($def,$r['data'],$input),
        CmsCoreApiContext::session($db),$r['version']);
}
function cms_block_dataset_install(PDO $db,string $bytes,string $digest): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $review=cms_block_dataset_review($bytes,$digest);$r=$review['record'];
    $a=cms_block_dataset_address($r['operation'],$digest);
    return cms_transaction($db,static function(PDO $db)use($a,$bytes,$digest,$r,$review):array {
        $old=cms_store_read($a,$db);
        if($old!==null&&!hash_equals($bytes,$old)) throw new RuntimeException('Immutable dataset record mismatch.');
        // Existing dispatcher validates the operation's semantic inputs and
        // result; the block never gets the database or a storage capability.
        $result=cms_block_dataset_execute($db,$r,$r['probe']);
        if($old===null) cms_store_write_inside($db,$a,$bytes);
        $receipt=$review['receipt'];$receipt['state']=$old===null?'installed':'already-installed';
        return $receipt+['probe_result'=>$result];
    });
}
function cms_block_dataset_load(PDO $db,string $operation,string $digest): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $a=cms_block_dataset_address($operation,$digest);
    $bytes=cms_store_read($a,$db);
    if($bytes===null) throw new DomainException('Dataset is not installed.');
    $r=cms_block_dataset_review($bytes,$digest);
    if($r['record']['operation']!==$operation) throw new DomainException('Dataset belongs to another operation.');
    $r['receipt']['state']='installed';
    return $r;
}
function cms_block_dataset_inspect(PDO $db,string $operation,string $digest): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $r=cms_block_dataset_load($db,$operation,$digest);
    $receipt=$r['receipt'];
    $receipt['available']=cms_core_service_block_state(cms_block_dataset_contract($operation)['block_owner'],$db)==='ready';
    return $receipt;
}
function cms_block_dataset_run(PDO $db,string $operation,string $digest,array $input): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_transaction($db,static function(PDO $db)use($operation,$digest,$input):array {
        $r=cms_block_dataset_load($db,$operation,$digest);
        return ['dataset'=>$r['receipt'],'result'=>cms_block_dataset_execute($db,$r['record'],$input)];
    });
}
