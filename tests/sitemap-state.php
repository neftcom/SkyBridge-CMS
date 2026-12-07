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
// The same owned connections, queue, receipts and observations now cover IndexNow.
$indexScope=mod_sitemap__scope('indexnow',$o);
$settings=['revision'=>0,'property'=>$o.'/','enabled'=>1,'monitor_minutes'=>0,'submit_minutes'=>5];
$tx(static fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$settings));
$connection=mod_sitemap__connection($db,$indexScope);$key=cms_private_connection_read($db,'sitemap',$indexScope)['key'];
smq_check(preg_match('/^[a-f0-9]{32}$/D',$key)===1,'generated verification key');
smq_check($tx(fn(PDO $db)=>mod_sitemap__indexnow_key_response($db,$o,$key))===['status'=>200,'body'=>$key],'exact verification key');
smq_check($tx(fn(PDO $db)=>mod_sitemap__indexnow_key_response($db,$o,str_repeat('0',32)))===['status'=>404,'body'=>''],'wrong key denied');
smq_check($tx(fn(PDO $db)=>mod_sitemap__indexnow_key_response($db,'https://other.example.test',$key))===['status'=>404,'body'=>''],'foreign origin denied');
$rows=static fn(array $pages)=>array_map(static fn($r)=>['url'=>$o.'/'.$r[0],'title'=>$r[0],'modified'=>$r[1],'child'=>false],$pages);
$scan=static fn(array $r)=>$tx(fn(PDO $db)=>mod_sitemap__indexnow_scan($db,mod_sitemap__connection($db,$indexScope),time(),$r));
smq_check($scan($rows([['a',1],['b',1]]))===0,'first scan is baseline');
smq_check($scan($rows([['a',2],['c',1]]))===3,'added modified removed queued');
smq_check($scan($rows([['a',2],['c',1]]))===0,'unchanged catalogue not repeated');
$pending=cms_query($db,"SELECT target_url,source FROM mod_sitemap__attempts WHERE scope=? AND state='queued' ORDER BY target_url",[$indexScope])->fetchAll();
smq_check(array_column($pending,'target_url')===[$o.'/a',$o.'/b',$o.'/c']&&array_unique(array_column($pending,'source'))===['automatic'],'three canonical notifications');
$notify=static fn(string $url,string $requestKey)=>$tx(fn(PDO $db)=>mod_sitemap__enqueue($db,$o,['indexnow'],'notify',$requestKey,$url));
smq_check($notify($o.'/a',str_repeat('1',32))===0,'same pending address coalesces');
// An automatic removal has left its public-provenance receipt even though
// the current checkpoint no longer contains b.
smq_check(!cms_query($db,'SELECT 1 FROM mod_sitemap__indexnow_catalog WHERE scope=? AND url=?',[$indexScope,$o.'/b'])->fetchColumn(),'removed address absent from current checkpoint');
smq_check($notify($o.'/b',str_repeat('2',32))===0,'previously public deletion allowed and coalesced');
$tx(fn(PDO $db)=>cms_query($db,'INSERT INTO mod_sitemap__indexnow_catalog(scope,url,fingerprint) VALUES(?,?,?)',[$indexScope,$o.'/removed',str_repeat('b',64)]));
smq_check($notify($o.'/removed',str_repeat('6',32))===1,'explicit notification of a recorded public address accepted');
smq_reject(fn()=>$notify('https://other.example.test/secret',str_repeat('3',32)));
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_sitemap__enqueue($db,$o,['indexnow'],'monitor',str_repeat('4',32))));
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_sitemap__enqueue($db,$o,['bing'],'notify',str_repeat('5',32),$o.'/a')));
$r=$tx(static fn(PDO $db)=>mod_sitemap__reserve($db,time()));$a=$r['attempt'];$id=$a['attempt_id'];
smq_check($a['action']==='notify'&&$r['connection']['provider']==='indexnow','same worker reserves notification');
$calls=0;
cms_external_run_reserved($db,'sitemap.search-engine',$indexScope,$id,null,static function(){},static fn()=>['key'=>$key],
    static function(array $input)use($db,$o,$a,&$calls): array {
        smq_check(!$db->inTransaction(),'notification transport outside transaction');
        return mod_sitemap__execute('indexnow',$o,'',$input,'notify',static function($url,$method,$headers,$body)use(&$calls){++$calls;return ['ok'=>true,'http'=>202];},$a['target_url']);
    },static function(array $result)use($db,$indexScope,$id): void {
        mod_sitemap__complete_inside($db,$id,$result,time());cms_external_receipt_inside($db,'sitemap.search-engine',$indexScope,$id,null,'completed',time());
    });
smq_check($calls===1&&mod_sitemap__indexnow_counts($db,$o)['accepted']===1,'notification accepted not indexing');
$observed=$tx(fn(PDO $db)=>mod_sitemap__observations($db,$o,1,100));
smq_check(!str_contains(json_encode($observed),$key)&&count(array_filter($observed['items'],fn($r)=>$r['provider']==='indexnow'))===4,'one diagnostic projection excludes key');
smq_check($tx(fn(PDO $db)=>mod_sitemap__clear_notifications($db,$o))===1,'clear hides only completed notifications');
smq_check(mod_sitemap__history($db,$o,1,100,'notify')['total']===3&&$tx(fn(PDO $db)=>mod_sitemap__observations($db,$o,1,100))['total']===$observed['total'],'history hidden but receipt observations retained');
$next=$settings;$next['revision']=1;$next['remove']=1;
$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next));
smq_check($tx(fn(PDO $db)=>mod_sitemap__indexnow_key_response($db,$o,$key))===['status'=>404,'body'=>''],'revocation disables key and queue');
smq_check($tx(fn(PDO $db)=>mod_sitemap__reserve($db,time()))===null,'no pending deliveries after revocation');
smq_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'unified schema integrity');
// Changing the schedule must retain pending IndexNow work and its exact IDs.
$next=$settings;$next['revision']=2;$next['remove']=0;
$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next));
$scan($rows([['a',1],['b',1]]));$scan($rows([['a',2],['c',1]]));
$before=mod_sitemap__connection($db,$indexScope);$pendingSql="SELECT attempt_id,request_key,target_url,connection_revision FROM mod_sitemap__attempts WHERE scope=? AND state='queued' ORDER BY sequence";
$pending=cms_query($db,$pendingSql,[$indexScope])->fetchAll();
smq_check(count($pending)===3,'three pending before schedule edit');
$next['revision']=3;
$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next));
smq_check(mod_sitemap__connection($db,$indexScope)===$before&&cms_query($db,$pendingSql,[$indexScope])->fetchAll()===$pending,'no-op save retains exact queue and schedule');
$next['submit_minutes']=10;
$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next));
$after=mod_sitemap__connection($db,$indexScope);
smq_check((int)$after['revision']===4&&(int)$after['submit_seconds']===600&&$after['attempted_hash']===$before['attempted_hash'],'schedule-only change retains catalogue checkpoint');
$rebased=cms_query($db,$pendingSql,[$indexScope])->fetchAll();
smq_check($rebased===array_map(static fn($r)=>array_replace($r,['connection_revision'=>4]),$pending),'same queued attempts on new schedule revision');
smq_check($scan($rows([['a',2],['c',1]]))===0,'no duplicate notifications after schedule change');
$r=$tx(fn(PDO $db)=>mod_sitemap__reserve($db,time()));$id=$r['attempt']['attempt_id'];
$next['revision']=4;$next['submit_minutes']=15;
smq_reject(fn()=>$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next)));
smq_check(mod_sitemap__connection($db,$indexScope)['revision']===4&&cms_external_attempt_phase($db,'sitemap.search-engine',$indexScope,$id)==='started','running reservation not invalidated by schedule edit');
$tx(fn(PDO $db)=>mod_sitemap__reserve($db,time()));
$next['remove']=1;
$tx(fn(PDO $db)=>mod_sitemap__save($db,$o,'indexnow',$next));
smq_check(!cms_query($db,$pendingSql,[$indexScope])->fetchAll()&&!cms_private_connection_read($db,'sitemap',$indexScope),'actual revocation still cancels queued work');
smq_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'schema integrity after settings changes');
echo "PASS: $n sitemap state, receipt, cancellation and observation checks.\n";
