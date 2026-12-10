<?php
// SPDX-License-Identifier: MIT
// Trusted site controller, not an AI/module API or a raw browser result reader.
if(!defined('DR')){http_response_code(404);return;}
require_once DR.'/modules/veda/terrain-evidence.php';
function veda_workspace_evidence_action(PDO $db,array $reviewed,array $model,string $radius,array $post): array {
    if(!cms_module_owner_session($db))throw new DomainException('Owner session required.');
    $action=$post['veda_evidence_action']??null;
    if(!in_array($action,['preview','save'],true))throw new InvalidArgumentException('Evidence action.');
    if($action==='save'){
        $raw=$post['veda_evidence_confirm']??null;
        if(!is_string($raw)||strlen($raw)>1024)throw new InvalidArgumentException('Evidence confirmation.');
        $input=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($input)||!cms_block_dataset_keys($input,['kind','epoch','expected','rows','packet','actor']))
            throw new InvalidArgumentException('Evidence confirmation fields.');
    }else $input=['kind'=>$post['veda_evidence_kind']??null,'epoch'=>$post['veda_evidence_epoch']??null,
        'expected'=>$post['veda_evidence_expected']??null,'rows'=>$post['veda_evidence_rows']??null];
    foreach($input as $v)if(!is_string($v)||strlen($v)>160)throw new InvalidArgumentException('Evidence input.');
    $packet=veda_evidence_packet($reviewed,$model,$input['kind'],$input['epoch'],$input['expected'],$input['rows']);
    $text=cms_calculation_json($packet);$digest=hash('sha256',$text);
    if($action==='save'&&(!hash_equals($digest,$input['packet'])||!preg_match('/^[1-9][0-9]{0,17}$/D',$input['actor'])))
        throw new DomainException('Selected preview changed.');
    // Re-admit source and public account in the same transaction as the
    // existing workspace save. A preview is not permission or a write.
    return cms_transaction($db,static function(PDO $db)use($reviewed,$radius,$input,$packet,$text,$digest,$action):array {
        if(!cms_module_owner_session($db))throw new DomainException('Owner session changed.');
        $now=time();$point=array_intersect_key($reviewed['input']['observer'],array_fill_keys(['latitude','longitude'],true));
        $plan=cms_geodata_observer_terrain_plan_inside($db,$point,$radius,$now);
        if($plan['source']===null||$plan['plan_sha256']!==$reviewed['terrain_plan_sha256']||
            $plan['catalogue_sha256']!==$reviewed['source']['catalogue_sha256']||
            cms_core_service_block_state('position',$db)!=='ready'||cms_core_service_block_state('astronomy',$db)!=='ready')
            throw new DomainException('Reviewed source changed.');
        if(time()>=$plan['source']['valid_until'])throw new DomainException('Reviewed source expired.');
        $destination=cms_visualizer_region_evidence_destination($db);
        if($action==='save'){
            if($destination===null||(string)$destination['actor']!==$input['actor']||time()>=$plan['source']['valid_until'])
                throw new DomainException('Selected destination changed.');
            return cms_visualizer_region_evidence_save_inside($db,$destination['actor'],$packet)+['confirmation'=>null,'destination'=>$destination['login']];
        }
        $confirmation=$destination===null?null:$input+['packet'=>$digest,'actor'=>(string)$destination['actor']];
        return ['name'=>null,'text'=>$text,'receipt'=>null,'confirmation'=>$confirmation,'destination'=>$destination['login']??null];
    });
}
