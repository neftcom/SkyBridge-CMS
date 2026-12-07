<?php
if(PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/modules/news-digest/actions.php';
require_once DR.'/modules/news-digest/queue-view.php';
class Module {public static function enabled($id): bool {return $id==='news-digest';}}
if(($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$n=0;function ck(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
$write=static fn(callable $change,$ids=[])=>sps_digest_change($change,$db,$ids);
$source='https://example.test/feed';$a=sps_digest_address();
$write(static function(array &$s)use($source){$s['sources']=[$source];$s['source_types']=[$source=>'json'];$s['topics']=['news'=>['name'=>'News','criteria'=>'Public reports']];});
// Import fixtures via current normalized row format; no obsolete catalogue.
$db->exec("WITH RECURSIVE seq(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM seq WHERE i<5200)
INSERT INTO mod_news_digest__record_rows(space,record_key,item_id,position,fields_json)
SELECT 'module:news-digest','catalog.dat',printf('%064x',i),i-1,json_object('url','https://example.test/a/'||i,'source','https://example.test/feed','title','Report '||i,'kind','json','date','2026-01-01','excerpt','Public report','source_text',printf('%04096d',i),'added',i,'dismissed',json('false'),'review',NULL,'edited',0) FROM seq");
$count=static fn()=> (int)$db->query('SELECT count(*) FROM mod_news_digest__record_rows')->fetchColumn();
ck($count()===5200,'queue exceeds historical capacity');
$first=sprintf('%064x',1);$last=sprintf('%064x',5200);$header=sps_digest_header($db);
ck($header['items']===[],'settings read no candidate bodies');
$parts=cms_store_digest_parts($db,$a,[$last,$first]);ck(array_keys($parts['items'])===[$first,$last],'indexed selection preserves insertion order');
$positions=static fn()=>cms_query($db,'SELECT item_id,position,fields_json FROM mod_news_digest__record_rows WHERE item_id IN (?,?) ORDER BY position',[$first,$last])->fetchAll();
$old=$positions();$write(static function(array &$s)use($first){$s['items'][$first]['dismissed']=true;},[$first]);$new=$positions();
ck($old[1]===$new[1]&&$old[0]['position']===$new[0]['position']&&$old[0]['fields_json']!==$new[0]['fields_json'],'only selected row changes');
$rev=static fn()=> $db->query('SELECT revision FROM mod_news_digest__records')->fetchColumn();
$r=$rev();$write(static function(array &$s){});ck($rev()===$r,'no-op header update unchanged');
$write(static function(array &$s){$s['sort_order']='newest';});ck($positions()===$new,'settings write does not touch queue bodies');
try {$write(static function(array &$s)use($first){$s['items'][$first]['title']='ROLLBACK';throw new RuntimeException('fixture');},[$first]);throw new LogicException('Expected rollback');}catch(RuntimeException $e){ck($positions()===$new,'failed edit rolls back');}
// A new import and update against the large catalogue use only matching rows.
$entry=['url'=>'https://example.test/new','source'=>$source,'title'=>'New report','kind'=>'json','date'=>'2026-01-01','excerpt'=>'Public report','source_text'=>'New body'];
$import=sps_digest_import_result([$entry],null,$db);$newId=hash('sha256',$entry['url']);
ck($import['added']===1&&$import['ids']===[$newId]&&$count()===5201,'import after 5000 without monolithic limit');
$repeat=sps_digest_import_result([$entry],null,$db);ck($repeat['added']===0&&$repeat['known']===1&&$count()===5201,'dedup exact existing source');
$updated=sps_digest_import_result([array_replace($entry,['title'=>'New report revised'])],null,$db);ck($updated['updated']===1&&$count()===5201,'selected source update');
// Receipt identity (including deleted content) is authoritative over queue status.
$db->exec("INSERT INTO core_content_import_receipts(source_key,source_identity,evidence_sha256,created_at) VALUES('news-digest','".$last."','".str_repeat('a',64)."',1)");
$other=sprintf('%064x',5199);$otherItem=cms_store_digest_parts($db,$a,[$other])['items'][$other];
$alias=cms_content_import_alias_hash(sps_digest_strong_keys($otherItem)[0]);
cms_query($db,'INSERT INTO core_content_import_aliases(source_key,alias_hash,source_identity) VALUES(?,?,?)',['news-digest',$alias,$last]);
$ctx=cms_transaction($db,static fn(PDO $db)=>sps_digest_queue_context($db,sps_digest_header($db)));
ck(isset($ctx['receipts'][$last],$ctx['blocked'][$other])&&!isset($ctx['receipts'][$other]),'receipt aliases and tombstone are distinct');
$before=memory_get_peak_usage(true);$started=hrtime(true);
$page=sps_digest_queue_page($db,'pending',1,20);$elapsed=(int)((hrtime(true)-$started)/1000000);$peak=max(0,memory_get_peak_usage(true)-$before);
ck($page['counts']===['pending'=>5198,'ready'=>0,'transferred'=>1,'dismissed'=>1,'excluded'=>1]&&count($page['items'])===20,'exact exclusive counts and bounded page');
ck(array_key_first($page['items'])===$newId&&array_key_last($page['items'])===sprintf('%064x',5180),'stable order after receipt, duplicate and dismissal');
$tail=sps_digest_queue_page($db,'pending',999999,20);ck($tail['number']===260&&count($tail['items'])===18&&array_key_last($tail['items'])===sprintf('%064x',2),'last page clamps without cap');
$excluded=sps_digest_queue_page($db,'excluded',1);ck(array_keys($excluded['items'])===[$other]&&isset($excluded['items'][$other]['exclusion_reason']),'excluded candidate reason retained');
$transferred=sps_digest_queue_page($db,'transferred',1);ck(array_keys($transferred['items'])===[$last]&&$transferred['receipts'][$last]['entry_id']===null,'deleted receipt remains visible');
$dismissed=sps_digest_queue_page($db,'dismissed',1);ck(array_keys($dismissed['items'])===[$first]&&$dismissed['counts']===$page['counts'],'dismissal precedence and identical counts');
$ready=sps_digest_queue_page($db,'ready',1);ck(!$ready['items']&&$ready['counts']===$page['counts'],'empty ready projection and identical counts');
// Compare one-pass page classification with the independent two-read
// reference using the same snapshot and original precedence.
$reference=cms_transaction($db,static function(PDO $db): array {
    $head=sps_digest_header($db);$ctx=sps_digest_queue_context($db,$head);
    $profile=sps_digest_profile($head['topics'],sps_ai_prompt('digest'),$head);
    $draft=sps_ai_prompt('digest-draft')['revision'];
    $ready=static fn($item)=>($item['kind']??'')==='event'?sps_digest_source_ready($item,$head):sps_digest_draft_current($item,$head,$profile,$draft);
    $exclude=static fn($item,$id)=>sps_digest_queue_exclusion($item,$id,$head,$ctx['blocked'],$profile);
    $counts=['pending'=>0,'ready'=>0,'transferred'=>0,'dismissed'=>0,'excluded'=>0];$keys=[];
    foreach(sps_digest_items($db,$head) as $id=>$item) {
        [$stage]=sps_digest_queue_classify($id,$item,$ctx['receipts'],$ready,$exclude);
        ++$counts[$stage];if($stage==='pending') $keys[$id]=sps_digest_queue_sort_key($item);
    }
    return ['counts'=>$counts,'ids'=>array_slice(array_keys(sps_digest_sort_queue_keys($keys,$head['sort_order'])),0,20)];
});
ck($reference['counts']===$page['counts']&&$reference['ids']===array_keys($page['items']),'one-pass queue equals two-read reference');
// A selected AI candidate goes through the actual reservation, guard and writer.
$reply=static function(array $messages)use($db): string {ck(!$db->inTransaction(),'AI outside writer');return '{"summary":"Review","matches":[{"topic":"news","score":90,"reason":"Relevant","evidence":"New report revised"}]}';};
ck(sps_digest_ai_next('selection',$reply,$newId,$db)==='New report revised','selected AI result saved');
$item=cms_store_digest_parts($db,$a,[$newId])['items'][$newId];ck(($item['review']['matches']['news']['score']??null)===90&&!isset($item['ai_attempts']),'receipt and review commit together');
ck(sps_digest_ai_next('selection',static fn()=>throw new LogicException('unchanged review replay'),$newId,$db)===null,'unchanged review does not replay');
// Alias lookup across keyset windows must keep the original candidate ID.
$variant=array_replace($entry,['url'=>'https://example.test/a/257?utm_source=feed','title'=>'Updated report']);
$aliasImport=sps_digest_import_result([$variant],null,$db);$original=sprintf('%064x',257);
ck($aliasImport['added']===0&&$aliasImport['ids']===[$original]&&$count()===5201,'cross-window alias identity retained');
// Stale AI reply after an edit cannot be written into a different revision.
$race=sprintf('%064x',8);$changed=false;
try {
    sps_digest_ai_next('selection',static function()use($write,&$changed,$race){
        $changed=true;$write(static function(array &$s)use($race){$s['items'][$race]['dismissed']=true;$s['items'][$race]['ai_generation']=str_repeat('f',32);},[$race]);
        return '{"summary":"Review","matches":[]}';
    },$race,$db);
    throw new LogicException('Late review accepted');
} catch(RuntimeException $e) {
    $late=cms_store_digest_parts($db,$a,[$race])['items'][$race];
    ck($changed&&$late['dismissed']&&$late['review']===null,'late AI result rejected');
    ck(cms_external_attempt_phase($db,'news-digest.selection',$race,$late['ai_attempts']['selection']['attempt'])==='cancelled','stale attempt finalized');
}
// An actual source ABA during an in-flight model request must revoke both
// the reservation and the editor confirmation, even with identical content.
$abaEntry=array_replace($entry,['url'=>'https://example.test/aba','title'=>'ABA report']);
$aba=sps_digest_import_result([$abaEntry],null,$db)['ids'][0];
$oldAba=cms_store_digest_parts($db,$a,[$aba])['items'][$aba];
$approval=sps_digest_candidate_revision($oldAba,'source');
try {
    sps_digest_ai_next('selection',static function()use($db,$abaEntry) {
        sps_digest_import_result([array_replace($abaEntry,['title'=>'Temporary report'])],null,$db);
        sps_digest_import_result([$abaEntry],null,$db);
        return '{"summary":"Review","matches":[]}';
    },$aba,$db);
    throw new LogicException('ABA model result accepted');
} catch(RuntimeException $e) {
    $restored=cms_store_digest_parts($db,$a,[$aba])['items'][$aba];
    ck(sps_digest_source_revision($restored)===sps_digest_source_revision($oldAba)&&$restored['review']===null,'original text restored but stale review rejected');
    ck(sps_digest_candidate_revision($restored,'source')!==$approval,'stale editorial confirmation revoked after ABA');
    ck(cms_external_attempt_phase($db,'news-digest.selection',$aba,$restored['ai_attempts']['selection']['attempt'])==='cancelled','ABA external receipt cancelled');
}
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'schema integrity');
echo "PASS: $n scaled queue checks; 5202 rows; first page {$elapsed} ms, additional process peak {$peak} bytes (fixture).\n";
