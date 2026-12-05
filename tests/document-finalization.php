<?php
// Native integration of the real authored page/material writers and common
// finalizer. No network, no production data, no synthetic PASS.
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/system/core/db.php';
require_once DR.'/system/core/content.php';
require_once DR.'/system/core/pages.php';
require_once DR.'/system/core/document-finalization.php';
require_once DR.'/system/core/site-editor/article.php';
$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
$n=0;function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Document finalization check '.($n+1));++$n;}
$uid=str_repeat('a',32);$id=null;$doc=sps_article_bytes(sps_article_empty('First'));
$fields=['slug'=>'finalization-fixture','name'=>'Fixture','title'=>'Fixture','access'=>0,'published'=>0,'sitemap'=>0,'modified'=>1,'body_json'=>$doc];
cms_transaction($db,static fn(PDO $db)=>cms_page_store_document_inside($db,$uid,0,$fields,null));
$events=static fn(string $kind,string $subject)=>cms_query($db,'SELECT revision FROM core_operation_events WHERE kind=? AND subject=? ORDER BY event_id',[$kind,$subject])->fetchAll(PDO::FETCH_COLUMN);
ck($events('document.page.finalized',$uid)===[1]&&cms_history_count($db,'page',$uid)===0);
$before=cms_page_edit_snapshot($db,'finalization-fixture');
$edited=sps_article_bytes(sps_article_empty('Second'));
$change=static fn(PDO $db)=>cms_page_store_document_inside($db,$uid,1,['body_json'=>$edited,'modified'=>2],$before);
$db->beginTransaction();$change($db);$db->rollBack();
ck(cms_page_edit_snapshot($db,'finalization-fixture')===$before&&cms_history_count($db,'page',$uid)===0&&$events('document.page.finalized',$uid)===[1]);
cms_transaction($db,$change);
ck(cms_history_count($db,'page',$uid)===1&&$events('document.page.finalized',$uid)===[1,2]);
try {cms_transaction($db,$change);throw new LogicException('Stale page accepted.');}catch(DomainException $e){ck(true);}
ck(cms_history_count($db,'page',$uid)===1&&$events('document.page.finalized',$uid)===[1,2]);
cms_transaction($db,static function(PDO $db) use(&$id): void {
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    $id=cms_content_insert_object($db,'fixture',null,['title'=>'One','body'=>'Text','locale'=>'en','state'=>'draft']);
    cms_content_finalize($db,$id);
});
ck($events('document.material.finalized',$id)===[1]&&cms_history_count($db,'material',$id)===1);
$db->beginTransaction();
cms_revision_record_write_inside($db,'material',['entry_id'=>$id],1,['title'=>'Two','updated_at'=>2]);
cms_content_finalize($db,$id,syncMedia:false);
$db->rollBack();
ck($events('document.material.finalized',$id)===[1]&&cms_history_count($db,'material',$id)===1);
ck(cms_core_event_generation($db,'public.catalog.changed')===0);
echo "PASS: $n document CAS, history, private receipt and rollback checks.\n";
