<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-backup-media-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/temp',0700,true);
register_shutdown_function(static function(): void {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
require_once $source.'/system/core/backup-selection.php';
require_once $source.'/system/core/backup-restore-plan.php';
require_once $source.'/system/core/content-pages.php';
require_once $source.'/system/core/page-document.php';
require_once $source.'/system/core/workspace-storage.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
$n=0;function bm_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function bm_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException|TypeError $e){bm_check(true,'reject');return;}throw new LogicException('Expected rejection');}
function bm_source(string $v,bool $text=true): CmsFilePreparedSource {$s=cms_file_stream_temp();try {cms_file_stream_write($s,$v);rewind($s);return CmsFilePreparedSource::prepare($s,strlen($v),$text);}finally{fclose($s);}}
function bm_export(PDO $db,array $scope): array {
    $s=cms_file_stream_temp();$db->beginTransaction();try {$m=cms_backup_export_selection($db,$s,$scope);}finally{$db->rollBack();}
    $m+=['version'=>2,'kind'=>'selection','files'=>['selection/records.jsonl'=>str_repeat('0',64)],'missing_media_count'=>0];
    rewind($s);$check=cms_backup_stream_verify($s,$m);rewind($s);return [$s,$m,$check];
}
function bm_read(PDO $db,string $address): string {return cms_transaction($db,function(PDO $db)use($address){$f=cms_media_record_open($db,$address);try{return stream_get_contents($f['stream']);}finally{fclose($f['stream']);}});}
$private=str_repeat('a',32);$page=str_repeat('b',32);
$fixture=cms_transaction($db,function(PDO $db)use($private,$page){
    cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','test',1,1)");
    cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,1,1)',[$private]);
    foreach(['shared','private-only'] as $name){$id=cms_file_record_insert_inside($db,$private,'',$name,'file');cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$private,$id]);cms_file_record_write_inside($db,$private,$id,1,1,bm_source($name),'text/plain',1000);}
    $dir=cms_media_record_folder_inside($db,'','library');$d=cms_media_record_create_inside($db,'library','selected.txt',1,bm_source('shared'),'text/plain',1000);
    cms_media_record_save_inside($db,$d['node_id'],1,1,bm_source('new bytes'),1000);
    $image=cms_media_record_create_inside($db,'library','image.png',1,bm_source('image bytes',false),'image/png',1000);
    $unrelated=cms_media_record_create_inside($db,'library','unrelated.txt',1,bm_source('unrelated'),'text/plain',1000);
    $trash=cms_media_record_folder_inside($db,'','trash-folder');$child=cms_media_record_create_inside($db,'trash-folder','child.txt',1,bm_source('trashed'),'text/plain',1000);
    cms_media_record_trash_inside($db,$trash,1,false);$replacement=cms_media_record_folder_inside($db,'','trash-folder');
    cms_page_store_inside($db,$page,0,['slug'=>'media-backup','name'=>'Fixture','title'=>'Fixture','access'=>1,'published'=>1,'sitemap'=>1,'modified'=>1,'body_json'=>cms_content_page_empty_body()]);
    $url=cms_media_url($d['address']);cms_query($db,'INSERT INTO core_media_claims VALUES(?)',[$url]);cms_query($db,"INSERT INTO core_media_references VALUES('@page',?,?,'fixture',?,0)",[$page,$page,$url]);
    return compact('dir','d','image','unrelated','trash','child','replacement','url');
});
extract($fixture);
// History uses the same address even after current page references disappear.
$historic=cms_transaction($db,function(PDO $db)use($page){
    cms_media_record_folder_inside($db,'','editor');
    $file=cms_media_record_create_inside($db,'editor','old.txt',1,bm_source('historic'), 'text/plain',1000);
    $article=cms_page_document_new('<a href="'.cms_media_url($file['address']).'">old</a>');
    $v='20261205-010000-000000-01234567';
    cms_history_append_inside($db,'page',$page,$v,json_encode(['saved'=>1,'row'=>implode('<||>',['Title','Title','','','1','no/module','1','def/template','1','',$page]),'article'=>$article],JSON_THROW_ON_ERROR),1);
    return $file;
});
[$historyStream,$hm,$hs]=bm_export($db,['page/'.$page.'/history']);
bm_check($hs['archive_attachments']===0&&$hm['external_count']>=2,'historic file is explicit external dependency');fclose($historyStream);
[$historyStream,$hm,$hs]=bm_export($db,['page/'.$page.'/history','page/'.$page.'/media']);
bm_check($hs['archive_attachments']===2,'current and historical attachments included');
$historyRaw=stream_get_contents($historyStream);rewind($historyStream);
bm_check(str_contains($historyRaw,$historic['node_id']),'historic stable ID');
$historyRecords=array_map(static fn($v)=>json_decode($v,true,32,JSON_THROW_ON_ERROR),explode("\n",rtrim($historyRaw,"\n")));
$bad= cms_file_stream_temp();$badManifest=$hm;
foreach($historyRecords as $r) {
    if($r['kind']==='row'&&$r['table']==='core_media_claims'&&$r['row']['path']===cms_media_url($historic['address'])) {--$badManifest['tables']['core_media_claims']['count'];continue;}
    cms_backup_stream_write($bad,$r);
}
rewind($bad);bm_reject(fn()=>cms_backup_stream_verify($bad,$badManifest));fclose($bad);fclose($historyStream);

$plan=cms_backup_media_plan($db,['images']);bm_check($plan['nodes']===[$dir,$image['node_id']],'image scope and ancestors');
$plan=cms_backup_media_plan($db,['trash']);bm_check($plan['nodes']===[$trash,$child['node_id']],'trash subtree only');
[$stream,$m,$stats]=bm_export($db,['page/'.$page.'/media']);
bm_check($stats['archive_attachments']===1,'one selected file');
bm_check($m['tables']['core_workspace_nodes']['count']===2&&$m['tables']['core_workspace_versions']['count']===2,'ancestors and full versions');
bm_check($m['tables']['core_file_payloads']['count']===2,'two unique payloads');
$raw=stream_get_contents($stream);rewind($stream);bm_check(!str_contains($raw,$private)&&!str_contains($raw,hash('sha256','private-only'))&&!str_contains($raw,$unrelated['node_id']),'no private workspace, unrelated file or payload');
[$external,$e,$stats2]=bm_export($db,['page/'.$page.'/definition']);bm_check($stats2['archive_attachments']===0&&$e['external_count']>0,'unrequested attachment external');
bm_check(cms_backup_restore_preview($db,$external,$e,DR)['ready_for_merge_review'],'external resolved from passed DB');
[$trashStream,$tm,$ts]=bm_export($db,['media/trash']);bm_check($ts['archive_attachments']===1&&$tm['tables']['core_workspace_nodes']['count']===2,'trash category includes descendants');
[$imageStream,$im,$is]=bm_export($db,['media/images']);bm_check($is['archive_attachments']===1&&$im['tables']['core_workspace_versions']['count']===1,'image-only stream');
// Corrupt the stream without changing its declared descriptors.
$records=array_map(static fn($v)=>json_decode($v,true,32,JSON_THROW_ON_ERROR),explode("\n",rtrim($raw,"\n")));
foreach(['private','bad-byte','missing-version'] as $bad) {
    $rows=$records;$manifest=$m;
    foreach($rows as $i=>&$r) if($r['kind']==='row') {
        if($bad==='private'&&$r['table']==='core_workspace_nodes') {$r['row']['workspace_id']=$private;break;}
        if($bad==='bad-byte'&&$r['table']==='core_file_payload_chunks') {$r['row']['data']=['base64'=>base64_encode('corrupt')];break;}
        if($bad==='missing-version'&&$r['table']==='core_workspace_versions') {unset($rows[$i]);--$manifest['tables'][$r['table']]['count'];break;}
    }unset($r);
    $s=cms_file_stream_temp();foreach($rows as $r)cms_backup_stream_write($s,$r);rewind($s);bm_reject(fn()=>cms_backup_stream_verify($s,$manifest));fclose($s);
}
cms_transaction($db,function(PDO $db)use($d,$trash,$child){cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,[$d['node_id'],$child['node_id'],$trash]);});
bm_check(!cms_backup_restore_preview($db,$external,$e,DR)['ready_for_merge_review'],'external missing denied');
bm_reject(fn()=>bm_export($db,['page/'.$page.'/media']));
$pre=cms_backup_restore_preview($db,$stream,$m,DR);bm_check($pre['ready_for_merge_review']&&$pre['absent']>0,'missing selected bytes can restore');
$count=cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$m));bm_check($count>0,'selected restore inserts records');
bm_check(bm_read($db,$d['address'])==='new bytes','restored exact head');
bm_check(cms_query($db,'SELECT count(*) FROM core_workspace_versions WHERE node_id=?',[$d['node_id']])->fetchColumn()===2,'restored prior version');
bm_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$m))===0,'repeat restore idempotent');
bm_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$trashStream,$tm))>0,'trashed folder restored with existing same-name live folder');
bm_check(cms_media_record_by_address($db,$child['address'])===null,'trash child stays hidden');
cms_transaction($db,function(PDO $db)use($trash,$replacement){cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,[$replacement]);$r=cms_query($db,'SELECT revision FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[CMS_MEDIA_WORKSPACE,$trash])->fetchColumn();cms_media_record_trash_inside($db,$trash,(int)$r,true);});
bm_check(bm_read($db,$child['address'])==='trashed','restored trash contents');
// Different revision must never overwrite the existing target.
cms_transaction($db,fn()=>cms_media_record_save_inside($db,$d['node_id'],2,1,bm_source('third'),1000));
bm_check(!cms_backup_restore_preview($db,$stream,$m,DR)['ready_for_merge_review'],'conflicting revision detected');
bm_reject(fn()=>cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$m)));
bm_check(bm_read($db,$d['address'])==='third','conflict leaves target intact');
// Category filtering works only on a transaction-owned snapshot; roll back the
// test to verify private objects and shared payloads were never deleted.
$db->beginTransaction();try {cms_backup_media_filter_inside($db,['images']);bm_check(cms_media_record_by_address($db,$image['address'])!==null&&cms_media_record_by_address($db,$d['address'])===null,'snapshot category filter');bm_check(cms_query($db,'SELECT count(*) FROM core_workspace_versions WHERE workspace_id=?',[$private])->fetchColumn()===2,'private data retained with articles');bm_check(cms_query($db,'SELECT 1 FROM core_file_payloads WHERE sha256=?',[hash('sha256','shared')])->fetchColumn()!==false,'shared bytes retained');}finally{$db->rollBack();}
bm_check(bm_read($db,$d['address'])==='third','source unchanged after snapshot rollback');
foreach([$stream,$external,$trashStream,$imageStream] as $s)fclose($s);
echo 'PASS: '.$n.' scoped media export, integrity, conflict and staged restore checks'.PHP_EOL;
