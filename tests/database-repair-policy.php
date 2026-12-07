<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/diagnostics/format.php';
require_once dirname(__DIR__).'/system/core/db-repair.php';
$n=0;
function repair_check(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function repair_reject(callable $fn): void {try {$fn();}catch(RuntimeException|LogicException $e){repair_check(true,'refused');return;}throw new LogicException('Expected refusal.');}
$s=cms_diag_settings_format([]);
repair_check(!cms_diag_db_full_due($s,null,100),'disabled monitor');
$s['enabled']=true;$s['db_full_interval']=10;
repair_check(cms_diag_db_full_due($s,null,100)&&!cms_diag_db_full_due($s,100,699)&&cms_diag_db_full_due($s,100,700),'separate full-check schedule');
repair_check(cms_diag_db_full_due($s,101,100),'backward clock');
$s['db_full_interval']=0;repair_check(!cms_diag_db_full_due($s,null,100),'schedule disabled');
foreach([-1,'10',PHP_INT_MAX] as $v) repair_reject(fn()=>cms_diag_settings_format(['db_full_interval'=>$v]));
$m=['installed'=>4,'current'=>2,'pending'=>1,'detached'=>0,'invalid'=>1,'unavailable'=>0];
repair_check(cms_diag_db_module_counts($m+['secret'=>'private'])===$m,'typed module counts');
repair_check(cms_diag_db_module_counts(array_replace($m,['installed'=>3]))===null,'inconsistent totals');
$syntax=['total'=>3,'checked'=>2,'failed'=>['secret-path.php'],'unavailable'=>['private.php']];
$f=['php_syntax'=>cms_diag_fact('error',$syntax),'db_module_schema'=>cms_diag_fact('error',$m+['credential'=>'secret']),
    'db_full_check'=>cms_diag_fact('error',false),'db_private_mode'=>cms_diag_fact('ok',true),
    'backup_integrity'=>cms_diag_fact('unavailable'),'db_version'=>cms_diag_fact('warning',67)];
$actions=cms_diag_db_actions($f);
repair_check($actions===['isolate-writes','verify-backup','stage-recovery','inspect-schema','review-offline-update'],'corruption routes to isolation and staged recovery');
$payload=cms_diag_ai_messages($f,'cli')[1]['content'];$body=json_decode($payload,true,32,JSON_THROW_ON_ERROR);
repair_check(!str_contains($payload,'secret')&&!str_contains($payload,'private.php'),'no names, raw SQL or credentials');
repair_check($body['facts']['php_syntax']['value']===['total'=>3,'checked'=>2,'failed'=>1,'unavailable'=>1],'parser counts only');
repair_check($body['facts']['db_module_schema']['value']===$m&&$body['database_review_actions']===$actions,'shared measured repair advice');
$f2=$f;$f2['php_syntax']['value']['failed']=['another-private.php'];
repair_check(cms_diag_issue_signature($f)===cms_diag_issue_signature($f2),'do not resend when only private names change');
$f2['php_syntax']['value']['failed']=[];
repair_check(cms_diag_issue_signature($f)!==cms_diag_issue_signature($f2),'changed test count triggers analysis');
repair_check(cms_diag_db_actions([])===['full-check','verify-backup'],'missing evidence is not healthy');
$healthy=array_fill_keys(['db_full_check','db_foreign_keys','db_schema','db_private_mode','backup_integrity'],cms_diag_fact('ok',true));
$healthy+=['db_version'=>cms_diag_fact('ok',69),'db_module_schema'=>cms_diag_fact('ok',array_replace($m,['current'=>4,'pending'=>0,'invalid'=>0])),'disk_free_percent'=>cms_diag_fact('ok',50),'db_optimization'=>cms_diag_fact('error')];
repair_check(cms_diag_db_actions($healthy)===['review-optimization'],'healthy database can review optimization');
$healthy['backup_integrity']=cms_diag_fact('warning',false);
repair_check(cms_diag_db_actions($healthy)===['verify-backup'],'no optimization advice without verified backup');
$index=['suite'=>1,'checked'=>8,'current'=>5,'missing'=>1,'stale'=>1,'mismatch'=>1,'fallback'=>0,'more'=>true];
$rawIndex=$index+['next_after'=>'PRIVATE_CURSOR','title'=>'PRIVATE_TITLE','postings'=>['PRIVATE_GRAM']];
repair_check(cms_diag_title_index_counts($rawIndex)===$index,'title-index aggregate strips source material and cursor');
repair_check(cms_diag_title_index_counts(array_replace($index,['checked'=>7]))===null,'reject inconsistent index partition');
repair_check(cms_diag_title_index_counts(array_replace($index,['checked'=>129,'current'=>126]))===null,'reject over-budget index observation');
$observation=['db_title_index'=>cms_diag_fact('warning',$rawIndex)];
$body=json_decode(cms_diag_ai_messages($observation,'cli')[1]['content'],true,32,JSON_THROW_ON_ERROR);
repair_check($body['facts']['db_title_index']['value']===$index&&in_array('review-db-functional',$body['database_review_actions'],true),'index review only');
repair_check(!str_contains(json_encode($body,JSON_THROW_ON_ERROR),'PRIVATE_'),'no index source bytes or cursor in model input');
$other=$observation;$other['db_title_index']['value']['next_after']='OTHER_PRIVATE_CURSOR';
repair_check(cms_diag_issue_signature($other)===cms_diag_issue_signature($observation),'cursor changes do not resend diagnostics');
$other['db_title_index']['value']['current']=4;$other['db_title_index']['value']['missing']=2;
repair_check(cms_diag_issue_signature($other)!==cms_diag_issue_signature($observation),'changed aggregate triggers analysis');
$dir=sys_get_temp_dir().'/cms-repair-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
    $target=cms_db_repair_target('text-library','search-reindex',7,3);
    repair_check($target===['module'=>'text-library','action'=>'search-reindex','id'=>7,'revision'=>3],'typed repair target');
    repair_check(cms_db_repair_catalog()===['text-library'=>['search-reindex'=>[
        'target'=>'published-edition','backend'=>'sqlite','checkpoint'=>true
    ]]],'only reviewed executable repair is advertised');
    foreach([['text-library','stage-recovery',7,3],['text-library','review-db-performance',7,3],
        ['ai-chat','search-reindex',7,3],['text-library','delete-edition',7,3]] as $v)
        repair_reject(fn()=>cms_db_repair_target(...$v));
    foreach([['../bad','search-reindex',7,3],['text-library','SQL;drop',7,3],['text-library','search-reindex',0,3],['text-library','search-reindex',7,0]] as $v) repair_reject(fn()=>cms_db_repair_target(...$v));
    cms_db_repair_receipt($dir,'plan',['format'=>1,'target'=>$target,'state'=>'prepared']);
    $plan=$dir.'/repair-plan.json';$raw=file_get_contents($plan);
    repair_check((fileperms($plan)&0077)===0&&json_decode($raw,true)['target']===$target,'private durable prepared receipt');
    set_error_handler(static fn()=>true);
    try {repair_reject(fn()=>cms_db_repair_receipt($dir,'plan',['state'=>'changed']));} finally {restore_error_handler();}
    repair_check(file_get_contents($plan)===$raw,'receipt cannot be overwritten');
    repair_reject(fn()=>cms_db_repair_receipt($dir,'../secret',[]));
    symlink($plan,$dir.'/repair-result.json');repair_reject(fn()=>cms_db_repair_receipt($dir,'result',['state'=>'committed']));
    repair_check(file_get_contents($plan)===$raw,'linked result does not replace plan');
    unlink($dir.'/repair-result.json');cms_db_repair_receipt($dir,'result',['format'=>1,'state'=>'not-confirmed']);
    repair_check(json_decode(file_get_contents($dir.'/repair-result.json'),true)['state']==='not-confirmed','failure not claimed committed');
    // Calls from an ordinary script cannot authorize reviewed module repair.
    $db=new class extends PDO {public function __construct() {}};$called=false;
    repair_reject(fn()=>cms_db_repair_projection($db,'text-library','search-reindex',7,3,static function()use(&$called){$called=true;},static function(){}));
    repair_check(!$called,'unreviewed repair caller denied before write');
} finally {foreach(glob($dir.'/*')?:[] as $p) unlink($p);rmdir($dir);}
echo "PASS: $n database monitoring, AI redaction and repair policy/receipt checks.\n";
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)) {echo "NOT_RUN: native installed module schema health.\n";exit;}
$db=cms_db_connect(':memory:');cms_db_require_version($db);
cms_transaction($db,static function(PDO $db){cms_core_install_inside($db);cms_module_prepare_one($db,cms_module_package('text-library'),false);});
$report=cms_db_maintenance_report($db,true,true);
repair_check($report['integrity']&&$report['foreign_keys']&&$report['schema']===true&&$report['modules']['installed']===1&&$report['modules']['current']===1,'native installed schema health');
$db->exec('DROP INDEX mod_text_library__search_section');
$report=cms_db_maintenance_report($db,true,true);
repair_check($report['modules']['invalid']===1&&$report['modules']['current']===0,'native missing owned index detected');
repair_check(!$db->inTransaction(),'read-only snapshot released');
echo "PASS: native module schema health and corruption of owned schema object detection.\n";
