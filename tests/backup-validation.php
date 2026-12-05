<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/backup-validation.php';
$count=0;
function backup_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function backup_reject(callable $run) {try{$run();}catch(RuntimeException $e){backup_check(true,'Rejected invalid backup');return;}throw new LogicException('Invalid backup accepted');}
$roots=['data/config/site-files'];
$hash=hash('sha256','abc');
$manifest=['version'=>1,'files'=>['data/config/site-files/'=>null,'data/config/site-files/report.pdf'=>$hash,'data/config/site-files/second.txt'=>$hash]];
$entries=[['name'=>'manifest.json','size'=>100],['name'=>'data/config/site-files/','size'=>0],['name'=>'data/config/site-files/report.pdf','size'=>3],['name'=>'data/config/site-files/second.txt','size'=>3]];
backup_check(sps_backup_preflight($manifest,$entries,$roots,6)['bytes']===6,'Valid version 1');
backup_reject(fn()=>sps_backup_preflight($manifest,$entries,$roots,5));
backup_reject(fn()=>sps_backup_preflight($manifest,array_slice($entries,0,3),$roots,100));
backup_reject(fn()=>sps_backup_preflight($manifest,array_merge($entries,[$entries[1]]),$roots,100));
foreach (['data/config/site-files/../config/config.dat','data/config/site-files//x','/data/config/site-files/x','data/config/site-files/.hidden','data/config/site-files/a\\b','data/config/site-files/a:b','data/private/login/session','data/config/config.dat','data/config/site-files/'] as $path) {
    $m=['version'=>1,'files'=>[$path=>$hash]];
    backup_reject(fn()=>sps_backup_preflight($m,[['name'=>'manifest.json','size'=>100],['name'=>$path,'size'=>3]],$roots,100));
}
foreach (['encrypted','special'] as $flag) {
    $bad=$entries;$bad[2][$flag]=true;backup_reject(fn()=>sps_backup_preflight($manifest,$bad,$roots,100));
}
$m=$manifest;$m['files']['data/config/site-files/report.pdf']='bad';backup_reject(fn()=>sps_backup_preflight($m,$entries,$roots,100));
$m=$manifest;$m['files']['data/config/site-files/']=false;backup_reject(fn()=>sps_backup_preflight($m,$entries,$roots,100));
$m=$manifest;$m['files']['data/config/site-files/report.pdf/']=null;$bad=$entries;$bad[]=['name'=>'data/config/site-files/report.pdf/','size'=>0];backup_reject(fn()=>sps_backup_preflight($m,$bad,$roots,100));
$m=$manifest;$m['files']['data/config/site-files/report.pdf/child']=$hash;$bad=$entries;$bad[]=['name'=>'data/config/site-files/report.pdf/child','size'=>3];backup_reject(fn()=>sps_backup_preflight($m,$bad,$roots,100));
$m=['version'=>1,'files'=>['files/old.pdf'=>$hash]];backup_reject(fn()=>sps_backup_preflight($m,[['name'=>'manifest.json','size'=>10],['name'=>'files/old.pdf','size'=>3]],$roots,3));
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
// Verify the restored file independently of the original ZIP member.
$dir=sys_get_temp_dir().'/sps-restored-check-'.bin2hex(random_bytes(8));
mkdir($dir,0700);$file=$dir.'/restored.dat';
try {
    file_put_contents($file,'abc');
    sps_backup_verify_restored_file($file,3,$hash);backup_check(true,'Exact restored file');
    file_put_contents($file,'abd');
    backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));
    file_put_contents($file,'ab');
    backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));
    file_put_contents($file,'abcd');
    backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));
    unlink($file);
    backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));
    mkdir($file);backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));rmdir($file);
    file_put_contents($dir.'/other','abc');
    symlink($dir.'/other',$file);
    backup_reject(fn()=>sps_backup_verify_restored_file($file,3,$hash));
} finally {
    if (is_link($file)||is_file($file)) unlink($file);
    if (is_dir($file)) rmdir($file);
    if (is_file($dir.'/other')) unlink($dir.'/other');
    rmdir($dir);
}
// The backup selection and lock contract are testable even without ZIP.
require_once dirname(__DIR__).'/system/content-backup.php';
define('DR',sys_get_temp_dir().'/sps-backup-scope-'.bin2hex(random_bytes(8)));
mkdir(DR.'/data/media',0700,true);
$fixtures=[
    'data/media/report.pdf','data/media/picture.PNG','data/media/.upload-hidden','data/media/write.lock',
    'data/pages/list.dat','data/config/site-files/robots.txt',
    'data/modules/file_manager/config.json','data/private/media-trash/item/payload',
    'data/config/config.dat','data/private/login/secret.json','data/private/editor-drafts/draft.json',
    'data/users/list.dat','data/modules/contact-inbox/message.json','data/cache/cache.dat'
];
try {
    foreach ($fixtures as $name) {
        $file=DR.'/'.$name;
        if (!is_dir(dirname($file))) mkdir(dirname($file),0700,true);
        file_put_contents($file,'fixture');
    }
    $files=iterator_to_array(sps_backup_files(),false);
    $included=['data/config/site-files/robots.txt'];
    foreach ($fixtures as $name)
        backup_check(in_array($name,$files,true)===in_array($name,$included,true),'Backup scope '.$name);
    backup_check(!sps_backup_enabled() && sps_backup_daily()===null && !is_dir(DR.'/data/backups'),'Automatic backup off by default');
    $only=static fn($keys)=>iterator_to_array(sps_backup_files($keys),false);
    backup_check($only(['images'])===[],'Images only');
    backup_check($only(['files'])===[],'Files only');
    backup_check(in_array('data/config/site-files/robots.txt',$only(['articles']),true) && !in_array('data/media/report.pdf',$only(['articles']),true),'Articles only');
    backup_check($only(['trash'])===[],'Trash only');
    backup_check(!in_array('data/private/media-trash/item/payload',$only(['articles','images','files']),true),'Trash must be explicitly selected');
    foreach ([[],['unknown'],['files','files'],['files'=>true],['images',[]]] as $bad) {
        try {sps_backup_selection($bad);throw new LogicException('Accepted invalid backup scope');}
        catch (InvalidArgumentException $e) {backup_check(true,'Rejected invalid backup scope');}
    }
    // Remove historical development fixtures before creating the clean logical store.
    foreach(['data/pages/list.dat','data/users/list.dat','data/config/config.dat'] as $name) unlink(DR.'/'.$name);
    file_put_contents(DR.'/data/private/test-secret.txt','fixture');
    sps_backup_policy_save(true,['files','articles']);
    backup_check(sps_backup_policy()===['enabled'=>true,'include'=>['articles','files'],'keep_dates'=>7],'Policy persisted in canonical order');
    sps_backup_policy_save(false,['images']);
    backup_check(sps_backup_daily()===null && !is_dir(DR.'/data/backups'),'Disabled policy does not create archives');
    backup_check(sps_backup_id_for('2026-11-26',['images'])==='2026-11-26-s2','Partial archive name');
    backup_check(sps_backup_id_scope('2026-11-26-s5')===['articles','files'],'Archive scope roundtrip');
    backup_check(sps_backup_id_for('2026-11-26',array_keys(sps_backup_categories()))==='2026-11-26','Legacy full archive name');
    $manual=sps_backup_manual_id('2026-11-26-s5');
    backup_check(sps_backup_id_scope($manual)===['articles','files'],'manual scope roundtrip');
    backup_check(sps_backup_manual_id('2026-11-26-s5')!==$manual,'independent manual points');
    backup_check(sps_backup_retention_candidates([$manual,'2026-11-27-s5','2026-11-26-s5'],'2026-11-27-s5',1)===['2026-11-26-s5'],'daily retention preserves manual');
    backup_check(sps_backup_retention_candidates([$manual,'2026-11-26-s5'],$manual,1)===[],'manual does not expire daily');
    foreach (['2026-11-26-s0','2026-11-26-s15','2026-11-26-s01','../2026-11-26','2026-02-30-s2'] as $bad)
        backup_reject(fn()=>sps_backup_id($bad));
    $shared=sps_backup_lock(false);$second=null;
    try {
        $path=sps_data_path('temp/content-backup.lock');
        backup_check(is_file($path),'Lock initialized on clean storage');
        $second=sps_storage_lock($path,false,false,true);
        backup_check(is_resource($second),'Compatible shared lock');
        backup_reject(fn()=>sps_storage_lock($path,true,false,true));
    } finally {if (is_resource($second)) fclose($second);fclose($shared);}
    $exclusive=sps_backup_lock(true);
    try {backup_reject(fn()=>sps_storage_lock($path,false,false,true));}
    finally {fclose($exclusive);}
    $again=sps_storage_lock($path,true,false,true);
    backup_check(is_resource($again),'Lock released');fclose($again);
    symlink(DR.'/data/private/test-secret.txt',DR.'/data/config/site-files/bad-link.txt');
    backup_reject(fn()=>iterator_to_array(sps_backup_files(),false));
    unlink(DR.'/data/config/site-files/bad-link.txt');
    $stage=DR.'/stage';mkdir($stage,0700);mkdir($stage.'/child',0700);
    file_put_contents($stage.'/child/file','fixture');
    symlink(DR.'/data/config',$stage.'/external');
    sps_backup_remove_tree($stage);
    backup_check(!file_exists($stage)&&is_file(DR.'/data/private/test-secret.txt'),'Cleanup never follows directory link');
} finally {sps_backup_remove_tree(DR);}
echo "PASS: $count backup scope, locks, manifest, path, capacity, digest and restore checks.\n";
