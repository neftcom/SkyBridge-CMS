<?php
// Exercise the real writer, ownership invariants, search and selected restore.
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/system/core/db.php';
require_once DR.'/system/core/content-pages.php';
require_once DR.'/system/core/search.php';
require_once DR.'/system/core/backup-selection.php';
require_once DR.'/system/core/backup-restore-plan.php';
trait CurrentDocumentCounter {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class CurrentDocumentPDO extends CmsFixturePDO {use CurrentDocumentCounter;}$db=new CurrentDocumentPDO();
} else {
    class CurrentDocumentPDO extends PDO {use CurrentDocumentCounter;}
    $db=new CurrentDocumentPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
$n=0;function cd_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function cd_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){cd_check(true,'reject');return;}throw new RuntimeException('Unexpected acceptance');}
function cd_id(int $i): string {return sprintf('%032x',$i);}
function cd_page(PDO $db,int $i,bool $bound=false,array $override=[]): string {
    $uid=cd_id($i);$title=$bound?'':'Page '.$i;
    cms_page_store_inside($db,$uid,0,$override+['slug'=>'page-'.$i,'name'=>$title,'title'=>$title,'access'=>1,'published'=>1,'sitemap'=>1,'modified'=>1]+($bound?[]:['body_json'=>cms_content_page_empty_body()]),$bound);
    return $uid;
}
function cd_entry(PDO $db,string $type='fixture',array $override=[]): string {
    return cms_content_insert_object($db,$type,null,$override+['title'=>'Material','body'=>'Text','locale'=>'en','state'=>'published']);
}
$uid=cd_id(1);$bound=cd_id(500);$id=$reply=null;
cms_transaction($db,function(PDO $db) use(&$id,&$reply,$bound): void {
    foreach(['fixture','private'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
    cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'");
    cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'reader','reader@example.test','test',1,1)");
    cd_page($db,1);cd_page($db,500,true);$id=cd_entry($db);
    $reply=cd_entry($db,'fixture',['title'=>'','body'=>'Reply','thread_id'=>$id,'reply_no'=>1]);
    cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$bound,$id]);
});
$one=static fn(string $sql,array $args=[])=>cms_query($db,$sql,$args)->fetchColumn();
cd_check((int)$one("SELECT count(*) FROM pragma_table_info('core_pages') WHERE name='body_json'")===0,'page body removed');
cd_check((int)$one("SELECT count(*) FROM pragma_table_info('core_content_entries') WHERE name='body'")===0,'entry body removed');
cd_check((int)$one('SELECT count(*) FROM core_content_documents')===3,'ordinary page + root + reply, no bound placeholder');
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$uid])===cms_content_page_empty_body(),'page body');
cd_check($one('SELECT body FROM core_material_document_rows WHERE entry_id=?',[$reply])==='Reply','reply body');
cd_check($one('SELECT body_json FROM core_page_document_rows WHERE uid=?',[$bound])===null,'bound projection');
cd_reject(fn()=>cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$bound,cms_content_page_empty_body()]));
cd_reject(fn()=>cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[cd_id(900),'{}']));
cd_reject(fn()=>cms_query($db,'DELETE FROM core_content_documents WHERE subject=?',[$id]));
cd_reject(fn()=>cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',['',$reply]));
cd_reject(fn()=>cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',['not-json',$uid]));
cd_reject(fn()=>cms_query($db,'UPDATE core_content_documents SET subject=? WHERE subject=?',[cd_id(900),$uid]));
cd_reject(fn()=>cms_transaction($db,fn()=>cd_page($db,900,true)));
$write=static fn($kind,$identity,$rev,$fields)=>cms_transaction($db,fn()=>cms_revision_record_write_inside($db,$kind,$identity,$rev,$fields));
$body=json_decode(cms_content_page_empty_body(),true);$body['source_html']='<p>Changed</p>';$body=json_encode($body,JSON_THROW_ON_ERROR);
$write('page',['uid'=>$uid],1,['body_json'=>$body]);
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$uid])===$body,'page shared writer');
cd_reject(fn()=>$write('page',['uid'=>$uid],1,['body_json'=>'{}']));
cd_reject(fn()=>$write('page',['uid'=>$bound],1,['body_json'=>'{}']));
cd_check((int)$one('SELECT revision FROM core_pages WHERE uid=?',[$bound])===1,'bound CAS rejected before metadata update');
$write('material',['entry_id'=>$id],1,['body'=>'Changed material']);
cd_reject(fn()=>$write('material',['entry_id'=>$id],1,['body'=>'Stale']));
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$id])==='Changed material','material CAS');
$write('material',['entry_id'=>$reply],1,['title'=>'','body'=>'Changed reply']);
cd_reject(fn()=>$write('material',['entry_id'=>$reply],2,['body'=>'']));
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$reply])==='Changed reply'&&(int)$one('SELECT revision FROM core_content_entries WHERE entry_id=?',[$reply])===2,'reply rollback');
$plan=implode(' ',array_column($db->query('EXPLAIN QUERY PLAN SELECT body FROM core_content_documents WHERE subject=\''.$uid.'\'')->fetchAll(),'detail'));
cd_check(str_contains($plan,'PRIMARY KEY (subject=?)'),'indexed document lookup');
// Actual authenticated search query versus previous scalar ACL orchestration.
$GLOBALS['cms_host']=['primary'=>true,'origin'=>'https://example.test','locale'=>'en'];$_GET=[];$_COOKIE=[];
cms_transaction($db,function(PDO $db): void {
    foreach([501,502,503] as $i) cd_page($db,$i,true);
    $e=cd_entry($db,'private');cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[cd_id(501),$e]);
    $e=cd_entry($db,'fixture',['state'=>'draft']);cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[cd_id(502),$e]);
    $e=cd_entry($db,'fixture');cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[cd_id(503),$e]);
    cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[cd_id(503)]);
});
$measure=[];$last=1;
foreach([20,100,401] as $count) {
    cms_transaction($db,function(PDO $db) use($last,$count): void {for($i=$last+1;$i<=$count;++$i) cd_page($db,$i);});$last=$count;
    // Warm identical fixed policy lookup on both paths.
    $policy=cms_function_policy($db);$db->reads=0;$old=[];
    $sql='SELECT p.uid,p.slug,p.name,p.title,p.description,p.modified,p.body_json,cp.entry_id,'.cms_search_section_mode_sql($db).' FROM core_page_document_rows p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid'.CMS_SEARCH_SECTION_JOIN.' WHERE p.published=1 AND p.module=\'no/module\' AND '.cms_search_page_access_sql($db,1).' ORDER BY p.position,p.uid';
    foreach(cms_query($db,$sql,[cms_site_section_host_key()]) as $p) if(cms_search_section_allowed($p,$policy)&&cms_content_page_scope_allowed($db,$p['uid'],1)) $old[]=$p;
    $before=$db->reads;$db->reads=0;$actual=iterator_to_array(cms_search_page_rows(1,null,$db),false);$after=$db->reads;
    cd_check($actual===$old,'search row equality');
    cd_check(count($actual)===$count+1,'denied routes absent');
    cd_check($before===$count+4&&$after===2,'search query budget '.$before.'->'.$after);
    $measure[]="$count ordinary + 1 permitted typed: $before->$after";
}
// Actual selected row stream includes the payloads once, omits generated FKs,
// and can restore an ordinary page and a typed page with material/reply.
$db->exec('CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER)');
$db->exec('CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY)');
cms_query($db,'INSERT INTO backup_entries VALUES(?,7)',[$id]);foreach([$uid,$bound] as $p) cms_query($db,'INSERT INTO backup_pages VALUES(?)',[$p]);
$specs=cms_backup_table_specs();$stream=fopen('php://temp','w+b');$tables=[];
foreach(['core_content_entries','core_content_publications','core_pages','core_content_pages','core_content_documents'] as $table) $tables[$table]=cms_backup_emit_table($db,$stream,$table,$specs[$table],[],'@content');
cd_check($tables['core_content_documents']['count']===3&&$tables['core_content_documents']['columns']===['subject','body'],'exact document stream');
cd_check($tables['core_pages']['count']===2&&!in_array('binding_uid',$tables['core_pages']['columns'],true),'no generated page binding exported');
cd_check($tables['core_content_entries']['count']===2,'root and reply selected');
$manifest=['version'=>2,'kind'=>'selection','scope'=>['content/fixture/*/all','page/'.$uid.'/all','page/'.$bound.'/all'],'schema'=>CMS_DB_SCHEMA,'tables'=>$tables,'modules'=>[],'external_count'=>0,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
rewind($stream);cms_backup_stream_verify($stream,$manifest);cd_check(true,'stream verified');
cms_transaction($db,function(PDO $db) use($id,$uid,$bound): void {
    cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE entry_id=?",[$id]);
    cms_query($db,'DELETE FROM core_content_pages WHERE page_uid=?',[$bound]);
    cms_query($db,'DELETE FROM core_pages WHERE uid IN (?,?)',[$uid,$bound]);
    cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$id]);
});
cd_check((int)$one('SELECT count(*) FROM core_content_documents WHERE subject IN (?,?,?,?)',[$uid,$bound,$id,$reply])===0,'all owned documents cascade');
$inserted=cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest));
cd_check($inserted===array_sum(array_column($tables,'count')),'actual selected restore');
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$uid])===$body,'page restored');
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$id])==='Changed material','material restored');
cd_check($one('SELECT body FROM core_content_documents WHERE subject=?',[$reply])==='Changed reply','reply restored');
cd_check((int)$one('SELECT count(*) FROM core_content_documents WHERE subject=?',[$bound])===0,'typed page still no placeholder');
cd_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest))===0,'repeat restore idempotent');
fclose($stream);cd_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' current document ownership, CAS, rollback, search budget and selection restore checks; '.implode(', ',$measure).".\n";
