<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/portable-archive.php';
$pg=($argv[1]??'')==='--postgresql';
if(count($argv)!==($pg?2:1)) exit(2);
$n=0;$budget=16*1024*1024;
function pt_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function pt_reject(callable $fn,string $label): void {
    try {$fn();} catch(DomainException|InvalidArgumentException|RuntimeException|JsonException|LengthException $e) {pt_check(true,$label);return;}
    throw new LogicException('Expected rejection: '.$label);
}
function pt_json(mixed $v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
function pt_reseal(array $e): string {
    $e['sha256']=hash('sha256',pt_json($e['body']));return pt_json($e);
}
function pt_rows(array $e,string $table,array $rows): string {
    sort($rows,SORT_STRING);
    $t=&$e['body']['tables'][$table];$t['rows']=$rows;$t['count']=count($rows);$t['sha256']=hash('sha256',pt_json($rows));
    return pt_reseal($e);
}
define('CMS_PORTABLE_TEST_RUN',true);
require __DIR__.'/database-portable-lifecycle.php';
require __DIR__.'/database-portable-title-index.php';
require __DIR__.'/database-portable-partial.php';
require __DIR__.'/database-portable-source.php';
// Checkpoint receipt is held independently by the qualification caller.
// Re-sealed malicious state with a valid test receipt must still fail
// native foreign-key, logical and file-integrity checks.
$fullDir=sys_get_temp_dir().'/cms-portable-full-'.bin2hex(random_bytes(16));
if(!mkdir($fullDir,0700)) throw new RuntimeException('Full checkpoint directory unavailable.');
try {
    require __DIR__.'/database-portable-archive.php';
    require __DIR__.'/database-portable-signed.php';
    require __DIR__.'/database-portable-rollback.php';
    require __DIR__.'/database-portable-postgresql.php';
    pt_integrated_title_archives($ids,$seedFull,$fullDir,$budget,$rowBudget,$pg?$db:null);
} finally {
    foreach(glob($fullDir.'/*')?:[] as $file) unlink($file);
    rmdir($fullDir);
}
echo 'PORTABLE_LOGICAL_PLAN='.pt_json($stats).PHP_EOL;
pt_check(!cms_database_backends()['postgresql']['installable'],'site install remains disabled');
echo 'PORTABLE_DATA_FIXTURE=PASS checks='.$n.' cross_backend='.($pg?'yes':'no').PHP_EOL;
