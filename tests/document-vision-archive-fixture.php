<?php
// Included by document-vision.php, using its isolated source and DB fixture.
// Retained results are private site-owned logical records. They do not
// need the provider or current raster when reopened, and are not materials.
require_once $root.'/system/core/site-editor/document-vision-archive.php';
$raw=cms_document_vision_archive_encode($result,1000);
$id=hash('sha256',$raw);
dv_check(cms_document_vision_archive_decode($raw)===['retained_at'=>1000,'result'=>$result],'canonical archive includes exact source and page');
dv_check(cms_document_vision_archive_address($id)['space']==='private','registered private namespace');
foreach([null,[],str_repeat('a',63),'../secret',str_repeat('A',64)] as $bad) dv_reject(fn()=>cms_document_vision_archive_address($bad));
foreach([array_replace($result,['stamp'=>'secret']),array_replace($result,['model'=>"bad model"]),array_replace($result,['source'=>array_replace($result['source'],['page'=>1])]),array_replace($result,['source'=>array_replace($result['source'],['raster'=>['width'=>0]])])] as $bad) dv_reject(fn()=>cms_document_vision_archive_encode($bad,1000));
dv_reject(fn()=>cms_document_vision_archive_decode($raw." "));
dv_check(cms_document_vision_archive_list($db,1)===['items'=>[],'more'=>false],'archive not written without consent');
dv_reject(fn()=>cms_document_vision_archive_save($db,2,$result,1000));
dv_reject(fn()=>cms_document_vision_archive_list($db,2));
dv_reject(fn()=>cms_document_vision_archive_open($db,2,$id));
$saved=cms_document_vision_archive_save($db,1,$result,1000);
dv_check($saved===['id'=>$id,'created'=>true],'durable record created');
dv_check(cms_document_vision_archive_save($db,1,$result,1000)===['id'=>$id,'created'=>false],'identical archive save is idempotent');
dv_check(cms_document_vision_archive_open($db,1,$id)===['retained_at'=>1000,'result'=>$result],'historical result opens after source version change and raster cleanup');
dv_check(cms_document_vision_archive_list($db,1)===['items'=>[['id'=>$id,'retained_at'=>1000,'name'=>$result['source']['name'],'model'=>$result['model']]],'more'=>false],'metadata-only archive catalogue');
dv_check(!str_contains($raw,'FIXTURE_SECRET')&&!str_contains($raw,$access['stamp'])&&!str_contains($raw,'api.example.test')&&!str_contains($raw,base64_encode($r2['image'])),'no credentials, grant stamp or image bytes in receipt');
// Same table is used by database backup; the public/editorial record inventory
// explicitly excludes private records. No logical disk files are created.
dv_check(cms_query($db,"SELECT payload FROM core_records WHERE space='private' AND record_key=?",[cms_document_vision_archive_name($id)])->fetchColumn()===$raw&&!file_exists(DR.'/data/private/'.cms_document_vision_archive_name($id)),'single database-backed record');
require_once $root.'/system/core/record-inventory.php';
$inventory=cms_transaction($db,static fn(PDO $db)=>iterator_to_array(cms_inventory_record_table($db,DR)));
dv_check(!array_key_exists(DR.'/data/private/'.cms_document_vision_archive_name($id),$inventory),'private space excluded from editorial inventory');
for($i=1;$i<=26;$i++) cms_document_vision_archive_save($db,1,$result,1000+$i);
$first=cms_document_vision_archive_list($db,1);$second=cms_document_vision_archive_list($db,1,25);
dv_check(count($first['items'])===25&&$first['more']&&count($second['items'])===2&&!$second['more']&&$second['items'][1]['id']===$id,'paginated retained results');
dv_reject(fn()=>cms_document_vision_archive_list($db,1,-1));
dv_reject(fn()=>cms_document_vision_archive_delete($db,2,$id));
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[time()+3600]);dv_reject(fn()=>cms_document_vision_archive_open($db,1,$id));
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
// A changed immutable record cannot be opened, reused or silently deleted.
$key=cms_document_vision_archive_name($id);
cms_query($db,"UPDATE core_records SET payload=? WHERE space='private' AND record_key=?",[$raw.' ',$key]);
dv_reject(fn()=>cms_document_vision_archive_open($db,1,$id));dv_reject(fn()=>cms_document_vision_archive_save($db,1,$result,1000));dv_reject(fn()=>cms_document_vision_archive_delete($db,1,$id));
cms_query($db,"UPDATE core_records SET payload=? WHERE space='private' AND record_key=?",[$raw,$key]);
cms_document_vision_archive_delete($db,1,$id);dv_reject(fn()=>cms_document_vision_archive_open($db,1,$id));
dv_check(fixture_media_read($db,$pa)===$pdfBytes&&$pdfCalls===1,'opening and deleting archive never call AI or mutate source');

