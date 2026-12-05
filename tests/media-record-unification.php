<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/media-records.php';
require_once dirname(__DIR__).'/system/core/workspace-storage.php';
require_once dirname(__DIR__).'/system/storage/media-access.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$n=0;
function mru_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function mru_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException $e){mru_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function mru_source(string $value,bool $text=true): CmsFilePreparedSource {$s=cms_file_stream_temp();try {cms_file_stream_write($s,$value);rewind($s);return CmsFilePreparedSource::prepare($s,strlen($value),$text);}finally{fclose($s);}}
function mru_count(PDO $db,string $sql,array $args=[]): int {return (int)cms_query($db,$sql,$args)->fetchColumn();}
$private=str_repeat('a',32);
cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'user1','u1@example.test','fixture',1,1)");
cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,1,1)',[$private]);
$bytes='Привет, CMS';$source=mru_source($bytes);
$m=cms_transaction($db,function(PDO $db) use($private,$source): array {
    $personal=cms_file_record_insert_inside($db,$private,'','notes.txt','file');
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$private,$personal]);
    cms_file_record_write_inside($db,$private,$personal,1,1,$source,'text/plain',1000);
    $dir=cms_media_record_folder_inside($db,'','library');
    $nested=cms_media_record_folder_inside($db,'library','nested');
    $doc=cms_media_record_create_inside($db,'library/nested','readme.txt',1,$source,'text/plain',1000);
    $controlled=cms_media_record_folder_inside($db,'','editor');
    $secret=cms_media_record_create_inside($db,'editor','draft.txt',1,$source,'text/plain',1000);
    mru_check($doc['node_id']!==$personal&&$secret['node_id']!==$doc['node_id'],'logical identities distinct');
    mru_check(mru_count($db,'SELECT count(*) FROM core_file_payloads')===1,'same payload across both domains');
    mru_check(mru_count($db,'SELECT count(*) FROM core_workspace_versions')===3,'independent versions');
    mru_check(mru_count($db,'SELECT count(*) FROM core_media_claims WHERE path=?',[cms_media_url($secret['address'])])===1,'controlled claim');
    mru_check(mru_count($db,'SELECT count(*) FROM core_media_claims WHERE path=?',[cms_media_url($doc['address'])])===0,'unclaimed library file');
    mru_check(cms_media_record_by_path($db,'library/nested/readme.txt')['node_id']===$doc['node_id'],'path resolves shared node');
    mru_check(cms_media_record_by_address($db,$doc['address'])['node_id']===$doc['node_id'],'stable address');
    mru_check(cms_media_record_by_address($db,$personal.'.txt')===null,'private id cannot resolve as media');
    mru_check(cms_media_record_by_address($db,$doc['node_id'].'.pdf')===null,'wrong extension');
    mru_check(cms_media_record_by_address($db,'library/nested/readme.txt')===null,'no disk path fallback');
    $batch=cms_media_records_by_addresses($db,[$doc['address'],$secret['address'],$personal.'.txt',$doc['node_id'].'.pdf',$doc['address']]);
    mru_check(count($batch)===2&&$batch[$doc['address']]['controlled_root']===false&&$batch[$secret['address']]['controlled_root']===true,'batch current descriptors and controlled roots');
    mru_check(sps_media_access_flags($secret['address'],[],$batch[$secret['address']])===['allowed'=>false,'controlled'=>true],'missing controlled claim fails closed');
    mru_check(sps_media_access_flags($doc['address'],[],$batch[$doc['address']])===['allowed'=>true,'controlled'=>false],'unclaimed live library file');
    mru_check(sps_media_access_flags($doc['address'],[cms_media_url($doc['address'])=>false],$batch[$doc['address']])===['allowed'=>false,'controlled'=>true],'private durable claim');
    mru_check(sps_media_access_flags($secret['address'],[cms_media_url($secret['address'])=>true],$batch[$secret['address']])===['allowed'=>true,'controlled'=>true],'eligible controlled reference');
    mru_check(sps_media_access_flags($personal.'.txt',[cms_media_url($personal.'.txt')=>true],null)===['allowed'=>false,'controlled'=>true],'reference cannot grant missing or private workspace bytes');
    mru_reject(fn()=>cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[CMS_MEDIA_WORKSPACE,$dir]));
    mru_reject(fn()=>cms_query($db,"UPDATE core_workspaces SET state='archived' WHERE workspace_id=?",[CMS_MEDIA_WORKSPACE]));
    mru_reject(fn()=>cms_file_record_version_target($db,$private,$personal,2,1,'application/pdf'));
    mru_reject(fn()=>cms_media_record_create_inside($db,'library/nested','wrong.pdf',1,$source,'text/plain',1000));
    mru_check(count(cms_media_record_children($db,$dir))===1,'children query');
    cms_media_record_move_inside($db,$dir,1,'','renamed');
    mru_check(cms_media_record_by_path($db,'library/nested/readme.txt')===null,'retired human path');
    mru_check(cms_media_record_by_path($db,'renamed/nested/readme.txt')['node_id']===$doc['node_id'],'folder move');
    mru_check(cms_media_record_by_address($db,$doc['address'])['node_id']===$doc['node_id'],'folder rename preserves link');
    cms_media_record_move_inside($db,$doc['node_id'],1,'editor','renamed.txt');
    mru_check(cms_media_record_address(cms_media_record_by_address($db,$doc['address']))===$doc['address'],'file move preserves link');
    mru_check(mru_count($db,'SELECT count(*) FROM core_media_claims WHERE path=?',[cms_media_url($doc['address'])])===1,'move into controlled scope claims stable identity');
    cms_media_record_move_inside($db,$doc['node_id'],2,'renamed/nested','again.txt');
    mru_check(mru_count($db,'SELECT count(*) FROM core_media_claims WHERE path=?',[cms_media_url($doc['address'])])===1,'claim persists leaving controlled scope');
    mru_reject(fn()=>cms_media_record_move_inside($db,$doc['node_id'],1,'','stale.txt'));
    mru_reject(fn()=>cms_media_record_move_inside($db,$doc['node_id'],3,'','bad.pdf'));
    mru_reject(fn()=>cms_media_record_move_inside($db,$dir,2,'renamed/nested','cycle'));
    $f=cms_media_record_open($db,$doc['address']);try {mru_check(stream_get_contents($f['stream'])==='Привет, CMS','verified stream');}finally{fclose($f['stream']);}
    $next=cms_media_record_save_inside($db,$doc['node_id'],3,1,mru_source('new'),1000);
    mru_check($next['version']===2&&$next['revision']===4&&$next['changed'],'shared version CAS');
    mru_check(!cms_media_record_save_inside($db,$doc['node_id'],4,1,mru_source('new'),1000)['changed'],'no-op does not add version');
    mru_reject(fn()=>cms_media_record_save_inside($db,$doc['node_id'],3,1,mru_source('old'),1000));
    cms_media_record_trash_inside($db,$nested,1,false);
    mru_check(cms_media_record_by_address($db,$doc['address'])===null,'deleted ancestor hides file');
    $batch=cms_media_records_by_addresses($db,[$doc['address'],$secret['address']]);
    mru_check(count($batch)===1&&isset($batch[$secret['address']]),'batch excludes descendants of trash');
    mru_check(cms_media_record_by_path($db,'renamed/nested/again.txt')===null,'deleted subtree hidden by path');
    cms_media_record_trash_inside($db,$nested,2,true);
    mru_check(cms_media_record_by_address($db,$doc['address'])['head_version']===2,'restore keeps versions and link');
    cms_workspace_verify_storage($db);mru_check(true,'shared payload integrity');
    return $doc;
});
// A failed creation must not retain an orphan node or payload.
$before=mru_count($db,'SELECT count(*) FROM core_workspace_nodes');
mru_reject(fn()=>cms_transaction($db,fn(PDO $db)=>cms_media_record_create_inside($db,'','large.txt',1,mru_source('over'),'text/plain',1)));
mru_check($before===mru_count($db,'SELECT count(*) FROM core_workspace_nodes'),'rollback failed create');
mru_check(mru_count($db,'SELECT count(*) FROM core_file_payloads')===2,'rollback preserves payload count');
mru_check($db->query('PRAGMA foreign_key_check')->fetchAll()===[],'FK integrity');
echo 'PASS: '.$n.' media file unification checks'.PHP_EOL;
