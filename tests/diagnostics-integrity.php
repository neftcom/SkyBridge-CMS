<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$tmp=sys_get_temp_dir().'/cms-integrity-'.bin2hex(random_bytes(8));
define('DR',$tmp.'/site');mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() use($tmp) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($tmp);
});
require $source.'/system/core/diagnostics/monitor.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|DomainException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
function fixture(string $path,string $body): array {
    $file=DR.'/'.$path;if (!is_dir(dirname($file))) mkdir(dirname($file),0700,true);file_put_contents($file,$body);
    return ['path'=>$path,'bytes'=>strlen($body),'git_blob_sha1'=>sha1('blob '.strlen($body)."\0".$body)];
}
$files=[];foreach(['vendor/.htaccess','.htaccess','index.php','error.php','account.php','block-action.php','VERSION','LICENSE-MIT.txt','NOTICE.md','system/core/diagnostics/integrity.php','system/core/dictionary.php','system/locales/ids.json','system/locales/ru.txt','system/locales/en.txt','system/locales/de.txt','system/locales/fr.txt','system/locales/it.txt','system/locales/be.txt','vid/core.php','modules/example/test.php','templates/example/style.css'] as $path)
    $files[]=fixture($path,'fixture '.$path);
$files[]=fixture('data/layout.json','{"schema":"sps.storage","version":2}');
$manifest=['schema'=>'sps.release.manifest','version'=>1,'files'=>$files];
// Inventory paths reflect the deployed byte encoding, not an old directory.
$packed=$manifest;
foreach($packed['files'] as &$row) if (str_starts_with($row['path'],'system/locales/')) $row['path'].='.gz';
unset($row);
ck(count(cms_diag_source_records($packed))===count(cms_diag_source_records($manifest)),'packed inventory retains all logical catalogs');
$both=$packed;$both['files'][]=array_values(array_filter($files,static fn($r)=>$r['path']==='system/locales/en.txt'))[0];
reject(fn()=>cms_diag_source_records($both));
$obsolete=$manifest;foreach($obsolete['files'] as &$row) if (str_starts_with($row['path'],'system/locales/')) $row['path']=str_replace('system/locales/','system/core/locales/',$row['path']);unset($row);
reject(fn()=>cms_diag_source_records($obsolete));
ck(cms_diag_source_fact()['status']==='unavailable','no implicit baseline');
$r=cms_diag_source_check(DR,$manifest);ck($r['status']==='ok'&&$r['value']['checked']===21,'clean inventory');
// The central staging guard is part of the application, not the reviewed vendor bytes.
$vendorGuard=fixture('vendor/spatial-renderers/.htaccess','deny');
$vendorManifest=$manifest;$vendorManifest['files'][]=$vendorGuard;
$vendorManifest['files'][]=['path'=>'vendor/cesiumjs/library/Build/Cesium/Cesium.js','bytes'=>1,'git_blob_sha1'=>str_repeat('a',40)];
ck(cms_diag_source_check(DR,$vendorManifest)['status']==='ok','Central vendor guard checked; original source is separately reviewed');
file_put_contents(DR.'/vendor/spatial-renderers/.htaccess','changed');
ck(cms_diag_source_check(DR,$vendorManifest)['value']['changed']===['vendor/spatial-renderers/.htaccess'],'Central guard change detected');
unlink(DR.'/vendor/spatial-renderers/.htaccess');rmdir(DR.'/vendor/spatial-renderers');
// A complete source manifest can include installer files and dev metadata.
$complete=$manifest;foreach(['install/.htaccess','install/index.php','workspace-file.php','.github/workflows/test.yml','README.md','package.json'] as $member) $complete['files'][]=fixture($member,'fixture '.$member);
$verified=cms_diag_source_check(DR,$complete);ck($verified['status']==='ok'&&$verified['value']['checked']===24,'full source manifest and install entrypoints');
file_put_contents(DR.'/install/index.php','changed');ck(cms_diag_source_check(DR,$complete)['value']['changed']===['install/index.php'],'installer checked');
foreach(['install/.htaccess','install/index.php','workspace-file.php'] as $member) unlink(DR.'/'.$member);rmdir(DR.'/install');
cms_diag_source_import($manifest);$baseline=cms_diag_path('source-baseline.json');$bytes=file_get_contents($baseline);
ck((fileperms($baseline)&0077)===0&&cms_diag_source_fact()===$r,'private baseline retained');
fixture('data/media/upload.txt','ordinary user data');fixture('docs/note.md','developer data');
ck(cms_diag_source_fact()===$r,'runtime and documentation excluded');
file_put_contents(DR.'/index.php','changed');
$r=cms_diag_source_fact();ck($r['status']==='error'&&$r['value']['changed']===['index.php'],'changed source detected');
reject(fn()=>cms_diag_source_import($manifest));ck(file_get_contents($baseline)===$bytes,'failed import leaves baseline intact');
fixture('index.php','fixture index.php');unlink(DR.'/modules/example/test.php');
$r=cms_diag_source_fact();ck($r['value']['missing']===['modules/example/test.php'],'missing file detected');
fixture('modules/example/test.php','fixture modules/example/test.php');fixture('modules/example/unexpected.php','extra');fixture('extra.php','extra root');
$r=cms_diag_source_fact();ck($r['value']['unexpected']===['extra.php','modules/example/unexpected.php'],'unexpected executables detected');
unlink(DR.'/extra.php');unlink(DR.'/modules/example/unexpected.php');
unlink(DR.'/vid/core.php');symlink(DR.'/index.php',DR.'/vid/core.php');
$r=cms_diag_source_fact();ck($r['status']==='error'&&$r['value']['changed']===['vid/core.php'],'symlink not followed');
unlink(DR.'/vid/core.php');fixture('vid/core.php','fixture vid/core.php');
symlink(DR.'/data',DR.'/modules/linked');$r=cms_diag_source_fact();ck($r['status']==='error'&&in_array('modules/linked',$r['value']['unexpected'],true),'linked directory not traversed');unlink(DR.'/modules/linked');
foreach(['../secret','system/../secret','system//core.php','system/a/../../secret','/etc/passwd','system/a\\b.php'] as $invalid) {
    $bad=$manifest;$bad['files'][]=['path'=>$invalid,'bytes'=>0,'git_blob_sha1'=>str_repeat('0',40)];reject(fn()=>cms_diag_source_records($bad));
}
$bad=$manifest;$bad['files'][]=$files[0];reject(fn()=>cms_diag_source_records($bad));
$bad=$manifest;array_shift($bad['files']);reject(fn()=>cms_diag_source_records($bad));
$bad=$manifest;$bad['files'][0]['git_blob_sha1']='not-a-hash';reject(fn()=>cms_diag_source_records($bad));
// The excluded parts of the manifest still have to be valid relative paths.
foreach(['data/../secret','docs//file','tests/file/','data/./file','docs/a:b','data/a\\b','docs/release-manifest.json',"data/a\x7f"] as $invalid) {
    $bad=$manifest;$bad['files'][]=['path'=>$invalid,'bytes'=>0,'git_blob_sha1'=>str_repeat('0',40)];reject(fn()=>cms_diag_source_records($bad));
}
$bad=$manifest;$bad['files'][]=false;reject(fn()=>cms_diag_source_records($bad));
$bad=$manifest;$bad['files'][]=['path'=>'modules/example/test.php/child','bytes'=>0,'git_blob_sha1'=>str_repeat('0',40)];reject(fn()=>cms_diag_source_records($bad));
$bad=$manifest;$bad['files'][]=['path'=>'data','bytes'=>0,'git_blob_sha1'=>str_repeat('0',40)];reject(fn()=>cms_diag_source_records($bad));
$fp=fopen(DR.'/index.php','rb');$opened=fstat($fp);$entry=lstat(DR.'/index.php');
ck(cms_diag_source_same_stat($opened,$entry),'descriptor and path identify same regular file');
rename(DR.'/index.php',DR.'/index-before.php');fixture('index.php','fixture index.php');clearstatcache(true,DR.'/index.php');
ck(!cms_diag_source_same_stat($opened,lstat(DR.'/index.php')),'same-size replacement cannot verify old descriptor');fclose($fp);unlink(DR.'/index-before.php');
$stat=lstat(DR.'/index.php');foreach(['dev','ino','size','mtime','ctime','mode'] as $key) {
    $other=$stat;++$other[$key];ck(!cms_diag_source_same_stat($stat,$other),'changed stat '.$key);
}
ck(!cms_diag_source_same_stat($stat,false),'missing path not verified');
$zero=fixture('modules/example/empty.php','');$withEmpty=$manifest;$withEmpty['files'][]=$zero;
ck(cms_diag_source_check(DR,$withEmpty)['status']==='ok','zero-byte file verified');unlink(DR.'/modules/example/empty.php');
$bad=$manifest;$bad['files'][]=['path'=>'data/../escape','bytes'=>0,'git_blob_sha1'=>str_repeat('0',40)];
reject(fn()=>cms_diag_source_import($bad));ck(file_get_contents($baseline)===$bytes,'invalid inventory cannot replace trusted baseline');
ck(cms_diag_source_fact()['status']==='ok','repaired source matches without replacing baseline');
$fact=cms_diag_fact('error',['checked'=>4,'changed'=>['private-name.php'],'missing'=>[],'unexpected'=>['SECRET.php'],'unreadable'=>[]]);
$payload=cms_diag_ai_messages(['source_integrity'=>$fact,'backup_integrity'=>cms_diag_fact('ok',true)],'cli')[1]['content'];
ck(!str_contains($payload,'private-name')&&!str_contains($payload,'SECRET')&&str_contains($payload,'"changed":1'),'model receives counts not filenames');
ck(json_decode($payload,true)['facts']['backup_integrity']['value']===true,'backup status typed');
$dir=DR.'/data/backups';mkdir($dir,0700);fixture('data/backups/2026-99-99.zip','invalid date');
ck(cms_diag_backup_facts(false)['backup_age_hours']['status']==='warning','invalid archive date not counted');
fixture('data/backups/'.gmdate('Y-m-d').'.zip','not a real archive');
$r=cms_diag_backup_facts(false);ck($r['backup_age_hours']['status']==='ok'&&$r['backup_integrity']['status']==='unavailable','archive age is not content verification');
if (!class_exists('ZipArchive')||!cms_sqlite_supported(cms_sqlite_version())) ck(cms_diag_backup_facts(true)['backup_integrity']['status']==='unavailable','missing verifier dependencies not a corruption claim');
else ck(cms_diag_backup_facts(true)['backup_integrity']['status']==='warning','invalid archive not verified');
$cfg=cms_diag_settings();cms_diag_save(['enabled'=>'1','source'=>'1','backup'=>'1','interval'=>'60','revision'=>$cfg['revision']]);
$r=cms_diag_run(true);ck($r['facts']['source_integrity']['status']==='ok','enabled source integrated in monitor');
$id=cms_diag_latest_id();ck($id===cms_diag_history_ids()[0],'latest lookup agrees with history order');
$path=cms_diag_path('snapshot-'.$id.'.json');file_put_contents($path,'{"schema":1}');
$r=cms_diag_run();ck($r['facts']['previous_snapshot']['status']==='warning'&&cms_diag_latest_id()!==$id,'malformed newest record does not stop monitoring');
ck(file_get_contents($path)==='{"schema":1}','malformed historical evidence retained');
ck(cms_diag_run()===null,'scheduler resumes normal interval');
$last=['scope'=>'cli','facts'=>$r['facts'],'ai_stamp'=>'a','ai_language'=>'ru','ai_status'=>'ok'];$sig=cms_diag_issue_signature($r['facts']);
ck(!cms_diag_should_analyze(false,$last,'cli',$sig,'a','ru'),'identical authorized state avoids repeated analysis');
ck(cms_diag_should_analyze(false,$last,'cli',$sig,'b','ru'),'changed permission forces fresh analysis');
ck(cms_diag_should_analyze(false,$last,'cli',$sig,'a','en'),'changed language forces fresh analysis');
ck(cms_diag_should_analyze(true,$last,'cli',$sig,'a','ru'),'manual run forces analysis');
$counts=cms_diag_status_counts(['x'=>cms_diag_fact('ok'),'y'=>cms_diag_fact('error'),'z'=>cms_diag_fact('warning'),'w'=>cms_diag_fact('unavailable')]);
ck($counts===['ok'=>1,'warning'=>1,'error'=>1,'unavailable'=>1],'summary counts');
echo "PASS: $n source integrity, privacy, backup status, history and AI refresh scenarios.\n";
