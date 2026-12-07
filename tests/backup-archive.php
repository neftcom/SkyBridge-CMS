<?php
if (PHP_SAPI!=='cli') exit;
if (!class_exists('ZipArchive')) {fwrite(STDERR,"BLOCKED: real ZIP required.\n");exit(1);}
define('DR',sys_get_temp_dir().'/sps-backup-archive-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/system/content-backup.php';
require __DIR__.'/media-record-fixture.php';
$count=0;
function zip_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function zip_reject(callable $run) {try{$run();}catch(RuntimeException|JsonException $e){zip_check(true,'Rejected invalid archive');return;}throw new LogicException('Invalid archive accepted');}
function fixture_archive(string $path,array $files,array $manifest,?string $symlink=null): void {
    $zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Fixture ZIP unavailable');
    foreach($files as $name=>$body) {
        if (!$zip->addFromString($name,$body)) throw new RuntimeException('Fixture file unavailable');
    }
    if ($symlink!==null && !$zip->setExternalAttributesName($symlink,ZipArchive::OPSYS_UNIX,0120777<<16))
        throw new RuntimeException('Fixture attributes unavailable');
    if (!$zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR)) || !$zip->close())
        throw new RuntimeException('Fixture ZIP not saved');
}
mkdir(DR.'/data/media',0700,true);mkdir(DR.'/data/config');
mkdir(DR.'/data/config/site-files');mkdir(DR.'/data/private',0700);file_put_contents(DR.'/data/private/test-secret.txt','private fixture');
try {
    $gate=sps_backup_lock(false);
    zip_check(is_file(DR.'/data/temp/content-backup.lock'),'Backup gate initializes clean storage');
    fclose($gate);
    zip_check(sps_backup_daily()===null && !is_dir(DR.'/data/backups'),'Automatic backup disabled by default');
    require_once dirname(__DIR__).'/system/core/db.php';$db=cms_db();
    $pdf=fixture_media($db,'test.pdf','original bytes');$image=fixture_media($db,'picture.png','image fixture');
    $day=sps_backup_create();$archive=sps_data_path('backups/'.$day.'.zip');
    zip_check(is_file($archive),'Real backup created');
    zip_check(is_file(DR.'/data/temp/content-backup.lock'),'Clean CLI creates required lock directory');
    zip_check(!is_dir(DR.'/data/temp/restore'),'Daily backup does not create extracted staging copy');
    $verified=sps_backup_verify_archive($archive);
    $originalArchive=hash_file('sha256',$archive);
    $manualA=sps_backup_create(true);$manualB=sps_backup_create(true);
    zip_check($manualA!==$manualB&&$manualA!==$day&&is_file(sps_data_path('backups/'.$manualA.'.zip'))&&is_file(sps_data_path('backups/'.$manualB.'.zip')),'manual points are distinct');
    zip_check(hash_file('sha256',$archive)===$originalArchive,'manual backup preserves daily point');
    zip_check($verified['schema']===CMS_DB_SCHEMA,'database schema verified in archive');
    require_once dirname(__DIR__).'/system/core/backup-recovery.php';
    $receipt=cms_recovery_stage_full($manualA,'full-fixture');
    $restored=DR.'/data/temp/restore/full-fixture/data';
    zip_check($receipt['status']==='STAGED_FULL'&&is_file($restored.'/layout.json')&&is_file($restored.'/.htaccess'),'complete isolated layout');
    zip_check(cms_recovery_verify_stage('full-fixture')['inventory']===$receipt['inventory'],'sealed complete recovery tree');
    zip_check(fixture_media_read(cms_db_connect($restored.'/private/core/site.sqlite3'),$pdf['address'])==='original bytes'&&is_file($restored.'/private/core/site.sqlite3'),'data and files recovered');
    try {cms_recovery_stage_full($manualA,'full-fixture');throw new LogicException('Existing recovery directory replaced');}
    catch(DomainException $expected) {zip_check(true,'existing recovery directory protected');}
    zip_check(hash_file('sha256',$archive)===$originalArchive,'staging does not change sources');
    require_once dirname(__DIR__).'/system/core/db-rehearsal.php';
    $drill=cms_db_rehearse('archive',$manualA);
    zip_check($drill['status']==='ISOLATED_CHECKS_PASSED'&&$drill['checks']['workspace_payloads']&&!$drill['activated'],'Full archive rehearsal passes isolated checks');
    zip_check(!glob(sps_data_path('temp/restore').'/rehearsal-*'),'Rehearsal removes only its disposable copy');
    zip_check(fixture_media_read($db,$pdf['address'])==='original bytes','Live material unchanged by rehearsal');
    sps_backup_policy_save(true,['images'],3);
    zip_check(sps_backup_policy()['keep_dates']===3,'configurable retention persists');
    $partial=sps_backup_daily();$partialPath=sps_data_path('backups/'.$partial.'.zip');
    $part=sps_backup_verify_archive($partialPath);
    zip_check($partial!==$day && $part['scope']===['media/images'],'Daily backup uses selected scope');
    zip_check(array_keys($part['files'])===['selection/records.jsonl']&&($part['tables']['core_workspace_versions']['count']??0)===1,'Image-only archive');
    zip_check(hash_file('sha256',$archive)===$originalArchive,'Partial backup preserves full archive');
    try {cms_db_rehearse('archive',$partial);throw new LogicException('Incomplete archive accepted for full rehearsal');}
    catch(DomainException $e) {zip_check($e->getMessage()==='A complete initialized database and file archive is required.','Partial archive rejected by full recovery policy');}
    zip_check(!glob(sps_data_path('temp/restore').'/rehearsal-*'),'Partial archive cannot pass full rehearsal');
    $partialHash=hash_file('sha256',$partialPath);
    zip_check(sps_backup_daily()===$partial && hash_file('sha256',$partialPath)===$partialHash,'Partial daily run is idempotent');
    $partialStage=DR.'/partial-restore';sps_backup_unpack($partialPath,$partialStage);
    zip_check(str_contains(file_get_contents($partialStage.'/selection/records.jsonl'),$image['node_id'])&&!str_contains(file_get_contents($partialStage.'/selection/records.jsonl'),$pdf['node_id']),'Partial restore contains only selected scope');
    sps_backup_policy_save(false,['images']);
    zip_check(sps_backup_policy()['keep_dates']===3,'old policy form keeps retention');
    zip_check(sps_backup_daily()===null,'Automatic backup can be turned off again');
    symlink(DR.'/data/private/test-secret.txt',DR.'/data/config/site-files/bad-link.txt');
    zip_reject(fn()=>sps_backup_create(true));
    zip_check(hash_file('sha256',$archive)===$originalArchive,'Failed forced backup preserves previous copy');
    unlink(DR.'/data/config/site-files/bad-link.txt');
    $stage=DR.'/verified';$manifest=sps_backup_unpack($archive,$stage);
    zip_check($verified===$manifest,'Stream-only verification matches restore');
    zip_check(fixture_media_read(cms_db_connect($stage.'/data/private/core/site.sqlite3'),$pdf['address'])==='original bytes','Roundtrip');
    zip_check(!file_exists($stage.'/data/private/test-secret.txt')&&is_file($stage.'/data/private/core/site.sqlite3'),'Unmanaged file excluded, database present');
    zip_check($manifest['files']['data/private/core/site.sqlite3']===hash_file('sha256',$stage.'/data/private/core/site.sqlite3'),'Manifest digest');
    file_put_contents($stage.'/sentinel','keep');zip_reject(fn()=>sps_backup_unpack($archive,$stage));
    zip_check(file_get_contents($stage.'/sentinel')==='keep','Existing directory left alone');
    $bad=DR.'/bad.zip';$name='data/config/site-files/report.pdf';$target=DR.'/invalid';
    fixture_archive($bad,[$name=>'bad'],['version'=>1,'files'=>[$name=>hash('sha256','original')]]);
    zip_reject(fn()=>sps_backup_verify_archive($bad));
    zip_reject(fn()=>sps_backup_unpack($bad,$target));zip_check(!file_exists($target),'Corrupt restore removed');
    unlink($bad);$name='data/config/site-files/../config.dat';
    fixture_archive($bad,[$name=>'bad'],['version'=>1,'files'=>[$name=>hash('sha256','bad')]]);
    zip_reject(fn()=>sps_backup_unpack($bad,$target));zip_check(!file_exists($target),'Traversal rejected before writing');
    unlink($bad);$name='data/config/site-files/link.txt';
    fixture_archive($bad,[$name=>'target'],['version'=>1,'files'=>[$name=>hash('sha256','target')]],$name);
    zip_reject(fn()=>sps_backup_unpack($bad,$target));zip_check(!file_exists($target),'Symlink rejected before writing');
    unlink($bad);$name='files/legacy.pdf';
    fixture_archive($bad,[$name=>'legacy'],['version'=>1,'files'=>[$name=>hash('sha256','legacy')]]);
    zip_reject(fn()=>sps_backup_unpack($bad,$target));zip_check(!file_exists($target),'Retired development path rejected');
    zip_reject(fn()=>sps_backup_day('2026-02-30'));
    zip_check(fixture_media_read($db,$pdf['address'])==='original bytes','Live data untouched');
    echo "PASS: $count real ZIP backup, restore and rejection checks.\n";
} finally {sps_backup_remove_tree(DR);}
