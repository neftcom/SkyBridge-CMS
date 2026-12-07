<?php
// The core owns intake coordination. Producers submit a typed request to
// the service; only the selected deployment-owned adapter sees its targets.
// A missing/disabled receiver is an unavailable service, not a dependency
// of the producer. No transport is performed in the enqueue transaction.
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/operation-events.php';
require_once dirname(__DIR__).'/storage-atomic.php';
function cms_intake_provider_ids(): array {
    $ids=[];
    if (!class_exists('Module')) return $ids;
    foreach(cms_module_discovery()['packages'] as $id=>$p)
        if (($p['intake_provider']??null)===1&&Module::enabled($id)) $ids[]=$id;
    sort($ids,SORT_STRING);return $ids;
}
function cms_intake_provider(string $id): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    static $handlers=[];
    $p=cms_module_package($id);
    if (($p['intake_provider']??null)!==1||!class_exists('Module')||!Module::enabled($id))
        throw new DomainException('Intake receiver unavailable.');
    $file=cms_package_directory($id).'/intake.php';
    if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Intake provider missing.');
    if (isset($handlers[$id])) return $handlers[$id];
    $value=(static fn(string $file)=>require $file)($file);
    $keys=['channels','enqueue','dispatch','private_target'];
    if (!is_array($value)||array_diff($keys,array_keys($value))||array_diff(array_keys($value),$keys))
        throw new RuntimeException('Invalid intake provider contract.');
    foreach($value as $handler) if (!$handler instanceof Closure) throw new RuntimeException('Invalid intake provider handler.');
    return $handlers[$id]=$value;
}
// Providers project public labels and validated public links only. Keep the
// receiver identity inside core routing; never pass private destination data
// to the producer or to the public form model.
function cms_intake_routes(): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    require_once dirname(__DIR__).'/messaging/service.php';
    $routes=[];
    foreach(cms_intake_provider_ids() as $id) {
        $channels=cms_intake_provider($id)['channels']();
        if (!is_array($channels)) throw new RuntimeException('Invalid intake channels.');
        foreach($channels as $channel=>$info) {
            if (!in_array($channel,['mail','telegram','max'],true)||!is_array($info)||array_diff(array_keys($info),['label','url'])||
                !is_string($info['label']??null)||trim($info['label'])===''||!is_string($info['url']??null)||
                ($info['url']!==''&&($channel==='mail'||cms_messaging_public_url($channel,$info['url'])!==$info['url'])))
                throw new RuntimeException('Invalid intake channel projection.');
            // A channel is an unambiguous owner-configured destination, not a
            // broadcast. A competing claim must never cause duplicate delivery.
            if (isset($routes[$channel])) throw new DomainException('Ambiguous intake channel configuration.');
            $routes[$channel]=$info+['provider'=>$id];
        }
    }
    return $routes;
}
function cms_intake_enqueue_inside(PDO $db,string $id,string $body,string $reply,string $channel,?string $expectedProvider=null): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if ($db!==cms_db()||!$db->inTransaction()) throw new LogicException('Intake transaction required.');
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)||trim($body)===''||!preg_match('//u',$body)||!preg_match('//u',$reply))
        throw new InvalidArgumentException('Invalid intake request.');
    $routes=cms_intake_routes();
    if ($channel==='') $channel=(string)(array_key_first($routes)??'');
    $provider=$routes[$channel]['provider']??null;
    if ($provider===null||($expectedProvider!==null&&$provider!==$expectedProvider)) throw new DomainException('Intake channel unavailable or changed.');
    // Reserve globally before invoking the selected owned writer. Any
    // failed enqueue rolls back this marker with the form and queue rows.
    cms_intake_reserve_inside($db,$id);
    cms_intake_provider($provider)['enqueue']($db,$id,$body,$reply,$channel);
    if (!$db->inTransaction()) throw new LogicException('Intake provider left the transaction.');
    return ['provider'=>$provider,'id'=>$id];
}
function cms_intake_dispatch(array $receipt): bool {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if (array_keys($receipt)!==['provider','id']||!cms_module_id_valid($receipt['provider']??null)||
        !is_string($receipt['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$receipt['id']))
        throw new InvalidArgumentException('Invalid intake receipt.');
    if (cms_db()->inTransaction()) throw new LogicException('Intake dispatch requires an idle database.');
    $lock=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($lock===null) return false;
    try {
        $provider=cms_intake_provider($receipt['provider']);
        $result=$provider['dispatch']($receipt['id']);
        if (!is_bool($result)) throw new RuntimeException('Invalid intake delivery receipt.');
        return $result;
    } finally {fclose($lock);}
}
// Trusted entrypoints (e.g. the assistant's verified webhook) validate their
// own consent/rate policy before calling this core service. Not a public HTTP API.
function cms_intake_submit(string $id,string $body,string $reply='',string $channel=''): string {
    $db=cms_db();
    if ($db->inTransaction()) throw new LogicException('Intake submission owns its transaction.');
    try {$receipt=cms_transaction($db,static fn(PDO $db)=>cms_intake_enqueue_inside($db,$id,$body,$reply,$channel));}
    catch(DomainException $e) {return 'unavailable';}
    try {return cms_intake_dispatch($receipt)?'delivered':'queued';}
    catch(Throwable $e) {return 'queued';}
}
// Only the core credential service reads these private destinations. The
// connection cannot be changed or removed while a configured receiver needs it.
function cms_intake_private_targets(string $service): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if (!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Unknown intake transport.');
    $targets=[];
    foreach(cms_intake_provider_ids() as $id) {
        $target=cms_intake_provider($id)['private_target']($service);
        if ($target===null) continue;
        if (!is_string($target)||$target==='') throw new RuntimeException('Invalid intake target.');
        $targets[$target]=true;
    }
    return array_map('strval',array_keys($targets));
}
