<?php
// Exercise the real delivery worker and locking; transports are fixtures.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['CMS: delivery provider failed: alpha RuntimeException']);
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-delivery-worker-'.bin2hex(random_bytes(12));
mkdir($root.'/system/core',0700,true);mkdir($root.'/system/storage',0700,true);mkdir($root.'/data/config',0700,true);mkdir($root.'/private',0700);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($root);
});
copy($source.'/system/core/delivery-scheduler.php',$root.'/system/core/delivery-scheduler.php');
copy($source.'/system/storage-atomic.php',$root.'/system/storage-atomic.php');
file_put_contents($root.'/system/core/module-catalog.php',"<?php\n");
file_put_contents($root.'/system/storage/record-io.php',"<?php\n");
define('DR',$root);
class Module {
    public static array $state=['alpha'=>true,'beta'=>true,'gamma'=>false,'unrelated'=>true];
    public static function enabled($id): bool {return self::$state[$id]??false;}
}
class DeliveryDb extends PDO {
    public bool $active=false;
    function __construct() {}
    function inTransaction(): bool {return $this->active;}
}
function cms_db(): PDO {return $GLOBALS['db'];}
function cms_module_id_valid($id): bool {return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;}
function cms_module_discovery(): array {return ['packages'=>$GLOBALS['packages']];}
function cms_module_package(string $id): array {return $GLOBALS['packages'][$id]??throw new InvalidArgumentException('Unknown provider');}
function cms_package_directory(string $id): string {return DR.'/modules/'.$id;}
function sps_private_area(string $area): string {$path=DR.'/private/'.$area;if(!is_dir($path))mkdir($path,0700);return $path;}
function sps_data_path(string $relative): string {return DR.'/data/'.$relative;}
require $root.'/system/storage-atomic.php';require $root.'/system/core/delivery-scheduler.php';
$db=new DeliveryDb();$packages=['alpha'=>['delivery_provider'=>1],'beta'=>['delivery_provider'=>1],'gamma'=>['delivery_provider'=>1],'unrelated'=>[]];$calls=[];$results=[];
foreach(['alpha','beta','gamma'] as $id) {
    mkdir(cms_package_directory($id),0700,true);
    file_put_contents(cms_package_directory($id).'/delivery.php',"<?php return static function(){return fixture_delivery('".$id."');};");
}
function fixture_delivery(string $id): ?string {
    if (cms_db()->inTransaction()) throw new LogicException('Transport in database transaction');
    $GLOBALS['calls'][]=$id;
    $r=array_shift($GLOBALS['results'][$id]);
    if ($r==='throw') throw new RuntimeException('fixture transport uncertain');
    return $r;
}
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Delivery worker check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|RuntimeException $e){ck(true);return;}throw new LogicException('Expected rejection');}
ck(cms_delivery_worker_providers()===['alpha','beta']);
ck(cms_delivery_worker_next('gamma')===null&&$calls===[]);
reject(fn()=>cms_delivery_worker_next('../alpha'));
reject(fn()=>cms_delivery_worker_next('unrelated'));
$db->active=true;reject(fn()=>cms_delivery_worker_next('alpha'));$db->active=false;
$lock=sps_storage_lock(sps_private_area('delivery-workers').'/alpha.lock',true);
ck(cms_delivery_worker_next('alpha')===null&&$calls===[]);fclose($lock);
$lock=sps_storage_lock(sps_data_path('config/module-state.lock'),true);
ck(cms_delivery_worker_next('alpha')===null&&$calls===[]);fclose($lock);
$ids=cms_delivery_worker_providers();$counts=array_fill_keys($ids,['sent'=>0,'failed'=>false]);
$results=['alpha'=>['sent','throw'],'beta'=>['sent','sent',null]];
cms_delivery_worker_round($ids,$counts);ck($calls===['alpha','beta']&&$counts['alpha']['sent']===1&&$counts['beta']['sent']===1);
cms_delivery_worker_round($ids,$counts);ck($counts['alpha']['failed']&&$counts['beta']['sent']===2&&array_values($ids)===['beta']);
cms_delivery_worker_round($ids,$counts);ck($ids===[]&&count($calls)===5);
$ids=['alpha'];$results['alpha']=['sent'];$before=$calls;
cms_delivery_worker_round($ids,$counts,hrtime(true)/1e9-1);ck($calls===$before&&$ids===['alpha']);
Module::$state['alpha']=false;ck(cms_delivery_worker_next('alpha')===null&&$calls===$before);
Module::$state['alpha']=true;file_put_contents(cms_package_directory('alpha').'/delivery.php','<?php return "not a callback";');reject(fn()=>cms_delivery_worker_next('alpha'));
file_put_contents(cms_package_directory('alpha').'/delivery.php','<?php return static fn()=>"invalid";');reject(fn()=>cms_delivery_worker_next('alpha'));
unlink(cms_package_directory('alpha').'/delivery.php');reject(fn()=>cms_delivery_worker_next('alpha'));
$assertDiagnostics();
echo "PASS: $n delivery provider discovery, locking, fairness, failure isolation and deadline checks.\n";
