<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
$root=sys_get_temp_dir().'/cms-emergency-'.bin2hex(random_bytes(12));
define('DR',$root);mkdir(DR.'/data',0700,true);
require_once dirname(__DIR__).'/system/core/diagnostics/database-probe.php';
require_once dirname(__DIR__).'/system/core/db-update.php';
require_once dirname(__DIR__).'/system/database/postgresql/health.php';
$n=0;
function emergency_check(bool $v,string $why): void {global $n;if(!$v) throw new LogicException($why);++$n;}
function emergency_reject(callable $fn): void {try {$fn();}catch(RuntimeException|LogicException){emergency_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
try {
    $r=cms_diag_db_emergency();emergency_check($r['status']==='ATTENTION'&&$r['facts']['db_probe_state']['value']==='invalid-layout','invalid layout classified');
    emergency_check(!is_dir(DR.'/data/private'),'no initialization');
    file_put_contents(DR.'/data/layout.json','{"schema":"sps.storage","version":2}');
    $r=cms_diag_db_emergency();emergency_check($r['facts']['db_probe_state']['value']==='missing','missing DB distinguished');
    emergency_check(!$r['ai_called']&&!$r['backup_verified']&&!$r['site_qualified']&&!is_dir(DR.'/data/private'),'no network, backup or new DB');
    mkdir(DR.'/data/private/core',0700,true);$db=cms_db_path();
    file_put_contents($db,'SAMPLE_SECRET');chmod($db,0644);
    $r=cms_diag_db_emergency();emergency_check($r['facts']['db_probe_state']['value']==='unprotected'&&in_array('restrict-db-access',$r['actions'],true),'permissions before connection');
    emergency_check((fileperms($db)&0777)===0644,'does not change live permissions');
    chmod($db,0600);clearstatcache(true,$db);$hash=hash_file('sha256',$db);
    $r=cms_diag_db_emergency();
    if(!cms_database_adapter('sqlite')->available()) emergency_check($r['facts']['db_probe_state']['value']==='driver-unavailable','missing driver not corruption');
    else emergency_check(in_array($r['facts']['db_probe_state']['value'],['corrupt','runtime-unsupported','unknown'],true),'native invalid bytes cannot be healthy');
    emergency_check(hash_file('sha256',$db)===$hash&&!str_contains(json_encode($r),'SAMPLE_SECRET'),'database bytes untouched, no raw error text');
    unlink($db);symlink(DR.'/data/layout.json',$db);
    $r=cms_diag_db_emergency();emergency_check($r['facts']['db_probe_state']['value']==='invalid-location','symlink rejected');unlink($db);
    foreach(['busy','locked','io','capacity','corrupt','runtime-unsupported','driver-unavailable'] as $state) {
        $facts=cms_diag_db_probe_empty();cms_diag_db_probe_result($facts,$state);
        if($state==='corrupt') $facts['db_full_check']=cms_diag_fact('error',false);
        $actions=cms_diag_db_actions($facts);
        emergency_check(in_array('stage-recovery',$actions,true)===($state==='corrupt'),'only definite failure recommends staged recovery');
        if(in_array($state,['busy','locked'],true)) emergency_check(in_array('review-db-contention',$actions,true),'lock not damage');
        $body=json_decode(cms_diag_ai_messages($facts,'cli')[1]['content'],true);
        emergency_check($body['facts']['db_probe_state']['value']===$state,'AI sees typed state');
    }
    $a=['db_probe_state'=>cms_diag_fact('warning','busy')];$b=['db_probe_state'=>cms_diag_fact('warning','locked')];
    emergency_check(cms_diag_issue_signature($a)!==cms_diag_issue_signature($b),'state change triggers AI review');
    $a['db_probe_state']['value']='SAMPLE_SECRET';$a['db_probe_ms']=cms_diag_fact('ok',-1);
    emergency_check(!str_contains(cms_diag_ai_messages($a,'cli')[1]['content'],'SAMPLE_SECRET'),'unknown state redacted');
    emergency_check(json_decode(cms_diag_ai_messages($a,'cli')[1]['content'],true)['facts']['db_probe_ms']['value']===null,'negative duration redacted');
    // Checkpoint byte validation does not require PDO and must reject every
    // unmanifested sidecar, wrong hash, permissions and linked source.
    $file=DR.'/data/private/core/checkpoint.sqlite3';file_put_contents($file,'fixture bytes');chmod($file,0600);
    $meta=['bytes'=>13,'sha256'=>hash('sha256','fixture bytes'),'schema'=>CMS_DB_SCHEMA];
    $sink=fopen('php://temp','w+b');cms_db_checkpoint_bytes($file,$meta,$sink);rewind($sink);
    emergency_check(stream_get_contents($sink)==='fixture bytes','copy verified exact bytes');fclose($sink);
    foreach(['-wal','-shm','-journal'] as $suffix) {
        file_put_contents($file.$suffix,'unexpected');emergency_reject(fn()=>cms_db_checkpoint_bytes($file,$meta));unlink($file.$suffix);
    }
    symlink($file,$file.'-wal');emergency_reject(fn()=>cms_db_checkpoint_bytes($file,$meta));unlink($file.'-wal');
    emergency_reject(fn()=>cms_db_checkpoint_bytes($file,array_replace($meta,['bytes'=>12])));
    emergency_reject(fn()=>cms_db_checkpoint_bytes($file,array_replace($meta,['sha256'=>str_repeat('0',64)])));
    chmod($file,0644);emergency_reject(fn()=>cms_db_checkpoint_bytes($file,$meta));chmod($file,0600);unlink($file);
    symlink(DR.'/data/layout.json',$file);emergency_reject(fn()=>cms_db_checkpoint_bytes($file,$meta));unlink($file);
    $stats=['connections'=>1,'commits'=>'10','rollbacks'=>2,'deadlocks'=>0,'blocks_read'=>4,'blocks_hit'=>5,'temp_bytes'=>0,'stats_reset_us'=>100];
    emergency_check(cms_pg_health_counters($stats+['query'=>'SAMPLE_SECRET'])===array_replace($stats,['commits'=>10]),'PG aggregate whitelist');
    $new=array_replace($stats,['commits'=>14,'deadlocks'=>1,'connections'=>4]);
    emergency_check(cms_pg_health_delta($stats,$new)===['commits'=>4,'rollbacks'=>0,'deadlocks'=>1,'blocks_read'=>0,'blocks_hit'=>0,'temp_bytes'=>0],'PG counter differences not gauges');
    foreach([['stats_reset_us'=>101],['stats_reset_us'=>null],['commits'=>9],['temp_bytes'=>'invalid'],['rollbacks'=>-1]] as $change)
        emergency_check(cms_pg_health_delta($stats,array_replace($new,$change))===null,'reset, decreasing or invalid counters refuse delta');
    emergency_check(cms_pg_health_counters(['commits'=>'999999999999999999999999'])['commits']===null,'overflow rejected');
    require_once dirname(__DIR__).'/system/core/db-rehearsal.php';
    emergency_reject(fn()=>cms_db_rehearsal_report('../live','checkpoint'));
    emergency_reject(fn()=>cms_db_rehearse('live','invalid'));
    emergency_reject(fn()=>cms_db_rehearse('checkpoint','../invalid'));
    emergency_check(!is_dir(DR.'/data/temp'),'invalid rehearsal does not create staging');
    echo "PASS: $n emergency, checkpoint byte guards and PostgreSQL aggregate policy checks.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());rmdir($root);
}
