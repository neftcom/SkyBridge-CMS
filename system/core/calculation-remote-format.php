<?php
// SPDX-License-Identifier: MIT
// Deployment-owned transport configuration; never supplied by a module,
// template, account or model. The same key authenticates request/response
// in different HMAC domains. No credential appears in a run or its result.
require_once __DIR__.'/calculation-format.php';
const CMS_COMPUTE_PATH='/api/v1/computestep';
const CMS_COMPUTE_REQUEST_BYTES=6291456;
const CMS_COMPUTE_RESPONSE_BYTES=10485760;
const CMS_COMPUTE_TTL=55;
function cms_compute_endpoint(string $url): string {
    if(strlen($url)>512||!preg_match('~^https://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?/api/v1/computestep$~D',$url))
        throw new InvalidArgumentException('Invalid deployment compute endpoint.');
    return $url;
}
function cms_compute_key(string $key): string {
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)) throw new InvalidArgumentException('Invalid compute key.');
    return $key;
}
function cms_compute_operations(string $list): array {
    $out=[];
    foreach(explode(',',$list) as $entry) {
        if(!preg_match('/^(block\.[a-z][a-z0-9-]*\.[a-z][a-z0-9_]*)@([1-9][0-9]{0,8})$/D',$entry,$m)||isset($out[$m[1]])||count($out)>=256)
            throw new InvalidArgumentException('Invalid compute operation allowlist.');
        $out[$m[1]]=(int)$m[2];
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_compute_environment(string $key): string {
    if(function_exists('cms_module_api_assert_internal')) cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $value=getenv($key);return is_string($value)?$value:'';
}
function cms_compute_client_config(): ?array {
    if(function_exists('cms_module_api_assert_internal')) cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $url=cms_compute_environment('SKYBRIDGE_COMPUTE_ENDPOINT');
    $key=cms_compute_environment('SKYBRIDGE_COMPUTE_KEY');
    $ops=cms_compute_environment('SKYBRIDGE_COMPUTE_OPERATIONS');
    if($url===''&&$key===''&&$ops==='') return null;
    return ['endpoint'=>cms_compute_endpoint($url),'key'=>cms_compute_key($key),'operations'=>cms_compute_operations($ops)];
}
function cms_compute_receiver_config(): ?array {
    if(function_exists('cms_module_api_assert_internal')) cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $key=cms_compute_environment('SKYBRIDGE_COMPUTE_ACCEPT_KEY');$ops=cms_compute_environment('SKYBRIDGE_COMPUTE_ACCEPT_OPERATIONS');
    if($key===''&&$ops==='') return null;
    return ['key'=>cms_compute_key($key),'operations'=>cms_compute_operations($ops)];
}
function cms_compute_sign(array $payload,string $key,string $kind): string {
    if(!in_array($kind,['request','response'],true)) throw new LogicException('Invalid compute envelope kind.');
    return cms_calculation_json(['payload'=>$payload,'mac'=>hash_hmac('sha256','skybridge.compute.'.$kind.'.v1'."\0".cms_calculation_json($payload),hex2bin(cms_compute_key($key)))]);
}
function cms_compute_open(string $wire,string $key,string $kind): array {
    $limit=$kind==='request'?CMS_COMPUTE_REQUEST_BYTES:CMS_COMPUTE_RESPONSE_BYTES;
    if(strlen($wire)>$limit||!str_starts_with($wire,'{')) throw new DomainException('Invalid compute envelope.');
    $box=json_decode($wire,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($box)||count($box)!==2||!is_array($box['payload']??null)||!is_string($box['mac']??null)||
        !hash_equals(cms_compute_sign($box['payload'],$key,$kind),$wire))
        throw new DomainException('Compute envelope authentication failed.');
    return $box['payload'];
}
function cms_compute_request_validate(array $p,int $now): void {
    $keys=['format','nonce','issued_at','expires_at','operation','operation_version','provenance','items'];
    if(count($p)!==count($keys)||array_diff(array_keys($p),$keys)||($p['format']??null)!==1||
        !is_string($p['nonce']??null)||!preg_match('/^[a-f0-9]{32}$/D',$p['nonce'])||
        !is_int($p['issued_at']??null)||!is_int($p['expires_at']??null)||$p['issued_at']<1||$p['issued_at']>$now+10||
        $p['expires_at']<=$now||$p['expires_at']<=$p['issued_at']||$p['expires_at']-$p['issued_at']>CMS_COMPUTE_TTL||
        !is_string($p['operation']??null)||!is_int($p['operation_version']??null)||$p['operation_version']<1||
        !is_array($p['provenance']??null)||!is_array($p['items']??null)||!array_is_list($p['items'])||!$p['items']||count($p['items'])>128)
        throw new DomainException('Invalid or expired compute request.');
    $position=-1;
    foreach($p['items'] as $item) {
        if(!is_array($item)||count($item)!==5||array_diff(array_keys($item),['position','input_json','steps','checkpoint_json','checkpoint_sha256'])||
            !is_int($item['position']??null)||$item['position']<0||$item['position']<=$position||
            !is_string($item['input_json']??null)||strlen($item['input_json'])>CMS_CALCULATION_INPUT_BYTES||
            !is_int($item['steps']??null)||$item['steps']<0||!array_key_exists('checkpoint_json',$item)||!array_key_exists('checkpoint_sha256',$item)||
            ($item['steps']===0?($item['checkpoint_json']!==null||$item['checkpoint_sha256']!==null):
                (!is_string($item['checkpoint_json'])||strlen($item['checkpoint_json'])>CMS_CALCULATION_CHECKPOINT_BYTES||
                 !is_string($item['checkpoint_sha256'])||!hash_equals($item['checkpoint_sha256'],hash('sha256',$item['checkpoint_json'])))))
            throw new DomainException('Invalid compute item.');
        $input=json_decode($item['input_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($input)||cms_calculation_json($input)!==$item['input_json']) throw new DomainException('Invalid compute input encoding.');
        $position=$item['position'];
    }
}
function cms_compute_response_open(string $wire,string $key,array $request,int $now): array {
    $p=cms_compute_open($wire,$key,'response');
    if($now>=$request['expires_at']||count($p)!==4||($p['format']??null)!==1||($p['nonce']??null)!==$request['nonce']||
        ($p['request_sha256']??null)!==cms_calculation_digest($request)||!is_array($p['outputs']??null)||
        !array_is_list($p['outputs'])||count($p['outputs'])!==count($request['items']))
        throw new DomainException('Compute response does not match the live request.');
    return $p['outputs'];
}
