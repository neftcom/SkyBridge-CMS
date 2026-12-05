<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
putenv('SPS_SITE_URL=https://example.test');
require_once DR.'/modules/sitemap/worker.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$n=0;
function smq_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function smq_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|PDOException $e){smq_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
$o='https://example.test';$scope=mod_sitemap__scope('bing',$o);$now=time();
$tx=static fn(callable $f)=>cms_transaction($db,$f);
$tx(static fn(PDO $db)=>cms_module_prepare_inside($db,'sitemap'));
smq_check(cms_module_installed($db,'sitemap')['storage']==='sql','owned schema installed');
$settings=['revision'=>0,'property'=>$o.'/','enabled'=>1,'monitor_minutes'=>0,'submit_minutes'=>0,'api_key'=>'fixture-secret'];
$tx(static fn(PDO $db)=>mod_sitemap__save($db,$o,'bing',$settings));
$c=mod_sitemap__connection($db,$scope);
smq_check($c['revision']===1&&$c['enabled']===1,'new connection');
smq_check(cms_private_connection_read($db,'sitemap',$scope)===['api_key'=>'fixture-secret'],'actual private store');
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'bing',$settings)));
$queue=static fn(string $action,string $key)=>$tx(static fn(PDO $db)=>mod_sitemap__enqueue($db,$o,['bing'],$action,$key));
$k=str_repeat('a',32);
smq_check($queue('monitor',$k)===1,'enqueue');
smq_check($queue('monitor',$k)===0&&$queue('monitor',str_repeat('b',32))===0,'coalesce replay and pending');
$obs=$tx(static fn(PDO $db)=>mod_sitemap__observations($db,$o,1,1));
smq_check($obs['total']===1&&$obs['items'][0]['observation']===null&&!str_contains(json_encode($obs),'fixture-secret'),'closed projection without credentials');
$id=$obs['items'][0]['attempt_id'];
$tx(static fn(PDO $db)=>mod_sitemap__cancel($db,$o,$id));
smq_check($queue('monitor',$k)===0,'cancelled request key cannot replay');
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_sitemap__cancel($db,$o,$id)));
smq_check($queue('monitor',str_repeat('c',32))===1,'new attempt');
$r=$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));$a=$r['attempt'];$id=$a['attempt_id'];
smq_check(cms_external_attempt_phase($db,'sitemap.search-engine',$scope,$id)==='started','durable reservation');
$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));
smq_check(cms_external_attempt_phase($db,'sitemap.search-engine',$scope,$id)==='expired','recover unclaimed reservation');
smq_check($queue('monitor',str_repeat('d',32))===1,'new attempt after expiry');
$r=$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));$id=$r['attempt']['attempt_id'];
$tx(static fn(PDO $db)=>cms_core_external_claim_inside($db,cms_external_receipt_subject('sitemap.search-engine',$scope,$id),null,time()));
$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));
smq_check(cms_external_attempt_phase($db,'sitemap.search-engine',$scope,$id)==='abandoned','claimed interruption is not replayed');
$obs=$tx(static fn(PDO $db)=>mod_sitemap__observations($db,$o,1,30));
$by=array_column($obs['items'],null,'attempt_id');
smq_check($by[$id]['observation']==='unknown','ambiguous effect stays unknown');
smq_check($queue('monitor',str_repeat('e',32))===1,'new explicit request');
$tx(static fn(PDO $db)=>cms_query($db,'UPDATE mod_sitemap__connections SET blocked_until=? WHERE scope=?',[$now+3600,$scope]));
smq_check($tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()))===null,'quota blocks manual queue too');
$tx(static fn(PDO $db)=>cms_query($db,'UPDATE mod_sitemap__connections SET blocked_until=0 WHERE scope=?',[$scope]));
$r=$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));$id=$r['attempt']['attempt_id'];$calls=0;
cms_external_run_reserved($db,'sitemap.search-engine',$scope,$id,null,static function(){},static fn()=>['fixture'=>true],
    static function(array $input) use($db,&$calls): array {smq_check(!$db->inTransaction(),'transport outside transaction');++$calls;return mod_sitemap__result('observed',200,['discovered'=>12]);},
    static function(array $result)use($db,$scope,$id): void {mod_sitemap__complete_inside($db,$id,$result,time());cms_external_receipt_inside($db,'sitemap.search-engine',$scope,$id,null,'completed',time());});
smq_check($calls===1&&cms_external_attempt_phase($db,'sitemap.search-engine',$scope,$id)==='completed','successful receipt');
$view=mod_sitemap__connections_view($db,$o);
smq_check($view['bing']['monitor']['discovered']===12&&$view['bing']['configured']&&$view['bing']['pending']===0,'current monitor summary');
smq_check($queue('monitor',str_repeat('f',32))===1,'pending before revocation');
$next=$settings;$next['revision']=1;$next['api_key']='';$next['remove']=1;
$tx(static fn(PDO $db)=>mod_sitemap__save($db,$o,'bing',$next));
smq_check(!cms_private_connection_read($db,'sitemap',$scope)&&mod_sitemap__connection($db,$scope)['enabled']===0,'credential revocation');
smq_check($tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()))===null,'revoked queue not executed');
$obs=$tx(static fn(PDO $db)=>mod_sitemap__observations($db,$o,999,2));
smq_check($obs['number']===$obs['pages']&&$obs['total']===5,'paginated retained history');
smq_check(!array_filter($obs['items'],static fn($r)=>$r['current_connection']),'old revision marked');
smq_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'schema integrity');
// Optional IndexNow adapter reads its own existing records with no
// request, cross-module table access or exposure of the verification key.
require_once DR.'/modules/indexnow/observations.php';
$tx(static fn(PDO $db)=>cms_module_prepare_inside($db,'indexnow'));
$address=cms_store_address(sps_data_path('modules/indexnow/listHistory.dat'));
$sample=[['url'=>$o.'/one','status'=>'ok','time'=>100],['url'=>$o.'/two','status'=>'error','time'=>120],['url'=>'https://other.example.test/other','status'=>'ok','time'=>999]];
$tx(static fn(PDO $db)=>cms_store_write_inside($db,$address,json_encode($sample,JSON_THROW_ON_ERROR)));
$indexnow=$tx(static fn(PDO $db)=>mod_indexnow__observations($db,$o));
smq_check($indexnow===['origin'=>$o,'total'=>2,'accepted'=>1,'rejected'=>1,'latest_at'=>120],'IndexNow observations scoped by origin');
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_indexnow__observations($db,'https://other.example.test')));
echo "PASS: $n sitemap state, receipt, cancellation and observation checks.\n";
