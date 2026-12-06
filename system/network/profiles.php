<?php
require_once __DIR__.'/profile-format.php';
// The target catalogue is deployment-owned. Provider destination validation
// remains with the existing adapter; no custom URL field or arbitrary proxy
// endpoint is added to the public/module/AI request contract.
function cms_network_targets(): array {
    static $catalog=null;if($catalog!==null) return $catalog;
    require_once dirname(__DIR__).'/bot-network.php';
    require_once dirname(__DIR__).'/ai/providers.php';
    $out=['telegram'=>['label'=>'Telegram Bot API','host'=>sps_bot_network_host('telegram')],
        'max'=>['label'=>'MAX API','host'=>sps_bot_network_host('max')]];
    require_once dirname(__DIR__).'/core/calculation-remote-format.php';
    // Keep this target identity stable even when the deployment endpoint is
    // disabled, so an old route binding cannot break unrelated services.
    $computeHost='';
    try {$computeHost=(string)parse_url(cms_compute_endpoint(cms_compute_environment('SKYBRIDGE_COMPUTE_ENDPOINT')),PHP_URL_HOST);}catch(InvalidArgumentException $e){}
    $out['compute']=['label'=>'External computation','host'=>$computeHost];
    foreach(sps_ai_profile_providers() as $id=>$provider)
        $out['ai.'.$id]=['label'=>$provider['label'],'host'=>parse_url($provider['url'],PHP_URL_HOST)];
    return $catalog=$out;
}
function cms_network_address(): array {
    require_once dirname(__DIR__).'/core/module-store.php';
    require_once dirname(__DIR__).'/storage/paths.php';
    $a=cms_store_address(sps_data_path('private/network/profiles.json'));
    if(!$a||$a['space']!=='private'||$a['key']!=='network/profiles.json') throw new LogicException('Invalid network record address.');
    return $a;
}
function cms_network_state(?PDO $db=null): array {
    if(!defined('DR')&&$db===null) return cms_network_default_state(); // standalone policy tools
    $raw=cms_store_read(cms_network_address(),$db);
    return $raw===null?cms_network_default_state():cms_network_state_validate(json_decode($raw,true,32,JSON_THROW_ON_ERROR),cms_network_targets());
}
function cms_network_snapshot(string $target): array {return cms_network_select(cms_network_state(),cms_network_targets(),$target);}
function cms_network_assert(array $snapshot,string $target): void {
    if($snapshot!==cms_network_snapshot($target)) throw new DomainException('Network route changed.');
}
function cms_network_ai_snapshot(array $connection): ?array {
    $target='ai.'.($connection['provider']??'');
    // UI-selected compatible endpoints require the existing public DNS pin.
    // Operator-configured custom endpoints retain their separate policy.
    return isset(cms_network_targets()[$target])?cms_network_snapshot($target):null;
}
function cms_network_write(PDO $db,string $action,array $post): void {
    if(!$db->inTransaction()) throw new LogicException('Network write snapshot required.');
    $address=cms_network_address();cms_store_reserve_inside($db);
    $s=cms_network_edit(cms_network_state($db),cms_network_targets(),$action,$post);
    cms_store_write_inside($db,$address,json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_network_probe(string $target,?callable $transport=null): array {
    require_once __DIR__.'/transport.php';
    $spec=cms_network_targets()[$target]??throw new InvalidArgumentException('Unknown network target.');
    if(($spec['host']??'')==='') throw new DomainException('Network target is not configured.');
    if(function_exists('cms_db_exists')&&cms_db_exists()&&cms_db()->inTransaction()) throw new LogicException('Network probe requires idle database.');
    $snapshot=cms_network_snapshot($target);$start=hrtime(true);
    // No provider API token, question, account or user data is sent.
    $transport??='cms_net_attempt';
    $r=$transport('https://'.$spec['host'].'/','HEAD',['Accept: */*'],null,
        ['connect_ms'=>4000,'timeout_ms'=>8000,'limit'=>0,'response'=>'discard','route'=>$snapshot['route']]);
    cms_network_assert($snapshot,$target);
    return ['http'=>(int)$r['http'],'errno'=>(int)$r['errno'],'elapsed_ms'=>(int)round((hrtime(true)-$start)/1000000)];
}
