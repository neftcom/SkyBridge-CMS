<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/backup-validation.php';
$count=0;
function backup_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function backup_reject(callable $run) {try{$run();}catch(RuntimeException $e){backup_check(true,'Rejected invalid backup');return;}throw new LogicException('Invalid backup accepted');}
$roots=['data/media','data/pages','data/private/media-trash','files'];
$hash=hash('sha256','abc');
$manifest=['version'=>1,'files'=>['data/media/'=>null,'data/media/report.pdf'=>$hash,'data/private/media-trash/item/payload'=>$hash]];
$entries=[['name'=>'manifest.json','size'=>100],['name'=>'data/media/','size'=>0],['name'=>'data/media/report.pdf','size'=>3],['name'=>'data/private/media-trash/item/payload','size'=>3]];
backup_check(sps_backup_preflight($manifest,$entries,$roots,6)['bytes']===6,'Valid version 1');
backup_reject(fn()=>sps_backup_preflight($manifest,$entries,$roots,5));
backup_reject(fn()=>sps_backup_preflight($manifest,array_slice($entries,0,3),$roots,100));
backup_reject(fn()=>sps_backup_preflight($manifest,array_merge($entries,[$entries[1]]),$roots,100));
foreach (['data/media/../config/config.dat','data/media//x','/data/media/x','data/media/.hidden','data/media/a\\b','data/media/a:b','data/private/login/session','data/config/config.dat','data/media/'] as $path) {
    $m=['version'=>1,'files'=>[$path=>$hash]];
    backup_reject(fn()=>sps_backup_preflight($m,[['name'=>'manifest.json','size'=>100],['name'=>$path,'size'=>3]],$roots,100));
}
foreach (['encrypted','special'] as $flag) {
    $bad=$entries;$bad[2][$flag]=true;backup_reject(fn()=>sps_backup_preflight($manifest,$bad,$roots,100));
}
$m=$manifest;$m['files']['data/media/report.pdf']='bad';backup_reject(fn()=>sps_backup_preflight($m,$entries,$roots,100));
$m=$manifest;$m['files']['data/media/']=false;backup_reject(fn()=>sps_backup_preflight($m,$entries,$roots,100));
$m=$manifest;$m['files']['data/media/report.pdf/']=null;$bad=$entries;$bad[]=['name'=>'data/media/report.pdf/','size'=>0];backup_reject(fn()=>sps_backup_preflight($m,$bad,$roots,100));
$m=$manifest;$m['files']['data/media/report.pdf/child']=$hash;$bad=$entries;$bad[]=['name'=>'data/media/report.pdf/child','size'=>3];backup_reject(fn()=>sps_backup_preflight($m,$bad,$roots,100));
$m=['version'=>1,'files'=>['files/old.pdf'=>$hash]];backup_check(sps_backup_preflight($m,[['name'=>'manifest.json','size'=>10],['name'=>'files/old.pdf','size'=>3]],$roots,3)['bytes']===3,'Legacy version 1 path');
function copy_fixture($body,$size,$digest) {
    $in=fopen('php://temp','w+b');$out=fopen('php://temp','w+b');fwrite($in,$body);rewind($in);
    try {sps_backup_copy_checked($in,$out,$size,$digest);rewind($out);return stream_get_contents($out);}
    finally {fclose($in);fclose($out);}
}
backup_check(copy_fixture('abc',3,$hash)==='abc','Exact restored bytes');
backup_check(copy_fixture('',0,hash('sha256',''))==='','Empty file');
backup_reject(fn()=>copy_fixture('abcd',3,$hash));
backup_reject(fn()=>copy_fixture('ab',3,$hash));
backup_reject(fn()=>copy_fixture('abd',3,$hash));
function verify_fixture($body,$size,$digest) {
    $in=fopen('php://temp','w+b');
    try {fwrite($in,$body);rewind($in);sps_backup_copy_checked($in,null,$size,$digest);}
    finally {fclose($in);}
}
foreach (['','abc',str_repeat('123456789',40000)] as $body) {
    verify_fixture($body,strlen($body),hash('sha256',$body));
    backup_check(true,'Stream verification without extracted output');
}
backup_reject(fn()=>verify_fixture('abc',2,hash('sha256','ab')));
backup_reject(fn()=>verify_fixture('abc',4,hash('sha256','abcd')));
backup_reject(fn()=>verify_fixture('abc',3,hash('sha256','abd')));
echo "PASS: $count backup manifest, path, capacity and streamed digest checks.\n";
