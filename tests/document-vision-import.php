<?php
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-vision-import-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function(){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $root.'/system/core/blocks.php';
require $root.'/system/core/site-editor/document-vision-import.php';
require __DIR__.'/media-record-fixture.php';
require __DIR__.'/pdf-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function vi_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function vi_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){vi_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function vi_count(PDO $db,string $sql): int {return (int)$db->query($sql)->fetchColumn();}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
foreach(['fixture','other'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',true);
$file=fixture_media($db,'documents/source.png',$bytes);$address=$file['address'];
$source=cms_document_vision_source($db,1,$address,true)['source'];
$blocks=[['type'=>'heading','text'=>'<script>Unsafe</script>','uncertain'=>true],['type'=>'paragraph','text'=>"First\nsecond & text",'uncertain'=>false],['type'=>'figure-caption','text'=>'Figure 1','uncertain'=>true],['type'=>'table','rows'=>[['A','"B"'],['<img src=x>','']],'uncertain'=>true]];
$document=cms_document_structure_vision_page(1,['blocks'=>$blocks]);
$result=['source'=>$source,'provider'=>'openai','model'=>'gpt-4.1','document'=>$document];
$expected="<h2>&lt;script&gt;Unsafe&lt;/script&gt;</h2>\n<p>First<br>\nsecond &amp; text</p>\n<p><em>Figure 1</em></p>\n<table><tbody><tr><td>A</td><td>&quot;B&quot;</td></tr><tr><td>&lt;img src=x&gt;</td><td></td></tr></tbody></table>";
vi_check(cms_content_import_structured_body($document)===$expected,'typed markup is escaped and ordered');
vi_check(!str_contains($expected,'<script>')&&!str_contains($expected,'<img')&&str_contains($expected,'<table>'),'no model HTML or links');
$empty=cms_document_structure_vision_page(1,['blocks'=>[]]);
vi_check(cms_content_import_structured_body($empty)==='','empty candidate');
$blank=cms_document_structure_vision_page(1,['blocks'=>[['type'=>'table','rows'=>[['',' ']],'uncertain'=>true]]]);
vi_check(cms_content_import_structured_body($blank)==='','empty table is not meaningful text');
foreach([null,[],array_replace($document,['html'=>'x']),array_replace($document,['schema'=>2]),array_replace($document,['pages'=>[['number'=>1,'blocks'=>[['type'=>'paragraph','text'=>'x','uncertain'=>false,'html'=>'x']]]]])] as $bad) vi_reject(fn()=>cms_content_import_structured_body($bad));
$id=cms_document_vision_archive_save($db,1,$result,1000)['id'];
$emptyId=cms_document_vision_archive_save($db,1,array_replace($result,['document'=>$empty]),1001)['id'];
$secondId=cms_document_vision_archive_save($db,1,array_replace($result,['model'=>'gpt-4.1-mini']),1002)['id'];
$preview=static fn(string $id,string $key='fixture',int $actor=1,string $locale='en')=>cms_document_vision_import_preview($db,$actor,$id,$key,$locale);
$origin='https://example.test';$now=100;
$ticket=static fn(array $p)=>cms_document_vision_import_ticket($p,1,$origin,$now);
$confirm=static fn($t,$id,$token,$review='1',$actor=1,$o='https://example.test',$at=101)=>cms_document_vision_import_confirm($db,$actor,$o,$t,$id,$token,$review,$at);
$p=$preview($id);$q=$preview($secondId);$t=$ticket($p);
vi_check($p['input']['document']===$document&&$p['input']['title']==='source.png #1','projection preserves original reviewed structure');
vi_check($p['identity']===$q['identity']&&$p['digest']!==$q['digest'],'repeated recognition retains one logical import identity');
vi_check($preview($id,'other')['identity']!==$p['identity'],'independent target type');
vi_check($preview($id,'fixture',1,'ru')['digest']!==$p['digest'],'locale bound to review');
vi_check(!isset($t['input'],$t['result'])&&!str_contains(json_encode($t),'Unsafe'),'no recognized content in session ticket');
vi_reject(fn()=>$preview($emptyId));vi_reject(fn()=>$preview($id,'fixture',2));vi_reject(fn()=>$preview(str_repeat('f',64)));
vi_reject(fn()=>cms_document_vision_import_ticket($p,1,'http://example.test',100));
foreach([[$t,$id,null],[$t,$id,str_repeat('f',64)],[$t,$secondId,$t['token']],[$t,$id,$t['token'],'0'],[$t,$id,$t['token'],true],[$t,$id,$t['token'],'1',2],[$t,$id,$t['token'],'1',1,'https://other.test'],[$t,$id,$t['token'],'1',1,'http://example.test'],[$t,$id,$t['token'],'1',1,$origin,1000]] as $args) vi_reject(fn()=>$confirm(...$args));
vi_reject(fn()=>cms_content_import_draft($db,'fixture',str_repeat('a',64),$id,$p['input']+['paragraphs'=>['text']]));
vi_reject(fn()=>cms_content_import_draft($db,'fixture',str_repeat('a',64),$id,array_replace($p['input'],['document'=>$empty])));
vi_check(vi_count($db,'SELECT count(*) FROM core_content_entries')===0&&vi_count($db,'SELECT count(*) FROM core_content_import_receipts')===0,'preview and rejected confirmation do not write');
cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=?',['fixture']);vi_reject(fn()=>$confirm($t,$id,$t['token']));
$p=$preview($id);$t=$ticket($p);cms_query($db,'UPDATE core_content_types SET enabled=0 WHERE type_key=?',['fixture']);vi_reject(fn()=>$confirm($t,$id,$t['token']));
cms_query($db,'UPDATE core_content_types SET enabled=1 WHERE type_key=?',['fixture']);
$gone=$ticket($preview($secondId));cms_document_vision_archive_delete($db,1,$secondId);vi_reject(fn()=>$confirm($gone,$secondId,$gone['token']));
$p=$preview($id);$t=$ticket($p);cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);vi_reject(fn()=>$confirm($t,$id,$t['token']));cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
// A real PDF source with a historical raster receipt remains importable
// without the derived cache, provided the actual source version is current.
$pdf=fixture_media($db,'documents/source.pdf',cms_test_pdf_fixture());$pa=$pdf['address'];
$row=cms_transaction($db,static fn(PDO $db)=>cms_media_record_by_address($db,$pa));
$pdfSource=['address'=>$pa,'name'=>$row['name'],'mime'=>$row['mime'],'bytes'=>(int)$row['bytes'],'version'=>(int)$row['head_version'],'revision'=>(int)$row['revision'],'sha256'=>$row['sha256'],'page'=>1,
    'raster'=>['width'=>1,'height'=>1,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)]];
$pdfResult=array_replace($result,['source'=>$pdfSource]);$pdfId=cms_document_vision_archive_save($db,1,$pdfResult,1003)['id'];
$pp=$preview($pdfId);vi_check($pp['input']['document']===$document&&$pp['identity']!==$p['identity']&&!is_dir(sps_derived_cache_dir(DR,'pdf-raster')),'current PDF import does not require raster cache');
$pt=$ticket($pp);fixture_media_replace($db,$pa,cms_test_pdf_fixture());vi_reject(fn()=>$confirm($pt,$pdfId,$pt['token']));vi_reject(fn()=>$preview($pdfId));
vi_check(cms_document_vision_archive_open($db,1,$pdfId)['result']===$pdfResult,'stale source remains readable in archive');
$canWrite=class_exists('DOMDocument');
if (!$canWrite) {
    try {$confirm($t,$id,$t['token']);throw new LogicException('Missing DOM accepted.');}
    catch(RuntimeException $e) {vi_check(str_contains($e->getMessage(),'PHP DOM'),'ordinary editor validator fails closed');}
    vi_check(vi_count($db,'SELECT count(*) FROM core_content_entries')===0&&vi_count($db,'SELECT count(*) FROM core_content_import_receipts')===0,'failed write rolls back import receipt');
}
if (in_array('--preview-only',$argv,true)) {
    fixture_media_replace($db,$address,$bytes);vi_reject(fn()=>$confirm($t,$id,$t['token']));vi_reject(fn()=>$preview($id));
    vi_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
    echo "PASS: $n recognition import preview, review and fail-closed checks (no successful draft write).\n";exit;
}
if (!$canWrite) {fwrite(STDERR,"BLOCKED: PHP DOM required for full import scenario.\n");exit(1);}
$r=$confirm($t,$id,$t['token']);$entry=cms_content_entry($db,$r['entry_id']);
vi_check($r['created']&&$entry['state']==='draft'&&$entry['body']===$expected&&(int)$entry['author_id']===1,'structured draft in ordinary editor');
vi_check(cms_content_import_for_entry($db,$r['entry_id'])['evidence_sha256']===$id,'private archive digest retained as evidence');
$again=$confirm($t,$id,$t['token']);vi_check(!$again['created']&&!$again['source_changed']&&$again['entry_id']===$r['entry_id'],'duplicate creates no draft');
$nextId=cms_document_vision_archive_save($db,1,array_replace($result,['model'=>'gpt-4.1-mini']),1004)['id'];$next=$ticket($preview($nextId));
$again=$confirm($next,$nextId,$next['token']);vi_check(!$again['created']&&$again['source_changed']&&$again['entry_id']===$r['entry_id'],'another candidate never overwrites existing draft');
vi_check(cms_content_entry($db,$r['entry_id'])['body']===$expected&&vi_count($db,'SELECT count(*) FROM core_content_entries')===1,'draft body unchanged');
cms_document_vision_archive_delete($db,1,$id);vi_check(cms_content_entry($db,$r['entry_id'])['body']===$expected,'deleting archive does not remove imported draft');
vi_check(fixture_media_read($db,$address)===$bytes&&$db->query('PRAGMA foreign_key_check')->fetch()===false,'original and foreign keys');
echo "PASS: $n recognition import checks including successful draft write and repeat import.\n";
