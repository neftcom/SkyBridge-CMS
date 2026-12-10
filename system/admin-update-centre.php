<?php
// Read-only transport projection. PHP never opens root-owned journal files
// or verifies an offer on behalf of the protected executor.
require_once __DIR__.'/core/release-identity.php';
require_once __DIR__.'/update-agent.php';

const SPS_UPDATE_CENTRE_SIZE=25;
function sps_update_centre_need(bool $ok): void {
    if(!$ok) throw new RuntimeException('up_agent_rejected');
}
function sps_update_centre_shape($value,array $keys): void {
    sps_update_centre_need(is_array($value)&&count($value)===count($keys)&&!array_diff($keys,array_keys($value)));
}
function sps_update_centre_page($raw): int {
    if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw)||(int)$raw>2147483647)
        throw new InvalidArgumentException('Invalid overview page.');
    return (int)$raw;
}
function sps_update_centre_family_label(string $family): string {
    return match($family) {
        'core-full'=>'up_centre_full','core-cumulative'=>'up_centre_patch','module'=>'modules',
        'vendor'=>'up_vendors','block'=>'thematic_blocks','template'=>'up_templates'
    };
}
function sps_update_centre_effect_label(string $effect): string {
    return match($effect) {
        'files-only'=>'up_kind_file_patch','migration'=>'up_kind_database_update',
        'configuration'=>'up_centre_configuration'
    };
}
function sps_update_centre_state_label(string $state): string {
    return match($state) {
        'ready'=>'up_centre_ready','busy'=>'up_centre_busy','unavailable'=>'up_centre_unavailable',
        'prepared'=>'up_centre_prepared','failed'=>'mt_failed','interrupted'=>'up_centre_interrupted',
        'accepted'=>'mt_accepted','rolled_back'=>'mt_rolled_back','recovery_required'=>'up_agent_recovery'
    };
}
function sps_update_centre_receipt($value,string $family,bool $nullable=false): void {
    if($value===null&&$nullable&&!str_starts_with($family,'core-')) return;
    sps_update_centre_shape($value,['version','build','schema']);
    $pattern=str_starts_with($family,'core-')?'/^[0-9]+\.[0-9]+[ab]?\.[0-9]+(?:-dev)?$/D':
        '/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';
    sps_update_centre_need(is_string($value['version'])&&strlen($value['version'])<=128&&
        preg_match($pattern,$value['version'])===1&&is_int($value['build']));
    cms_build_key($value['build']);
    $schema=$value['schema'];
    sps_update_centre_need($schema===null||is_int($schema)&&$schema>0&&$schema<=2147483647);
    if(str_starts_with($family,'core-')) sps_update_centre_need($schema!==null);
    if($family==='template') sps_update_centre_need($schema===null);
}
function sps_update_centre_rows($value,int $page,bool $history): array {
    sps_update_centre_shape($value,['page','more','rows']);
    sps_update_centre_need($value['page']===$page&&is_bool($value['more'])&&is_array($value['rows'])&&
        array_is_list($value['rows'])&&count($value['rows'])<=SPS_UPDATE_CENTRE_SIZE&&
        (!$value['more']||count($value['rows'])===SPS_UPDATE_CENTRE_SIZE));
    $seen=[];
    foreach($value['rows'] as $row) {
        $keys=['family','component','source','target','backend','database_effect'];
        if($history) array_push($keys,'operation','state','created_at');
        sps_update_centre_shape($row,$keys);
        $family=$row['family'];$id=$row['component'];$effect=$row['database_effect'];
        sps_update_centre_need(in_array($family,['core-full','core-cumulative','module','vendor','block','template'],true)&&
            is_string($id)&&strlen($id)<=128&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1&&
            (str_starts_with($family,'core-')?$id==='core':$id!=='core')&&
            in_array($row['backend'],['sqlite','postgresql'],true)&&
            in_array($effect,['files-only','migration','configuration'],true)&&
            (!in_array($family,['core-cumulative','template'],true)||$effect==='files-only'));
        sps_update_centre_receipt($row['source'],$family,true);sps_update_centre_receipt($row['target'],$family);
        if($row['source']!==null) sps_update_centre_need(cms_build_compare($row['source']['build'],$row['target']['build'])<0);
        if($history) {
            sps_update_centre_need(is_string($row['operation'])&&preg_match('/^[a-f0-9]{32}$/D',$row['operation'])===1&&
                in_array($row['state'],['prepared','failed','interrupted','accepted','rolled_back','recovery_required'],true)&&
                is_int($row['created_at'])&&$row['created_at']>=0&&$row['created_at']<=253402300799);
        }
        $key=$history?$row['operation']:$family.':'.$id;
        sps_update_centre_need(!isset($seen[$key]));$seen[$key]=true;
    }
    return $value;
}
function sps_update_centre_decode($reply,int $cataloguePage,int $historyPage): array {
    sps_update_centre_shape($reply,['ok','overview']);sps_update_centre_need($reply['ok']===true);
    $v=$reply['overview'];
    sps_update_centre_shape($v,['format','state','catalogue_generation','catalogue','history','apply_authorized']);
    sps_update_centre_need($v['format']==='skybridge.cms.package-overview/1'&&
        in_array($v['state'],['ready','busy','recovery_required'],true)&&$v['apply_authorized']===false&&
        ($v['catalogue_generation']===null||is_int($v['catalogue_generation'])&&$v['catalogue_generation']>0));
    $v['catalogue']=sps_update_centre_rows($v['catalogue'],$cataloguePage,false);
    $v['history']=sps_update_centre_rows($v['history'],$historyPage,true);
    if($v['catalogue_generation']===null) sps_update_centre_need(!$v['catalogue']['rows']&&!$v['catalogue']['more']);
    if($v['state']==='busy') sps_update_centre_need($v['catalogue_generation']===null&&!$v['history']['rows']&&!$v['history']['more']);
    return $v;
}
function sps_update_centre_overview(string $site,int $cataloguePage,int $historyPage,?callable $transport=null): array {
    $empty=static fn(int $page)=>['page'=>$page,'more'=>false,'rows'=>[]];
    $unavailable=['format'=>'skybridge.cms.package-overview/1','state'=>'unavailable','catalogue_generation'=>null,
        'catalogue'=>$empty($cataloguePage),'history'=>$empty($historyPage),'apply_authorized'=>false];
    if(!sps_agent_registered($site)) return $unavailable;
    try {
        $transport??='sps_agent_request';
        return sps_update_centre_decode($transport($site,['operation'=>'package-overview',
            'catalogue_page'=>$cataloguePage,'history_page'=>$historyPage]),$cataloguePage,$historyPage);
    } catch(Throwable $e) {return $unavailable;}
}
