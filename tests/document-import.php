<?php
// Exercise real file and material writers with disposable database fixtures.
if(PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-document-import-'.bin2hex(random_bytes(12)));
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
require $root.'/system/core/document-import.php';
require __DIR__.'/media-record-fixture.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {
    if (!cms_sqlite_supported(cms_sqlite_version())) {fwrite(STDERR,"BLOCKED: target PDO_SQLITE required.\n");exit(1);}
    $db=fixture_media_database(DR);
}
$n=0;function di_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function di_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){di_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function di_count(PDO $db,string $sql): int {return (int)$db->query($sql)->fetchColumn();}
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
foreach(['fixture','other'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
$bytes="First\r\n\r\n<script>safe as text</script> & data";$file=fixture_media($db,'documents/source.txt',$bytes);$address=$file['address'];
$preview=static fn(string $a,string $k='fixture',int $actor=1)=>cms_document_import_preview($db,$actor,$a,$k,'en',DR);
$confirm=static fn(array $p,int $actor=1)=>cms_document_import_confirm($db,cms_document_import_ticket($p,$actor,'https://example.test',time()),$actor,DR);
$p=$preview($address);di_check($p['input']['paragraphs']===['First','<script>safe as text</script> & data'],'verified source');
di_check(di_count($db,'SELECT count(*) FROM core_content_entries')===0&&di_count($db,'SELECT count(*) FROM core_content_import_receipts')===0,'preview read only');
di_reject(fn()=>$preview($address,'fixture',2));di_reject(fn()=>$confirm($p,2));
if (in_array('--preview-only',$argv,true)) {
    fixture_media_replace($db,$address,'Changed');di_reject(fn()=>$confirm($p));
    $q=$preview($address);di_check($q['identity']===$p['identity']&&$q['digest']!==$p['digest'],'changed file, stable identity');
    cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=?',['fixture']);di_reject(fn()=>$confirm($q));
    $q=$preview($address);
    cms_transaction($db,static function(PDO $db)use($address){$row=cms_media_record_by_address($db,$address);cms_media_record_trash_inside($db,$row['node_id'],(int)$row['revision'],false);});
    di_reject(fn()=>$preview($address));di_reject(fn()=>$confirm($q));
    $pdf=fixture_media($db,'documents/source.pdf',"%PDF-1.4\nfixture\n%%EOF\n");$pa=$pdf['address'];
    di_reject(fn()=>$preview($pa));
    $source=cms_transaction($db,static fn(PDO $db)=>sps_derived_cache_descriptor(cms_media_record_by_address($db,$pa),$pa,'pdf'));
    sps_derived_cache_dir(DR,'pdf',true);$cache=sps_derived_cache_file(DR,'pdf',$source);sps_storage_atomic($cache,'PDF index text');
    $q=$preview($pa);di_check($q['method']==='pdf-index-text'&&$q['input']['paragraphs']===['PDF index text'],'revision-bound PDF derivative');
    sps_storage_atomic($cache,'Changed derivative');di_reject(fn()=>$confirm($q));
    fixture_media_replace($db,$pa,"%PDF-1.4\nnew version\n%%EOF\n");di_reject(fn()=>$preview($pa));
    di_check(di_count($db,'SELECT count(*) FROM core_content_entries')===0&&di_count($db,'SELECT count(*) FROM core_content_import_receipts')===0,'no writes during preview or rejected confirmation');
    di_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
    echo "PASS: $n document import preview-only checks (no draft creation).\n";exit;
}
if (!class_exists('DOMDocument')) {fwrite(STDERR,"BLOCKED: PHP DOM required for the full import scenario.\n");exit(1);}
$r=$confirm($p);$id=$r['entry_id'];$entry=cms_content_entry($db,$id);
di_check($r['created']&&$entry['state']==='draft'&&(int)$entry['author_id']===1,'owner-created draft');
di_check($entry['body']==="<p>First</p>\n<p>&lt;script&gt;safe as text&lt;/script&gt; &amp; data</p>",'safe escaped body');
di_check(fixture_media_read($db,$address)===$bytes,'original unchanged');
$again=$confirm($p);di_check(!$again['created']&&!$again['source_changed']&&$again['entry_id']===$id,'idempotent');
fixture_media_replace($db,$address,'Changed');di_reject(fn()=>$confirm($p));
$next=$preview($address);$r=$confirm($next);di_check(!$r['created']&&$r['source_changed']&&cms_content_entry($db,$id)['body']===$entry['body'],'changed source never overwrites');
$other=$preview($address,'other');$r=$confirm($other);di_check($r['created']&&$r['entry_id']!==$id,'independent type');
cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=?',['other']);di_reject(fn()=>$confirm($other));
$p=$preview($address);cms_transaction($db,static function(PDO $db)use($address){$row=cms_media_record_by_address($db,$address);cms_media_record_trash_inside($db,$row['node_id'],(int)$row['revision'],false);});
di_reject(fn()=>$preview($address));di_reject(fn()=>$confirm($p));
// A real PDF derivative key bound to a verified logical version. No claim
// that the search text preserves page geometry; OCR is deliberately absent.
$pdf=fixture_media($db,'documents/source.pdf',"%PDF-1.4\nfixture\n%%EOF\n");$pa=$pdf['address'];
di_reject(fn()=>$preview($pa));
$source=cms_transaction($db,static fn(PDO $db)=>sps_derived_cache_descriptor(cms_media_record_by_address($db,$pa),$pa,'pdf'));
sps_derived_cache_dir(DR,'pdf',true);$cache=sps_derived_cache_file(DR,'pdf',$source);sps_storage_atomic($cache,'PDF index text');
$p=$preview($pa);di_check($p['method']==='pdf-index-text'&&$p['input']['paragraphs']===['PDF index text'],'revision-bound PDF derivative');
sps_storage_atomic($cache,'Changed derivative');di_reject(fn()=>$confirm($p));
$p=$preview($pa);$r=$confirm($p);di_check($r['created']&&cms_content_entry($db,$r['entry_id'])['body']==='<p>Changed derivative</p>','PDF draft');
fixture_media_replace($db,$pa,"%PDF-1.4\nnew version\n%%EOF\n");di_reject(fn()=>$preview($pa));
di_check(di_count($db,'SELECT count(*) FROM core_content_entries')===3&&di_count($db,'SELECT count(*) FROM core_content_import_receipts')===3,'only reviewed drafts exist');
di_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n document import runtime checks (verified file, draft, duplicate, stale revision, rights and PDF derivative).\n";
