<?php
// SPDX-License-Identifier: MIT
// Read-only evidence from the existing result store. No new persistence,
// provider invocation, archive discovery or original input disclosure.
require_once __DIR__.'/calculations.php';
const CMS_CALCULATION_EVIDENCE_BYTES=16384;
function cms_calculation_evidence(PDO $db,int $actor,array $input): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $in=cms_calculation_evidence_ref($input);
    $row=cms_calculation_owned_row($db,$actor,$in['job_id'],$in['operation'],$in['operation_version']);
    if($row['state']!=='completed'||cms_calculation_purged($row)||(int)$row['revision']!==$in['revision'])
        throw new DomainException('Calculation evidence unavailable.');
    $def=cms_calculation_definition($in['operation'],$in['operation_version']);
    if(cms_core_service_block_state($def['block_owner'],$db)!=='ready')
        throw new DomainException('Calculation evidence unavailable.');
    $meta=cms_calculation_metadata($row);
    if($in['position']>=$meta['total']) throw new DomainException('Calculation evidence unavailable.');
    // Bound the fetched payload before materializing it. The same SQL length
    // expression works for the UTF-8 canonical result on both backends;
    // byte length is checked again after retrieval.
    $item=cms_query($db,'SELECT result_json,result_sha256 FROM core_calculation_items WHERE job_id=? AND position=? AND result_json IS NOT NULL AND length(result_json)<=?',
        [$in['job_id'],$in['position'],CMS_CALCULATION_EVIDENCE_BYTES])->fetch();
    if(!$item||!is_string($item['result_json'])||!is_string($item['result_sha256'])||
        strlen($item['result_json'])>CMS_CALCULATION_EVIDENCE_BYTES||
        !hash_equals($in['result_sha256'],$item['result_sha256'])||
        !hash_equals($item['result_sha256'],hash('sha256',$item['result_json'])))
        throw new DomainException('Calculation evidence unavailable.');
    $result=json_decode($item['result_json'],true,32,JSON_THROW_ON_ERROR);
    if(!is_array($result)||cms_calculation_json($result)!==$item['result_json']||
        !cms_core_api_type($result,cms_calculation_user_contract($def)['result']))
        throw new DomainException('Calculation evidence unavailable.');
    $provenance=[];
    foreach(['data_revision','units','precision'] as $name) {
        $value=$meta['provenance'][$name]??null;
        if(!is_string($value)||$value===''||strlen($value)>256||!preg_match('//u',$value)||
            preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new DomainException('Calculation evidence unavailable.');
        $provenance[$name]=$value;
    }
    return ['operation'=>$in['operation'],'operation_version'=>$in['operation_version'],
        'position'=>$in['position'],'result_sha256'=>$item['result_sha256'],'result'=>$result]+$provenance;
}
