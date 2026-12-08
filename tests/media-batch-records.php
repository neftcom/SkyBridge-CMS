<?php
// Internal fixture companion; loaded by media-batch.php.
// Bounded logical reader reconstructs the record once, not once for size
// and again for content. Snapshot and UTF-8 byte budget are explicit.
require_once DR.'/system/storage/record-io.php';
cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','file-policy.json','json',?,1)",['{"fixture":"тест"}']);
$recordPath=DR.'/data/config/file-policy.json';$db->resetCounts();
$raw=sps_record_read_bytes($recordPath,false,$db,100);
mb_check($raw==='{"fixture":"тест"}'&&$db->reads===1,'one logical record read');
$db->resetCounts();try {sps_record_read_bytes($recordPath,false,$db,strlen($raw)-1);throw new LogicException('Record budget accepted.');}
catch(LengthException $e) {mb_check($db->reads===1,'byte budget checked on same read');}
cms_query($db,"UPDATE core_page_blocks SET enabled=0 WHERE module_id='fixture-catalog' AND scope_key='catalog'");
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'catalog needs its own live placement');
cms_query($db,"UPDATE core_page_blocks SET enabled=1 WHERE module_id='fixture-catalog'");
cms_query($db,"UPDATE core_module_migrations SET sha256=? WHERE module_id='fixture-scope'",[str_repeat('0',64)]);
$marks=cms_media_marks(DR,$moduleFiles,$db);mb_check(!$marks['/files/scope.pdf']&&$marks['/files/z.pdf'],'damaged receipt isolated');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",['{"fixture-scope":true,"fixture-catalog":false}']);
mb_check(!cms_media_marks(DR,['z.pdf'],$db)['/files/z.pdf'],'disabled module revoked');
// The actual archived-material delete must use the single reference writer
// for root and replies while retaining historical claims and unrelated owners.
require_once DR.'/system/core/content.php';
$rootId='c-'.str_repeat('1',32);$replyId='c-'.str_repeat('2',32);$otherId='c-'.str_repeat('3',32);
cms_transaction($db,static function(PDO $db) use($rootId,$replyId,$otherId): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title,comments) VALUES('purge-fixture','Purge fixture',1)");
    foreach([$rootId,$otherId] as $entry) cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'purge-fixture','Root','','en','archived',0,1,1)",[$entry]);
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'purge-fixture','','Reply','en','published',0,1,1,?,1)",[$replyId,$rootId]);
    cms_media_owners_replace_inside($db,'@content','catalog',[$rootId=>['asset'=>['path'=>'/files/purge-root.pdf','public'=>false]],$replyId=>['asset'=>['path'=>'/files/purge-reply.pdf','public'=>false]],$otherId=>['asset'=>['path'=>'/files/purge-other.pdf','public'=>false]]]);
});
mb_check(cms_content_delete($db,['entry_id'=>$rootId,'revision'=>1,'confirm_remove'=>'1'])==='purge-fixture','actual material deletion');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_content_entries WHERE type_key='purge-fixture'")->fetchColumn()===1,'root and replies deleted');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key IN (?,?)",[$rootId,$replyId])->fetchColumn()===0,'root and reply references retired together');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key=?",[$otherId])->fetchColumn()===1,'unrelated material preserved');
mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE path IN ('/files/purge-root.pdf','/files/purge-reply.pdf')")->fetchColumn()===2,'claims survive archived material deletion');
// A stable controlled identity is claimed once; renames never need prefix
// copying or an invented alias. Register many distinct identities in one batch.
$claims=[];
for($i=0;$i<401;++$i) $claims[]='/files/'.str_pad(dechex($i+1000),32,'0',STR_PAD_LEFT).'.pdf';
cms_transaction($db,static function(PDO $db) use($claims): void {
    $db->resetCounts();cms_media_claim_many_inside($db,$claims);
    mb_check($db->reads===0&&$db->writes===1,'one set-wide claim registration');
    $marks=cms_media_marks(DR,array_map(static fn($p)=>substr($p,7),$claims),$db);
    mb_check(count($marks)===count($claims)&&!in_array(true,$marks,true),'claims never grant publication');
    cms_media_claim_many_inside($db,$claims);
    mb_check((int)cms_query($db,"SELECT count(*) FROM core_media_claims WHERE length(path)=43 AND path LIKE '/files/0000000000000000000000000000%.pdf'")->fetchColumn()>=count($claims),'stable claims retained');
    mb_check($db->inTransaction(),'outer snapshot retained');
});
// DATA-UNIFY-05: hundreds of paths owned by one material must not
ini_set("error_log", "");
// reload the same authorized document for every URL chunk.
require_once DR.'/system/core/record-inventory.php';
require_once DR.'/system/storage/media-usage.php';
require_once DR.'/system/core/content-author-picker.php';
require_once DR."/system/core/content-media.php";
$manyId='c-'.str_repeat('9',32);$manyFiles=[];$html='';
for($i=0;$i<801;++$i) {$file='shared-owner-'.$i.'.pdf';$manyFiles[]=$file;$html.='<a href="/files/'.$file.'">file</a>';}
cms_transaction($db,static function(PDO $db) use($manyId,$html): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('media-many','Many media')");
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'media-many','Shared owner',?,'en','published',0,1,1)",[$manyId,$html]);
    $page=mb_page($db,901,sps_article_empty());
    $c=['type'=>'media-many','set'=>'','view'=>'list'];
    cms_query($db,"INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json) VALUES(?,'@content',?,0,?)",[$page,cms_content_selection_scope($c),json_encode($c,JSON_THROW_ON_ERROR)]);
    cms_content_media_sync($db,$manyId);
});
$db->resetCounts();$all=cms_media_marks(DR,$manyFiles,$db);$manyReads=$db->reads;
mb_check(count($all)===801&&count(array_filter($all))===801,'one material, all three URL batches');
$db->resetCounts();$scalar=[];foreach(array_chunk($manyFiles,400) as $batch) $scalar+=cms_media_marks(DR,$batch,$db);$separateReads=$db->reads;
mb_check($scalar===$all&&$manyReads<$separateReads,'one live material projection across chunks');
cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE entry_id=?",[$manyId]);
mb_check(count(array_filter(cms_media_marks(DR,$manyFiles,$db)))===0,'archive revokes every candidate path');
// Add a real rows record and digest record to the installed record table.
cms_transaction($db,static function(PDO $db): void {
    cms_query($db,"INSERT INTO mod_fixture_catalog__records(space,record_key,format,payload,updated_at) VALUES('module:fixture-catalog','inventory.dat','rows','',1),('module:fixture-catalog','inventory.json','digest',?,1)",['{"items":[]}']);
    cms_query($db,"INSERT INTO mod_fixture_catalog__record_rows VALUES('module:fixture-catalog','inventory.dat','a',0,?),('module:fixture-catalog','inventory.dat','b',1,?),('module:fixture-catalog','inventory.json','a',0,?)",['["a","/files/row-only.pdf"]','["b","Русский"]','{"title":"/files/digest-only.pdf"}']);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('private','ai/connection.json','json',?,1)",['{"secret":"/files/secret.pdf"}']);
});
$inventoryMeasure=cms_transaction($db,static function(PDO $db) use($catalogIds): array {
    $keys=array_map(static fn($id)=>'z_'.$id.'.dat',$catalogIds);$keys[]='inventory.dat';$keys[]='inventory.json';
    $db->resetCounts();$scalar=[];
    foreach($keys as $key) {$path=DR.'/data/modules/fixture-catalog/'.$key;$scalar[$path]=cms_store_read(cms_store_address($path),$db);}
    $before=$db->reads;$db->resetCounts();
    $receipt=cms_module_installed($db,'fixture-catalog');cms_module_runtime_check($db,cms_module_package('fixture-catalog'),$receipt);
    $verified=$db->reads;$bulk=iterator_to_array(cms_inventory_record_table($db,DR,'fixture-catalog'));$after=$db->reads;
    mb_check(count(array_intersect_key($bulk,$scalar))===count($scalar),'inventory covers every requested record');
    foreach($scalar as $path=>$raw) mb_check(($bulk[$path]??null)===$raw,'exact logical bytes');
    mb_check($after-$verified===2&&$before>count($scalar),'two ordered inventory cursors after one module validation');
    return [$before,$after];
});
// Index absence is not evidence that an unindexed live/translated document
// or an archived material no longer owns its file. Private secrets omitted.
cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',['<a href="/files/body-only.pdf">file</a>',$otherId]);
cms_query($db,"INSERT INTO core_content_translations(subject,locale,body) VALUES(?,'de',?)",[$otherId,'<a href="/files/translation-only.pdf">file</a>']);
$scan=cms_transaction($db,static fn(PDO $db)=>sps_usage_references_snapshot(DR,['body-only.pdf','translation-only.pdf','row-only.pdf','digest-only.pdf','secret.pdf'],false,$db));
mb_check(!$scan['errors'],'complete inventory scan');
foreach(['body-only.pdf','translation-only.pdf','row-only.pdf','digest-only.pdf'] as $name) mb_check((bool)$scan['references'][$name],'index-independent source protected');
mb_check(!$scan['references']['secret.pdf'],'private secret excluded');
// Missing-link checks use the same materialized catalog for every document.
// A real media node proves presence while a nonexistent ID never resolves.
$actualMedia=cms_transaction($db,static function(PDO $db): array {
    $in=cms_file_stream_temp();try {cms_file_stream_write($in,'fixture');rewind($in);$prepared=CmsFilePreparedSource::prepare($in,7,true);}finally{fclose($in);}
    return cms_media_record_create_inside($db,'','audit.txt',1,$prepared,'text/plain',7);
});
$missingAddress=str_repeat('f',32).'.txt';
$knownAddress=$actualMedia['address'];
$db->resetCounts();
$inventory=cms_media_record_inventory($db);
mb_check($db->reads===1&&isset($inventory[$knownAddress]),'one file inventory query');
$db->resetCounts();
for($i=0;$i<401;++$i) {
    $links='<a href="/files/'.$knownAddress.'">actual</a><a href="/files/'.$missingAddress.'">missing</a>';
    if (sps_usage_missing_links(DR,$links,$inventory)!==[$missingAddress]) throw new LogicException('incorrect missing-link projection');
}
mb_check($db->reads===0,'401 link scans reuse the inventory without SQL');
// An unexpected physical shadow must cause an audit error, never a false
// assertion that the corresponding data has no references.
$shadow=DR.'/data/modules/fixture-catalog/inventory.dat';mkdir(dirname($shadow),0700,true);file_put_contents($shadow,'shadow');
$scan=cms_transaction($db,static fn(PDO $db)=>sps_usage_references_snapshot(DR,['body-only.pdf'],false,$db));
mb_check((bool)$scan['errors'],'shadow record fails closed');unlink($shadow);
// Keyset author-picker authorization: sparse search and hidden candidates
// must not truncate the catalogue or leak the identity of a rejected item.
cms_transaction($db,static function(PDO $db): void {
    for($i=1;$i<=130;++$i) {
        $id='c-'.sprintf('%032x',10000+$i);
        $state=$i%7===0?'draft':'published';$title=($i%3===0?'Needle ':'Other ').$i;
        cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'media-many',?,'','en',?,0,1,1)",[$id,$title,$state]);
    }
});
$pickerMeasure=cms_transaction($db,static function(PDO $db): array {
    $field=['field_type'=>'reference','target_type'=>'media-many'];$needle=sps_search_fold('Needle');
    $db->resetCounts();$old=[];
    [$from,$args]=cms_content_from($db,['type'=>'media-many'],true,null,'en',null);
    foreach(cms_query($db,"SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title".$from.' AND e.entry_id>? ORDER BY e.entry_id',[...$args,'']) as $row) {
        $candidate=['value'=>$row['entry_id'],'label'=>$row['title']];
        if (cms_content_author_picker_match($candidate,$needle)&&cms_content_public_location($db,$row['entry_id'])!==null) $old[]=$candidate;
    }
    $before=$db->reads;$db->resetCounts();$new=iterator_to_array(cms_content_author_picker_candidates($db,$field,'en','','Needle'),false);$after=$db->reads;
    mb_check($old===$new&&count($new)>24,'picker authorized keyset projection matches scalar');
    mb_check($after<$before,'picker batch SQL budget');
    $page=cms_content_author_picker_page(cms_content_author_picker_candidates($db,$field,'en','','Needle'),'Needle');
    $next=cms_content_author_picker_page(cms_content_author_picker_candidates($db,$field,'en',$page['next'],'Needle'),'Needle');
    mb_check(array_merge($page['items'],$next['items'])===$new&&$next['next']===null,'picker cursor and no rejected IDs');
    return [$before,$after];
});
mb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' media batch, ACL, provider and claim checks; authored page reads '.implode(', ',$measure).'; catalogue reads '.implode(', ',$catalogMeasure).'; catalogue write SQL '.implode(', ',$catalogWrites).'; one material/801 paths '.$separateReads.'->'.$manyReads.'; record inventory '.implode('->',$inventoryMeasure).'; author picker '.implode('->',$pickerMeasure).".\n";
