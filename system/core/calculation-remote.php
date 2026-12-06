<?php
// SPDX-License-Identifier: MIT
// One optional trusted external executor. Local calculation provenance,
// scheduler lease and account authorization remain authoritative.
require_once __DIR__.'/calculation-remote-format.php';
require_once dirname(__DIR__).'/network/profiles.php';
require_once dirname(__DIR__).'/network/transport.php';
require_once __DIR__.'/calculations.php';

function cms_compute_client_snapshot(PDO $db,string $operation,int $version): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Compute configuration snapshot required.');
    $config=cms_compute_client_config();
    if($config===null||($config['operations'][$operation]??null)!==$version)
        throw new DomainException('External calculation operation not approved.');
    $route=cms_network_select(cms_network_state($db),cms_network_targets(),'compute');
    $pin=cms_calculation_digest(['endpoint'=>$config['endpoint'],'key_id'=>hash('sha256',$config['key']),
        'operations'=>$config['operations'],'route_stamp'=>$route['stamp'],'route_mode'=>$route['route']['mode']]);
    return ['endpoint'=>$config['endpoint'],'key'=>$config['key'],'route'=>$route['route'],'pin'=>$pin];
}
function cms_compute_client_available(PDO $db,string $operation,int $version): bool {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    try {cms_compute_client_snapshot($db,$operation,$version);return true;}
    catch(InvalidArgumentException|DomainException $e) {return false;}
}
function cms_compute_request(array $claim,int $now): array {
    $meta=$claim['meta'];$items=[];
    foreach($claim['items'] as $item) $items[]=['position'=>(int)$item['position'],'input_json'=>$item['input_json'],'steps'=>(int)$item['steps'],
        'checkpoint_json'=>$item['checkpoint_json'],'checkpoint_sha256'=>$item['checkpoint_sha256']];
    $request=['format'=>1,'nonce'=>bin2hex(random_bytes(16)),'issued_at'=>$now,'expires_at'=>min((int)$claim['row']['lease_until'],$now+CMS_COMPUTE_TTL),
        'operation'=>$meta['operation'],'operation_version'=>$meta['operation_version'],'provenance'=>$meta['provenance'],'items'=>$items];
    cms_compute_request_validate($request,$now);return $request;
}
function cms_compute_send(array $snapshot,array $request,?callable $transport=null): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $wire=cms_compute_sign($request,$snapshot['key'],'request');
    if(strlen($wire)>CMS_COMPUTE_REQUEST_BYTES) throw new DomainException('Compute request exceeds wire budget.');
    $remaining=($request['expires_at']-time())*1000-1000;
    if($remaining<1000) throw new RuntimeException('Compute lease has insufficient time.');
    $transport??='cms_net_attempt';
    $r=$transport($snapshot['endpoint'],'POST',['Content-Type: application/json','Accept: application/json'],$wire,
        ['connect_ms'=>4000,'timeout_ms'=>min(45000,$remaining),'limit'=>CMS_COMPUTE_RESPONSE_BYTES,'route'=>$snapshot['route']]);
    if(($r['oversize']??false)===true) throw new DomainException('Compute response exceeds wire budget.');
    if(in_array($r['http']??0,[400,401,403,404,405,409,413,415],true)) throw new DomainException('External calculation request refused.');
    if(empty($r['ok'])||($r['http']??0)!==200||($r['redirect']??'')!==''||!is_string($r['body']??null)||
        !str_starts_with(strtolower((string)($r['type']??'')),'application/json'))
        throw new RuntimeException('External computation unavailable.');
    return cms_compute_response_open($r['body'],$snapshot['key'],$request,time());
}
// Receiver deliberately has no account/browser context. It can execute only
// an approved pure operation on its own selected block/configuration snapshot.
function cms_compute_receive(PDO $db,string $wire,array $config,int $now): string {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if($db->inTransaction()) throw new LogicException('Compute receiver requires an idle database.');
    $request=cms_compute_open($wire,$config['key'],'request');
    cms_compute_request_validate($request,$now);
    $op=$request['operation'];$version=$request['operation_version'];
    if(($config['operations'][$op]??null)!==$version) throw new DomainException('Compute operation not approved.');
    $out=cms_calculation_execution_scope($db,null,static fn()=>cms_transaction($db,static function(PDO $db)use($request,$op,$version):array {
        $def=cms_calculation_definition($op,$version);
        if(cms_calculation_provenance($db,$op,$version)!==$request['provenance']) throw new DomainException('Compute implementation or settings mismatch.');
        $items=$request['items'];
        if(count($items)>$def['calculation']['step_items']) throw new DomainException('Compute slice exceeds operation budget.');
        if(cms_calculation_continuation($def)!==null)
            $out=cms_calculation_continue_execute($db,$def,['operation'=>$op,'operation_version'=>$version],$items);
        else {
            foreach($items as $item) if($item['steps']!==0) throw new DomainException('Independent calculation cannot contain checkpoint state.');
            $inputs=array_map(static fn($r)=>json_decode($r['input_json'],true,32,JSON_THROW_ON_ERROR),$items);
            $out=cms_calculation_execute($db,$op,$version,$inputs);
        }
        if(cms_calculation_provenance($db,$op,$version)!==$request['provenance']) throw new DomainException('Compute implementation changed.');
        return $out;
    }));
    if(time()>=$request['expires_at']) throw new DomainException('Compute request expired during execution.');
    $reply=cms_compute_sign(['format'=>1,'nonce'=>$request['nonce'],'request_sha256'=>cms_calculation_digest($request),'outputs'=>$out],$config['key'],'response');
    if(strlen($reply)>CMS_COMPUTE_RESPONSE_BYTES) throw new DomainException('Compute response exceeds wire budget.');
    return $reply;
}
