<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/system/runtime-check.php';
$count=0;
function runtime_check(bool $ok,string $name): void {
    global $count;if (!$ok) throw new LogicException($name);++$count;
}
$healthy=['version'=>'8.4.28','version_id'=>80428,'sapi'=>'fpm-fcgi',
    'extensions'=>sps_runtime_required_extensions(),'sqlite'=>true,'sqlite_version'=>'3.54.1','webp'=>true,'proc_open'=>true,'pdftotext'=>true,'mail'=>true,
    'expose_php'=>false,'display_errors'=>false,'session_cookies'=>true,'session_trans_sid'=>false,
    'session_auto_start'=>false,'session_files'=>true];
$checks=static fn(array $c,bool $release=false)=>array_column(sps_runtime_report($c,$release)['checks'],'status','id');
runtime_check(sps_runtime_report($healthy,true)['ready'],'PHP 8.4.28 release ready');
foreach ([['version'=>'8.1.34','version_id'=>80134],['webp'=>false],['session_cookies'=>false],
    ['session_trans_sid'=>true],['session_auto_start'=>true],['session_files'=>false]] as $bad)
    runtime_check(!sps_runtime_report(array_replace($healthy,$bad))['ready'],'Required capability blocks readiness');
foreach (sps_runtime_required_extensions() as $ext) {
    $missing=$healthy;$missing['extensions']=array_values(array_diff($healthy['extensions'],[$ext]));
    runtime_check($checks($missing)['extensions']==='error','Missing '.$ext);
    runtime_check(!sps_runtime_report($missing)['ready'],'Missing '.$ext.' blocks readiness');
}
$older=array_replace($healthy,['version'=>'8.4.24','version_id'=>80424]);
runtime_check($checks($older)['php']==='warn' && sps_runtime_report($older)['ready'],'Earlier 8.4 can be tested');
runtime_check(!sps_runtime_report($older,true)['ready'],'Release requires target patch or newer');
$noCli=array_replace($healthy,['proc_open'=>false,'pdftotext'=>false]);
runtime_check(sps_runtime_report($noCli)['ready'] && $checks($noCli)['pdf']==='warn','Web SAPI does not require PDF CLI');
runtime_check(!sps_runtime_report($noCli,true)['ready'],'Release requires PDF CLI');
$exposed=array_replace($healthy,['expose_php'=>true,'display_errors'=>true,'mail'=>false]);
runtime_check($checks($exposed)['expose']==='warn' && $checks($exposed)['display']==='warn' && $checks($exposed)['mail']==='warn','Advisory checks');
$fileOnly=array_replace($healthy,['sqlite'=>false]);
runtime_check(!sps_runtime_report($fileOnly,true)['ready'] && $checks($fileOnly)['sqlite']==='error','SQLite is required');
$oldSqlite=array_replace($healthy,['sqlite_version'=>'3.53.6']);
runtime_check(!sps_runtime_report($oldSqlite,true)['ready'],'Release requires current SQLite');
runtime_check($checks($healthy)['sqlite']==='ok','Optional SQLite reported');
$real=sps_runtime_report();
runtime_check($real['version']===PHP_VERSION && $real['sapi']===PHP_SAPI,'Real runtime');
runtime_check(!isset($real['paths'],$real['environment'],$real['config']),'No sensitive data');
echo "PASS: $count runtime checks\n";
