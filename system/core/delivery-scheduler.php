<?php
// Internal worker for trusted deployed modules. A provider owns one unit of
// work per invocation and reserves its durable receipt before network I/O.
require_once __DIR__.'/module-catalog.php';
function cms_delivery_worker_providers(): array {
    $ids=[];
    foreach(cms_module_discovery()['packages'] as $id=>$p)
        if (($p['delivery_provider']??null)===1&&class_exists('Module')&&Module::enabled($id)) $ids[]=$id;
    sort($ids,SORT_STRING);return $ids;
}
function cms_delivery_worker_next(string $id): ?string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid delivery provider.');
    if (!class_exists('Module')||!Module::enabled($id)) return null;
    $p=cms_module_package($id);
    if (($p['delivery_provider']??null)!==1) throw new DomainException('Delivery provider unavailable.');
    if (cms_db()->inTransaction()) throw new LogicException('External delivery requires an idle database.');
    $lock=sps_storage_lock(sps_private_area('delivery-workers').'/'.$id.'.lock',true,false,true,true);
    if ($lock===null) return null;
    $state=null;
    try {
        $state=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
        if ($state===null||!Module::enabled($id)) return null;
        $file=cms_package_directory($id).'/delivery.php';
        if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Delivery provider missing.');
        $next=(static fn(string $file)=>require $file)($file);
        if (!$next instanceof Closure) throw new RuntimeException('Invalid delivery provider.');
        $result=$next();
        if (!in_array($result,[null,'sent','already','disabled','changed'],true)) throw new RuntimeException('Invalid delivery result.');
        return $result;
    } finally {if (is_resource($state)) fclose($state);fclose($lock);}
}
// Fair rounds: one item per provider, plus a separate transactional queue
// step. A failed provider does not prevent other providers from progressing.
function cms_delivery_worker_round(array &$ids,array &$counts,?float $deadline=null): void {
    foreach($ids as $key=>$id) {
        if ($deadline!==null&&hrtime(true)/1e9>=$deadline) break;
        try {
            if (cms_delivery_worker_next($id)==='sent') ++$counts[$id]['sent'];
            else unset($ids[$key]);
        } catch(Throwable $e) {
            error_log('CMS: delivery provider failed: '.$id.' '.get_class($e));
            $counts[$id]['failed']=true;unset($ids[$key]);
        }
    }
}
