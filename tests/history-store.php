<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-history-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
require_once $source.'/system/editor-drafts.php';
require_once $source.'/system/core/content.php';
require_once $source.'/system/core/content-history-view.php';
require_once $source.'/system/core/site-editor/history.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function hs_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function hs_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|LogicException|JsonException $e){hs_check(true,'rejected');return;}throw new LogicException('Invalid history operation accepted.');}
function hs_encode(array $v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$a=str_repeat('a',32);$b=str_repeat('b',32);$entry='c-'.$a;$other='c-'.$b;
$db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
foreach([$entry,$other] as $id) cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Title','Body','en','draft',0,1,1)",[$id]);
// Actual domain snapshot capture and immutable append.
$tx(fn()=>cms_content_history_append($db,$entry));
$tx(function()use($db,$entry) {cms_revision_record_write_inside($db,'material',['entry_id'=>$entry],1,['title'=>'Second','updated_at'=>2]);cms_content_history_append($db,$entry);});
$tx(fn()=>cms_content_history_append($db,$other));
hs_check(cms_history_count($db,'material',$entry)===2&&cms_history_count($db,'material',$other)===1,'material catalogue isolation');
hs_check(array_column(cms_history_list($db,'material',$entry),'version')===[2,1],'numeric history order');
hs_check(cms_history_list($db,'material',$entry,1,1)===[['version'=>1,'saved'=>1]],'metadata pagination');
$pair=cms_content_history_pair($db,$entry,2,'previous');
hs_check($pair['target']===1&&cms_content_history_decode($pair['snapshot'],$entry,2)['entry']['title']==='Second','current material comparison');
hs_check(cms_content_history_decode($pair['other'],$entry,1)['entry']['title']==='Title','previous material comparison');
hs_check(cms_content_history_decode($pair['other'],$other,1)===null,'material identity mismatch');
hs_check(cms_history_read_raw($db,'material',$entry,999)===null,'missing revision');
hs_reject(fn()=>$tx(fn()=>cms_content_history_append($db,$entry)));
hs_check(cms_history_count($db,'material',$entry)===2,'immutable duplicate');
foreach(['../x','c-'.str_repeat('g',32),str_repeat('a',32)] as $id) hs_reject(fn()=>cms_history_scope('material',$id));
hs_reject(fn()=>cms_history_key('material',$entry,'2'));hs_reject(fn()=>cms_history_key('page',$a,'../other'));hs_reject(fn()=>cms_history_scope('other',$a));
// Use real authored page writer, not a second fake history implementation.
$pageFields=['slug'=>'fixture','name'=>'Fixture','title'=>'Fixture','access'=>1,'published'=>1,'sitemap'=>1,'modified'=>1,'body_json'=>sps_article_bytes(sps_article_empty(''))];
$tx(fn()=>cms_page_store_document_inside($db,$a,0,$pageFields,null));
$old=cms_query($db,'SELECT * FROM core_page_document_rows WHERE uid=?',[$a])->fetch();
$record=sps_article_decode($old['body_json']);$record['summary']='Second summary';
$tx(fn()=>cms_page_store_document_inside($db,$a,1,['body_json'=>sps_article_bytes($record),'modified'=>2],$old));
$current=cms_query($db,'SELECT * FROM core_page_document_rows WHERE uid=?',[$a])->fetch();$doc=sps_article_decode($current['body_json']);$version=$doc['history_version'];
hs_check($doc['history_id']===$a&&cms_history_count($db,'page',$a)===1,'page retains lineage');
$key=cms_history_key('page',$a,$version);$address=cms_store_address(DR.'/data/history/'.$key);
$raw=cms_store_read($address,$db);$saved=cms_history_decode('page',$a,$version,$raw);
hs_check($saved['article']['summary']===''&&$saved['article']['source_html']==='','page original snapshot');
$pageHistoryRow=cms_query($db,"SELECT kind,subject,version,snapshot,created_at FROM core_history_snapshots WHERE kind='page' AND subject=? AND version=?",[$a,$version])->fetch();
cms_history_backup_validate_row('core_history_snapshots',$pageHistoryRow);hs_check(true,'selected page history valid');
foreach([['subject'=>$b],['version'=>'wrong.dat'],['kind'=>'template'],['version'=>2],['created_at'=>-1],['snapshot'=>'{}']] as $bad)
    hs_reject(fn()=>cms_history_backup_validate_row('core_history_snapshots',array_replace($pageHistoryRow,$bad)));
hs_reject(fn()=>cms_history_backup_validate_row('core_records',['space'=>'history','record_key'=>$key]));
$materialHistory=cms_query($db,"SELECT kind,subject,version,snapshot,created_at FROM core_history_snapshots WHERE kind='material' AND subject=? AND version=2",[$entry])->fetch();
cms_history_backup_validate_row('core_history_snapshots',$materialHistory);hs_check(true,'selected material history valid');
hs_reject(fn()=>cms_history_backup_validate_row('core_history_snapshots',array_replace($materialHistory,['subject'=>$other])));

hs_check(cms_history_list($db,'page',$a)[0]['version']===$version&&cms_history_read_raw($db,'page',$b,$version)===null,'page catalogue scope');
hs_reject(fn()=>$tx(fn()=>cms_history_append_inside($db,'page',$b,$version,$raw,time())));
hs_reject(fn()=>$tx(fn()=>cms_history_append_inside($db,'page',$a,$version,$raw,time())));
hs_reject(fn()=>$tx(fn()=>cms_store_write_inside($db,$address,$raw)));
hs_reject(fn()=>cms_store_delete($address));
// Restoring the snapshot goes through the normal live document writer.
$tx(fn()=>cms_page_store_document_inside($db,$a,2,['body_json'=>sps_article_bytes($saved['article']),'modified'=>3],$current));
$restored=cms_query($db,'SELECT * FROM core_page_document_rows WHERE uid=?',[$a])->fetch();
hs_check(sps_article_decode($restored['body_json'])['summary']===''&&$restored['revision']===3&&cms_history_count($db,'page',$a)===2,'restore appends new snapshot');
hs_reject(fn()=>$tx(function()use($db,$a,$restored){$next=sps_article_decode($restored['body_json']);$next['summary']='rollback';cms_page_store_document_inside($db,$a,3,['body_json'=>sps_article_bytes($next)],$restored);throw new DomainException('rollback');}));
hs_check(cms_history_count($db,'page',$a)===2&&cms_query($db,'SELECT body_json FROM core_page_document_rows WHERE uid=?',[$a])->fetchColumn()===$restored['body_json'],'page history rollback');
$dir=sps_private_area('editor-drafts');
$ctx=static fn(string $id)=>sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/'.$id.'.php','base'=>str_repeat('c',64)]);
$one=$ctx('page');$two=$ctx('search');$material=sps_editor_draft_context(['kind'=>'material','mode'=>'edit','id'=>'fixture:'.$entry,'base'=>'1:2:0']);
$page=sps_editor_draft_context(['kind'=>'page','mode'=>'edit','id'=>'fixture','base'=>str_repeat('e',64)]);
$load=static fn(array $context)=>sps_editor_draft_read_at($dir.'/'.sps_editor_draft_key($context).'.json',$context,$db);
$write=static fn(array $changes,bool $live=false)=>sps_editor_draft_lock(true,static fn($dir)=>cms_transaction($db,static fn(PDO $db)=>sps_editor_draft_write_inside($db,$dir,$changes,$live)));
$drop=static fn(array $context,string $revision,bool $base=false)=>sps_editor_draft_lock(true,static fn($dir)=>cms_transaction($db,static fn(PDO $db)=>sps_editor_draft_drop_inside($db,$dir,$context,$revision,$base)));
$k1=sps_editor_draft_key($one);$k2=sps_editor_draft_key($two);$km=sps_editor_draft_key($material);$kp=sps_editor_draft_key($page);
$initial=$write([[$one,['source'=>['one']], ''],[$two,['source'=>['two']], ''],[$material,['title'=>['Material']], ''],[$page,['editor'=>['Page']], '']],true);
hs_check(count($initial)===4&&$load($one)['revision']===$initial[$k1]['revision']&&$load($page)['draft']['data']===['editor'=>['Page']],'all editor contexts share writer');
hs_check($write([[$one,['source'=>['one']],$initial[$k1]['revision']]])[$k1]===$initial[$k1],'no-op revision and time');
hs_reject(fn()=>$write([[$one,['source'=>['one new']],$initial[$k1]['revision']],[$two,['source'=>['two new']],'']]));
hs_check($load($one)['revision']===$initial[$k1]['revision']&&cms_history_count($db,'template',$k1)===0,'batch preflight before archive');
$next=$write([[$one,['source'=>['one new']],$initial[$k1]['revision']],[$two,['source'=>['two new']],$initial[$k2]['revision']]]);
$oneRaw=cms_history_read_raw($db,'template',$k1,$initial[$k1]['revision']);
hs_check(cms_history_token($oneRaw)===$initial[$k1]['revision']&&sps_editor_draft_decode($oneRaw,$one)['draft']['data']===['source'=>['one']],'template archive exact bytes');
hs_check(cms_history_list($db,'template',$k2)[0]['version']===$initial[$k2]['revision']&&cms_history_read_raw($db,'template',$k2,$initial[$k1]['revision'])===null,'template scopes independent');
hs_reject(fn()=>$tx(fn()=>cms_history_append_inside($db,'template',$k2,$initial[$k1]['revision'],$oneRaw,time())));
hs_reject(fn()=>$tx(fn()=>cms_history_append_inside($db,'template',$k1,str_repeat('f',64),$oneRaw,time())));
$tx(fn()=>cms_history_append_inside($db,'template',$k1,$initial[$k1]['revision'],$oneRaw,time()));
hs_check(cms_history_count($db,'template',$k1)===1,'idempotent template snapshot retry');
hs_reject(fn()=>$drop($one,$initial[$k1]['revision']));
hs_reject(fn()=>$drop(array_replace($one,['base'=>str_repeat('d',64)]),$next[$k1]['revision'],true));
$drop($one,$next[$k1]['revision']);hs_check($load($one)['draft']===null&&cms_history_count($db,'template',$k1)===2,'discard archives template');
$new=$write([[$one,sps_editor_draft_decode($oneRaw,$one)['draft']['data'],'']]);
hs_check($new[$k1]['revision']!==$initial[$k1]['revision']&&$load($one)['draft']['data']===['source'=>['one']],'restoring template creates fresh draft');
$old=$load($two);hs_reject(fn()=>$tx(function()use($db,$dir,$two,$old){sps_editor_draft_write_inside($db,$dir,[[$two,['source'=>['rollback']],$old['revision']]]);throw new DomainException('rollback');}));
hs_check($load($two)===$old&&cms_history_count($db,'template',$k2)===1,'atomic template archive and draft rollback');
$templateAddress=sps_editor_template_history_path($two,$initial[$k2]['revision']);
$templateHistoryRow=cms_query($db,"SELECT kind,subject,version,snapshot,created_at FROM core_history_snapshots WHERE kind='template' AND subject=? AND version=?",[$k2,$initial[$k2]['revision']])->fetch();
hs_reject(fn()=>cms_history_backup_validate_row('core_history_snapshots',$templateHistoryRow));
$priorOne=$load($one);$priorTwo=$load($two);
cms_query($db,"INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('template',?,?,'{}',1)",[$k2,$priorTwo['revision']]);
hs_reject(fn()=>$write([[$one,['source'=>['must roll back']],$priorOne['revision']],[$two,['source'=>['collision']],$priorTwo['revision']]]));
hs_check($load($one)===$priorOne&&$load($two)===$priorTwo&&cms_history_count($db,'template',$k1)===2,'second archive failure rolls back first mutation and snapshot');
cms_query($db,"DELETE FROM core_history_snapshots WHERE kind='template' AND subject=? AND version=?",[$k2,$priorTwo['revision']]);

// Material's live revision check is in the transaction, not only the HTTP handler.
$tx(fn()=>cms_revision_record_write_inside($db,'material',['entry_id'=>$entry],2,['title'=>'Third']));
hs_reject(fn()=>$write([[$material,['title'=>['stale']],$initial[$km]['revision']]],true));
hs_check($load($material)['revision']===$initial[$km]['revision'],'stale material recoverable without overwriting');
$drop($material,$initial[$km]['revision']);$drop($page,$initial[$kp]['revision']);
hs_check($load($material)['draft']===null&&$load($page)['draft']===null&&cms_history_count($db,'material',$entry)===2,'draft discard does not mutate published history');
$draftAddress=cms_store_address($dir.'/'.$k1.'.json');hs_reject(fn()=>$tx(fn()=>cms_store_write_inside($db,$draftAddress,'{}')));hs_reject(fn()=>cms_store_delete($draftAddress));
$shadow=$dir.'/'.$k2.'.json';mkdir($shadow);hs_reject(fn()=>$load($two));rmdir($shadow);
hs_check($load($two)===$old,'shadow rejected without data loss');
hs_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n shared snapshot, real page writer, draft CAS and rollback checks.\n";
