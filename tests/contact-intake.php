<?php
// Exercise the real core router and shipped provider adapter with isolated
// transaction, transport and owned queue fixtures. No network or live data.
if(PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-intake-'.bin2hex(random_bytes(12));
mkdir($root.'/system/core',0700,true);mkdir($root.'/system/messaging',0700,true);mkdir($root.'/modules/receiver',0700,true);
register_shutdown_function(static function() use($root){
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
copy($source.'/system/core/contact-intake.php',$root.'/system/core/contact-intake.php');
copy($source.'/system/core/module-api.php',$root.'/system/core/module-api.php');
copy($source.'/modules/contact-inbox/intake.php',$root.'/modules/receiver/intake.php');
copy($source.'/modules/contact-inbox/public.php',$root.'/modules/receiver/public.php');
copy($source.'/modules/contact-inbox/recipient-policy.php',$root.'/modules/receiver/recipient-policy.php');
foreach(['system/core/module-catalog.php','system/core/operation-events.php','system/storage-atomic.php','system/messaging/service.php','system/site-templates.php'] as $file) file_put_contents($root.'/'.$file,'<?php');
file_put_contents($root.'/modules/receiver/delivery.php',"<?php require_once __DIR__.'/public.php';");
class Module {public static array $state=[];public static function enabled($id): bool {return self::$state[$id]??false;}}
class IntakeDb extends PDO {public bool $active=false;public function __construct() {}public function inTransaction(): bool {return $this->active;}}
function cms_db(): PDO {return $GLOBALS['db'];}
function cms_module_id_valid($id): bool {return is_string($id)&&preg_match('/^[a-z][a-z0-9-]*$/D',$id)===1;}
function cms_module_discovery(): array {return ['packages'=>$GLOBALS['packages']];}
function cms_module_package(string $id): array {return $GLOBALS['packages'][$id]??throw new InvalidArgumentException('Package missing.');}
function cms_package_directory(string $id): string {return $GLOBALS['root'].'/modules/'.$id;}
function sps_data_path(string $key): string {return $GLOBALS['root'].'/'.$key;}
function sps_storage_lock(...$args) {return tmpfile();}
function sps_module_data(string $id): string {return '/fixture/'.$id;}
function sps_storage_json_read($file,$default=[]): array {return $GLOBALS['settings'];}
function cms_messaging_public_url(string $service,$url): string {return is_string($url)&&str_starts_with($url,$service==='telegram'?'https://t.me/':'https://max.ru/')?$url:'';}
function sps_contact_settings(): array {return $GLOBALS['settings'];}
function sps_contact_record($body,$reply,$settings,$email): array {return compact('body','reply','settings');}
function cms_intake_reserve_inside(PDO $db,string $id): void {
    if(!$db->inTransaction()) throw new LogicException('Not in transaction');
    if(isset($GLOBALS['accepted'][$id])) throw new DomainException('Intake already accepted');
    $GLOBALS['accepted'][$id]=true;
}
function cms_contact_enqueue_inside(PDO $db,string $id,array $record): void {
    if (!$db->inTransaction()) throw new LogicException('Not in transaction');
    if (isset($GLOBALS['queue'][$id])) throw new DomainException('Already queued');
    $GLOBALS['queue'][$id]=$record;
}
function sps_contact_process(string $id,string $email): bool {
    if (cms_db()->inTransaction()||!isset($GLOBALS['queue'][$id])) throw new LogicException('Invalid dispatch');
    ++$GLOBALS['sends'];return $GLOBALS['delivered'];
}
function cms_transaction(PDO $db,callable $fn): mixed {
    if ($db->active) throw new LogicException('Nested transaction');
    $old=$GLOBALS['queue'];$accepted=$GLOBALS['accepted'];$db->active=true;
    try {return $fn($db);}catch(Throwable $e){$GLOBALS['queue']=$old;$GLOBALS['accepted']=$accepted;throw $e;}finally{$db->active=false;}
}
require $root.'/system/core/module-api.php';
require $root.'/system/core/contact-intake.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
$db=new IntakeDb();$packages=['receiver'=>['intake_provider'=>1]];$queue=[];$accepted=[];$sends=0;$delivered=true;
$settings=['mail'=>['enabled'=>true,'to'=>'owner@example.test'],'telegram'=>['enabled'=>true,'to'=>'7','public_url'=>'https://t.me/receiver'],'max'=>['enabled'=>false]];
$a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);
ck(cms_intake_routes()===[]&&cms_intake_submit($a,'Body')==='unavailable'&&!$queue&&!$sends,'disabled receiver');
Module::$state=['receiver'=>true];$routes=cms_intake_routes();
ck(array_keys($routes)===['mail','telegram']&&$routes['telegram']['url']==='https://t.me/receiver','channel projection');
ck(!str_contains(json_encode($routes),'owner@example.test')&&!isset($routes['telegram']['to']),'no private target in route');
ck(cms_intake_private_targets('telegram')===['7']&&cms_intake_private_targets('max')===[],'core credential guard');
reject(fn()=>cms_intake_enqueue_inside($db,$a,'Body','','mail'));
reject(fn()=>cms_transaction($db,fn($db)=>cms_intake_enqueue_inside($db,$a,'Body','','mail','another')));
ck(!$queue&&!$sends,'changed receiver does not enqueue');
ck(cms_intake_submit($a,'Body','reply','mail')==='delivered'&&$sends===1&&array_keys($queue[$a]['settings'])===['mail'],'enqueue before delivery, exact channel');
ck(cms_intake_submit($a,'Duplicate','reply','mail')==='unavailable'&&$sends===1&&$queue[$a]['body']==='Body','duplicate does not overwrite or resend');
unset($queue[$a]);
ck(cms_intake_submit($a,'Replay after queue removal','reply','telegram')==='unavailable'&&$sends===1&&!isset($queue[$a]),'core identity survives provider queue removal and channel change');
$delivered=false;
ck(cms_intake_submit($b,'Pending','','telegram')==='queued'&&$sends===2&&isset($queue[$b]),'unconfirmed send preserves queue');
$receipt=cms_transaction($db,fn($db)=>cms_intake_enqueue_inside($db,$c,'Form','','mail','receiver'));
ck($receipt===['provider'=>'receiver','id'=>$c]&&$sends===2,'shared form transaction, no transport');
reject(fn()=>cms_transaction($db,fn()=>cms_intake_dispatch($receipt)));
Module::$state=[];reject(fn()=>cms_intake_dispatch($receipt));ck($sends===2&&isset($queue[$c]),'revocation before dispatch preserves record');
Module::$state=['receiver'=>true];rename($root.'/modules/receiver/intake.php',$root.'/modules/receiver/absent.php');
reject(fn()=>cms_intake_dispatch($receipt));ck($sends===2,'physical absence checked after provider load');
rename($root.'/modules/receiver/absent.php',$root.'/modules/receiver/intake.php');
mkdir($root.'/modules/other');file_put_contents($root.'/modules/other/intake.php',<<<'CODE'
<?php return ['channels'=>static fn()=>['telegram'=>['label'=>'Other','url'=>'']], 'enqueue'=>static fn()=>null,'dispatch'=>static fn()=>false,'private_target'=>static fn()=>null];
CODE);
$packages['other']=['intake_provider'=>1];Module::$state['other']=true;
reject(fn()=>cms_intake_routes());ck(cms_intake_submit(str_repeat('d',32),'Conflict')==='unavailable'&&$sends===2,'ambiguous receiver never broadcasts');
Module::$state['other']=false;ck(cms_intake_dispatch($receipt)===false&&$sends===3,'existing receipt uses exact receiver');
ck(!$db->active,'no leaked transaction');
echo "PASS: $n core intake routing and owned adapter checks (transaction/transport fixtures).\n";
