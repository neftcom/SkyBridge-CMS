<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/system/runtime-check.php';
$count=0;
function runtime_check(bool $ok,string $name): void {
    global $count;if (!$ok) throw new LogicException($name);++$count;
}
$features=sps_runtime_features();
$extensions=array_values(array_unique(array_merge(sps_runtime_required_extensions(),...array_column($features,'extensions'))));
$healthy=['version'=>'8.4.28','version_id'=>80428,'sapi'=>'fpm-fcgi',
    'extensions'=>$extensions,'sqlite'=>true,'sqlite_version'=>'3.54.1','webp'=>true,'curl_https'=>true,'sqlite3_backup'=>true,
    'proc_open'=>true,'pdftotext'=>true,'mail'=>true,
    'expose_php'=>false,'display_errors'=>false,'session_cookies'=>true,'session_trans_sid'=>false,
    'session_auto_start'=>false,'session_files'=>true];
$checks=static fn(array $c,bool $release=false,bool $full=false)=>array_column(sps_runtime_report($c,$release,$full)['checks'],'status','id');
foreach([[false,false,'core'],[false,true,'full'],[true,false,'release']] as [$release,$full,$profile]) {
    $report=sps_runtime_report($healthy,$release,$full);
    runtime_check($report['ready']&&$report['core_ready']&&$report['full_ready']&&$report['release_ready']&&$report['profile']===$profile,'Healthy '.$profile);
}
runtime_check(count(sps_runtime_required_extensions())===10,'Audited minimum core');
runtime_check(!in_array('simplexml',$extensions,true)&&!in_array('openssl',$extensions,true),'No unused PHP extensions in acceptance');
foreach ([['version'=>'8.1.34','version_id'=>80134],['session_cookies'=>false],
    ['session_trans_sid'=>true],['session_auto_start'=>true],['session_files'=>false]] as $bad) {
    $c=array_replace($healthy,$bad);
    runtime_check(!sps_runtime_report($c)['ready'],'Core prerequisite blocks core');
    runtime_check(!sps_runtime_report($c,true)['ready'],'Core prerequisite blocks release');
}
foreach (sps_runtime_required_extensions() as $ext) {
    $missing=$healthy;$missing['extensions']=array_values(array_diff($extensions,[$ext]));
    runtime_check($checks($missing)['extensions']==='error','Missing '.$ext);
    runtime_check(!sps_runtime_report($missing)['core_ready'],'Missing '.$ext.' blocks core');
    runtime_check(!sps_runtime_report($missing,true)['ready'],'Missing '.$ext.' blocks release');
}
foreach ($features as $id=>$feature) {
    foreach($feature['extensions'] as $ext) {
        $c=$healthy;$c['extensions']=array_values(array_diff($extensions,[$ext]));
        $report=sps_runtime_report($c);
        runtime_check($report['ready']&&$report['core_ready']&&!$report['full_ready'],'Missing '.$ext.' isolates feature');
        runtime_check($report['unavailable_features']===[$id]&&$checks($c)[$id]==='warn','Precise missing '.$ext);
        runtime_check(sps_runtime_feature_missing($id,$c)===[$ext],'Feature guard and report agree');
        runtime_check(!sps_runtime_report($c,false,true)['ready']&&!sps_runtime_report($c,true)['ready'],'Full and release require '.$ext);
    }
    foreach($feature['flags'] as $flag) {
        $c=array_replace($healthy,[$flag=>false]);
        runtime_check(sps_runtime_report($c)['core_ready']&&!sps_runtime_report($c)['full_ready'],'Missing '.$flag.' isolates feature');
        runtime_check($checks($c)[$id]==='warn'&&$checks($c,true)[$id]==='error','Missing capability '.$flag);
        runtime_check(sps_runtime_feature_missing($id,$c)===[$flag],'Capability guard');
    }
}
$minimal=array_replace($healthy,['extensions'=>sps_runtime_required_extensions(),'webp'=>false,'curl_https'=>false,'sqlite3_backup'=>false,'proc_open'=>false,'pdftotext'=>false]);
$report=sps_runtime_report($minimal);
runtime_check($report['ready']&&$report['unavailable_features']===[...array_keys($features),'pdf'],'All missing features identified without blocking core');
runtime_check(!$report['full_ready']&&!$report['release_ready']&&!sps_runtime_report($minimal,false,true)['ready'],'No false full readiness');
$older=array_replace($healthy,['version'=>'8.4.24','version_id'=>80424]);
runtime_check($checks($older)['php']==='warn' && sps_runtime_report($older)['ready'],'Earlier 8.4 can be tested');
runtime_check(sps_runtime_report($older,false,true)['ready']&&!sps_runtime_report($older,true)['ready'],'Full development versus target release');
$noCli=array_replace($healthy,['proc_open'=>false,'pdftotext'=>false]);
runtime_check(sps_runtime_report($noCli)['ready'] && $checks($noCli)['pdf']==='warn','Web SAPI does not require PDF CLI');
runtime_check(!sps_runtime_report($noCli,true)['ready'],'Release requires PDF CLI');
$exposed=array_replace($healthy,['expose_php'=>true,'display_errors'=>true,'mail'=>false]);
runtime_check($checks($exposed)['expose']==='warn' && $checks($exposed)['display']==='warn' && $checks($exposed)['mail']==='warn','Advisory checks');
$fileOnly=array_replace($healthy,['sqlite'=>false]);
runtime_check(!sps_runtime_report($fileOnly,true)['ready'] && $checks($fileOnly)['sqlite']==='error','SQLite is required');
$oldSqlite=array_replace($healthy,['sqlite_version'=>'3.53.6']);
runtime_check(!sps_runtime_report($oldSqlite,true)['ready'],'Release requires current SQLite');
runtime_check($checks($healthy)['sqlite']==='ok','Required SQLite reported');
$real=sps_runtime_report();
runtime_check($real['version']===PHP_VERSION && $real['sapi']===PHP_SAPI,'Real runtime');
runtime_check(!isset($real['paths'],$real['environment'],$real['config']),'No sensitive data');
try {sps_runtime_feature_missing('invalid',$healthy);throw new LogicException('Unknown feature accepted');} catch(InvalidArgumentException $e) {runtime_check(true,'Unknown feature rejected');}
foreach($features as $id=>$definition) {
    $missing=sps_runtime_feature_missing($id);
    try {sps_runtime_require_feature($id);runtime_check(!$missing,'Actual available '.$id);}
    catch(RuntimeException $e) {runtime_check((bool)$missing&&str_contains($e->getMessage(),$id),'Actual missing '.$id);}
}
echo "PASS: $count runtime checks\n";
