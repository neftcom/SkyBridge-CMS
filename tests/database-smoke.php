<?php
// SPDX-License-Identifier: MIT
// Actual common SQL against disposable schema, either native PDO_SQLITE or
// the existing Python SQLite bridge. Native qualification remains separate.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/diagnostics/database-smoke.php';
require_once dirname(__DIR__).'/system/core/diagnostics/format.php';
if(($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');cms_db_require_version($db);foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$n=0;
function smoke_check(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function smoke_reject(callable $fn): void {try {$fn();}catch(LogicException|InvalidArgumentException $e){smoke_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
$version=(string)$db->query('SELECT sqlite_version()')->fetchColumn();
$sample=static fn()=>cms_rollback_snapshot($db,static fn(PDO $db)=>cms_diag_db_smoke($db,CMS_DB_SCHEMA,$version));
smoke_reject(fn()=>cms_diag_db_smoke($db,CMS_DB_SCHEMA,$version));
smoke_reject(fn()=>cms_rollback_snapshot($db,static fn(PDO $db)=>cms_diag_smoke_sample($db,'unknown')));
$db->exec('PRAGMA query_only=ON');$empty=$sample();$db->exec('PRAGMA query_only=OFF');
smoke_check(cms_diag_smoke_counts($empty)===['ok'=>6,'error'=>0,'unavailable'=>0,'sampled'=>0,'failed'=>0,'skipped'=>0],'empty executed, no inspected rows claimed');
$page=str_repeat('a',32);$typed=str_repeat('b',32);$entry='c-'.str_repeat('c',32);$folder=str_repeat('d',32);$file=str_repeat('e',32);$media=str_repeat('0',32);$sha=hash('sha256','');
cms_transaction($db,static function(PDO $db)use($page,$typed,$entry,$folder,$file,$media,$sha): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Test','en','draft',0,1,1)",[$entry]);
    cms_query($db,"INSERT INTO core_content_documents(subject,body) VALUES(?,'PRIVATE_BODY')",[$entry]);
    cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,document_subject) VALUES(?,'test','Test','Test',1,1,1,0,1,?)",[$page,$page]);
    cms_query($db,"INSERT INTO core_content_documents(subject,body) VALUES(?,'{}')",[$page]);
    cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified) VALUES(?,'typed','','',1,1,1,1,1)",[$typed]);
    cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$typed,$entry]);
    cms_query($db,"INSERT INTO core_navigation_groups(group_id,kind,side,position) VALUES('fixture','links','top',0)");
    cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('fixture',?,'Private name',0)",[$page]);
    for($i=0;$i<40;++$i) cms_query($db,"INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',?,'{}')",[$page,$i]);
    cms_query($db,"INSERT INTO core_workspaces(workspace_id,state,created_at) VALUES(?,'media',1)",[$media]);
    cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,created_at,updated_at) VALUES(?,?,'Secret folder','folder',1,1)",[$media,$folder]);
    cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,?,'Secret file','file',1,1,1)",[$media,$file,$folder]);
    cms_query($db,'INSERT INTO core_file_payloads(sha256,bytes) VALUES(?,0)',[$sha]);
    cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,'text/plain',0,?,1,1)",[$media,$file,$sha]);
    cms_query($db,"INSERT INTO core_scheduled_operations(job_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at) VALUES(?,?,'fixture.read','{}',1,1,1,1)",[str_repeat('1',32),str_repeat('2',32)]);
});
$db->exec('PRAGMA query_only=ON');$healthy=$sample();
smoke_check(cms_diag_smoke_counts($healthy)===['ok'=>6,'error'=>0,'unavailable'=>0,'sampled'=>39,'failed'=>0,'skipped'=>0],'all six sampled reads; placement window capped');
smoke_check(!$db->inTransaction()&&$healthy['checks']['placements']['sampled']===32,'rollback snapshot closed');
$raw=$healthy;$raw['checks']['pages']['payload']='PRIVATE_BODY';$raw['sql']='SECRET_SQL';
$facts=['db_smoke'=>cms_diag_fact('ok',$raw)];$body=cms_diag_ai_messages($facts,'cli')[1]['content'];
smoke_check(!str_contains($body,'PRIVATE_BODY')&&!str_contains($body,'SECRET_SQL')&&!str_contains($body,$page),'only measured counters sent');
smoke_check(cms_diag_smoke_public($raw)===$healthy,'unknown fields removed');
$raw['checks']['pages']['sampled']=33;smoke_check(cms_diag_smoke_public($raw)===null,'sample overflow rejected');
$db->exec('PRAGMA query_only=OFF');
// Do not weaken the native schema to inject a broken JSON syntax.
if(($argv[1]??'')!=='--bridge') {
    $rejected=false;
    try {cms_query($db,"UPDATE core_page_blocks SET config_json='{broken' WHERE position=0");}
    catch(PDOException) {$rejected=true;}
    smoke_check($rejected&&cms_query($db,'SELECT config_json FROM core_page_blocks WHERE position=0')->fetchColumn()==='{}',
        'native schema rejects malformed JSON without modifying the row');
}
// Valid JSON with an invalid configuration shape reaches the diagnostic.
cms_query($db,"UPDATE core_page_blocks SET config_json='42' WHERE position=0");
cms_query($db,'UPDATE core_page_blocks SET config_json=? WHERE position=1',[json_encode(['private'=>str_repeat('z',70000)],JSON_THROW_ON_ERROR)]);
$db->exec('PRAGMA query_only=ON');$bad=$sample();
smoke_check($bad['checks']['placements']['state']==='error'&&$bad['checks']['placements']['failed']===1&&$bad['checks']['placements']['skipped']===1,'invalid configuration shape and oversized JSON distinguished');
smoke_check(cms_diag_smoke_status($bad)==='error'&&in_array('review-db-functional',cms_diag_db_actions(['db_smoke'=>cms_diag_fact('error',$bad)]),true),'repair advice, not corruption claim');
smoke_check(!in_array('stage-recovery',cms_diag_db_actions(['db_smoke'=>cms_diag_fact('error',$bad)]),true),'logical sample does not prove physical corruption');
smoke_check(cms_diag_issue_signature($facts)!==cms_diag_issue_signature(['db_smoke'=>cms_diag_fact('error',$bad)]),'changed sample issues reanalyzed');
$previous=$healthy;$current=$healthy;
foreach(cms_diag_smoke_keys() as $key) {$previous['checks'][$key]['elapsed_us']=40000;$current['checks'][$key]['elapsed_us']=100000;}
$trend=cms_diag_smoke_trend($current,$previous,1000,900);
smoke_check(count($trend['checks'])===6&&$trend['checks']['pages']['slower'],'comparable slowdown review');
smoke_check(cms_diag_smoke_trend_public($trend)===$trend,'typed trend');
smoke_check(in_array('review-db-performance',cms_diag_db_actions(['db_smoke_trend'=>cms_diag_fact('warning',$trend)]),true),'performance advice');
$current['checks']['pages']['elapsed_us']=80000;
smoke_check(!cms_diag_smoke_trend($current,$previous,1000,900)['checks']['pages']['slower'],'absolute threshold');
$current['checks']['pages']['sampled']=1;
smoke_check(!isset(cms_diag_smoke_trend($current,$previous,1000,900)['checks']['pages']),'changed sample count excluded');
foreach(['schema'=>$healthy['schema']+1,'build'=>$healthy['build']===20261207106?20261207107:20261207106,
    'engine_version'=>$healthy['engine_version']==='3.1.1'?'3.1.2':'3.1.1'] as $k=>$v) {
    smoke_check(cms_diag_smoke_trend(array_replace($current,[$k=>$v]),$previous,1000,900)===null,'incomparable identity');
}
smoke_check(cms_diag_smoke_trend($current,$previous,1000,1000)===null&&cms_diag_smoke_trend($current,$previous,700000,900)===null,'clock and stale history');
smoke_check(cms_diag_smoke_trend($empty,$empty,1000,900)===null,'empty sample not performance evidence');
$db->exec('PRAGMA query_only=OFF');cms_query($db,"UPDATE core_page_blocks SET config_json='{}' WHERE position=0");
$db->exec('PRAGMA query_only=ON');$partial=$sample();
smoke_check(cms_diag_smoke_status($partial)==='unavailable'&&$partial['checks']['placements']['skipped']===1,'oversized sample alone not healthy');
$db->exec('PRAGMA query_only=OFF');cms_query($db,"UPDATE core_page_blocks SET config_json='{}' WHERE position=1");
$db->exec('DROP TABLE core_navigation_links');$db->exec('PRAGMA query_only=ON');$failed=$sample();
smoke_check($failed['checks']['pages']['state']==='ok'&&$failed['checks']['navigation']['state']==='unavailable'&&$failed['checks']['scheduler']['state']==='unavailable','stop after SQL failure; no later success');
smoke_check(!$db->inTransaction(),'failed query closes snapshot');
echo "PASS: $n bounded database sample, timing comparison and AI redaction checks.\n";
