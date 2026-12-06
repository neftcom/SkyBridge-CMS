<?php
// Real domain/SQL fixture. --bridge is a test-only PHP/SQLite adapter.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require_once DR.'/modules/text-library/notes.php';
require_once DR.'/system/core/module-catalog.php';
require_once DR.'/system/core/module-migration-plan.php';
require_once DR.'/system/storage/media-http.php';
require_once DR.'/tests/media-record-fixture.php';
if(($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$m=cms_module_manifest_validate(json_decode(file_get_contents(DR.'/modules/text-library/module.json'),true,32,JSON_THROW_ON_ERROR),'text-library');
foreach(cms_module_ddl(file_get_contents(DR.'/modules/text-library/schema.sql'),'mod_text_library__') as $sql)$db->exec($sql);
$n=0;function ck($v,string $why): void {global $n;if(!$v)throw new LogicException($why);++$n;}
ck($m['schema_base']===5&&$m['schema_version']===5&&empty($m['schema_steps']),'one current library baseline');
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|PDOException $e){ck(true,'reject');return;}throw new LogicException('Expected rejection');}
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
function material(PDO $db,string $title,string $body): string {
    $id=cms_content_insert_object($db,'fixture',null,['title'=>$title,'body'=>$body,'locale'=>'en','state'=>'published']);
    $uid=bin2hex(random_bytes(16));cms_page_store_inside($db,$uid,0,['slug'=>'source-'.$uid,'name'=>'','title'=>'','access'=>1,'published'=>1,'sitemap'=>1,'modified'=>1],true);
    cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$uid,$id]);return $id;
}
$tx=static fn(callable $f)=>cms_transaction($db,$f);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0c0AAAAASUVORK5CYII=');
$tx(function(PDO $db){
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
    cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'owner','owner@example.test','fixture',1,1)");
});
$f1=fixture_media($db,'leaf-1.png',$png)['address'];$f2=fixture_media($db,'leaf-2.png',$png)['address'];
[$source,$a,$b]=$tx(function(PDO $db)use($f1,$f2){
    $a=material($db,'Leaf 1','<img src="'.cms_media_url($f1).'"><img src="'.cms_media_url($f2).'">');
    cms_content_media_sync($db,$a);
    return [material($db,'Manuscript A',''),$a,material($db,'Translation','<p>Перевод рукописи</p>')];
});
$work=$tx(fn(PDO $db)=>mod_text_library__save_work($db,['entry_id'=>$source,'entry_revision'=>1,'kind'=>'manuscript','collection'=>'history']));
$fields=['work_id'=>$work,'title'=>'Original','language'=>'en','kind'=>'original','bibliography'=>'Fixture provenance','license'=>'Fixture license','attribution'=>'Fixture author','evidence'=>'PRIVATE evidence'];
$ed=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,$fields));
$browse=static fn(array $p=[])=>$tx(fn(PDO $db)=>mod_text_library__browse($db,$p+['number'=>1,'size'=>20,'collection'=>'','work'=>0,'edition'=>0,'section'=>0,'comparison'=>1,'q'=>'']));
ck($browse()['works']===[],'draft hidden');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__publish($db,$ed,1,'1')));
$add=static fn(int $e,int $rev,int $parent,int $position,string $label,string $entry='')=>$tx(fn(PDO $db)=>mod_text_library__save_section($db,['edition_id'=>$e,'edition_revision'=>$rev,'parent_id'=>$parent,'position'=>$position,'reference'=>$label,'label'=>$label,'entry_id'=>$entry,'entry_revision'=>1]));
$root=$add($ed,1,0,1,'Volume');$p=$root;
for($i=0;$i<32;++$i)$p=$add($ed,$i+2,$p,1,'Level '.$i);
$leaf=$add($ed,34,$p,1,'Folio 1',$a);
ck(count(mod_text_library__ancestors($db,$ed,$leaf))===34,'deep ordered tree');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__save_section($db,['id'=>$root,'revision'=>1,'edition_id'=>$ed,'edition_revision'=>35,'parent_id'=>$leaf,'position'=>1,'reference'=>'Volume','label'=>'Volume'])));
ck((int)mod_text_library__row($db,'edition',$ed)['revision']===35,'cycle rollback');
$tr=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,array_replace($fields,['title'=>'Translation','kind'=>'translation','language'=>'ru'])));
reject(fn()=>$add($tr,1,$root,1,'foreign parent'));
$trLeaf=$add($tr,1,0,1,'Different reference',$b);
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__publish($db,$ed,35,'0')));
$tx(fn(PDO $db)=>mod_text_library__publish($db,$ed,35,'1'));
$tx(fn(PDO $db)=>mod_text_library__publish($db,$tr,2,'1'));
ck(count($browse()['works'])===1,'visible work');
ck($browse(['collection'=>'other','work'=>$work])['mode']==='missing','collection bound');
$sel=['work'=>$work,'edition'=>$ed,'section'=>$leaf];$r=$browse($sel);
ck(count($r['breadcrumbs'])===34,'arbitrary depth');
ck(count($r['readings'])===1&&$r['readings'][0]['text']===''&&count($r['readings'][0]['files'])===2,'scan only, two files');
ck(!str_contains(json_encode($r),'PRIVATE'),'rights evidence excluded');
reject(fn()=>$add($ed,36,0,2,'Locked'));
$tx(function(PDO $db)use($work,$ed,$leaf){
    cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(2,'reader','reader@example.test','fixture',1,1)");
    $target=mod_text_library__note_target($db,'history',$work,$ed,$leaf);
    ck($target!==null,'note target exact public section');
    ck(mod_text_library__note_target($db,'other',$work,$ed,$leaf)===null,'note collection bound');
    mod_text_library__note_write($db,1,$target,0,'library_note_save','PRIVATE personal note');
    ck(mod_text_library__note($db,2,$target)===null,'other account cannot read note');
    mod_text_library__note_write($db,2,$target,0,'library_note_save','Other account note');
    reject(fn()=>mod_text_library__note_write($db,1,$target,0,'library_note_save','stale'));
    mod_text_library__note_write($db,1,$target,1,'library_note_save','PRIVATE edited note');
    ck(mod_text_library__note($db,1,$target)['body']==='PRIVATE edited note','note revision updated');
    reject(fn()=>mod_text_library__note_write($db,1,$target,1,'library_note_delete'));
    mod_text_library__note_write($db,2,$target,1,'library_note_delete');
    ck(mod_text_library__note($db,2,$target)===null&&mod_text_library__note($db,1,$target)!==null,'isolated note deletion');
});
ck(!str_contains(json_encode($browse($sel),JSON_THROW_ON_ERROR),'PRIVATE personal note')&&!str_contains(json_encode($browse($sel),JSON_THROW_ON_ERROR),'PRIVATE edited note'),'public browse never exposes notes');
$tx(fn(PDO $db)=>mod_text_library__align($db,$leaf,$trLeaf,1,1,'partial'));
$r=$browse($sel);ck(count($r['readings'])===2&&$r['readings'][1]['relation']==='partial'&&$r['readings'][1]['text']==='Перевод рукописи','parallel explicit translation');
ck(count($browse(['q'=>'рукописи'])['hits'])===1,'Cyrillic indexed text search');
ck(count($browse(['q'=>'КОПИ'])['hits'])===1,'case-folded substring');
ck(count($browse(['q'=>'ру'])['hits'])===1,'short term');
ck(count($browse(['q'=>'рукописи translation'])['hits'])===1,'bibliographic and body terms');
ck(count($browse(['q'=>'PRIVATE'])['hits'])===0,'rights evidence not indexed');
ck(cms_query($db,'SELECT count(*) FROM mod_text_library__search_ready')->fetchColumn()==2,'index ready at release');
$tx(fn(PDO $db)=>mod_text_library__index_edition($db,$tr,3));
ck(count($browse(['q'=>'рукописи'])['hits'])===1,'rebuild idempotent');
$api=require DR.'/modules/text-library/api.php';$input=$sel+['collection'=>'','number'=>1,'size'=>20,'comparison'=>1,'q'=>''];$projected=$tx(fn(PDO $db)=>$api['browse']($db,[$input],null))[0];
require_once DR.'/system/core/api.php';
ck(cms_core_api_type($projected,$m['provides_operations']['browse']['result']),'typed API result');
// Two late manuscript witnesses may contain only scans, not a transcription.
$witness=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,array_replace($fields,['title'=>'Later copy','kind'=>'witness','date_note'=>'17th century, uncertain'])));
$manifest=[['key'=>'leaf','parent'=>'volume','position'=>1,'reference'=>'f.1r','label'=>'Leaf 1 recto','entry_id'=>$a,'entry_revision'=>1],['key'=>'volume','position'=>1,'reference'=>'I','label'=>'Volume I']];
$ids=$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,1,json_encode($manifest,JSON_THROW_ON_ERROR)));
ck((int)mod_text_library__row($db,'section',$ids['leaf'])['parent_id']===$ids['volume'],'out-of-order parent keys imported');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,3,json_encode($manifest,JSON_THROW_ON_ERROR))));
ck((int)mod_text_library__row($db,'edition',$witness)['revision']===3,'duplicate import rolls back');
$draft=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,array_replace($fields,['title'=>'Draft text import'])));
$import=[['key'=>'text','position'=>1,'reference'=>'T1','label'=>'Imported section','material'=>['type_key'=>'fixture','type_revision'=>1,'title'=>'Imported text','locale'=>'en','paragraphs'=>['Plain text paragraph.']]]];
$importIds=$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$draft,1,json_encode($import,JSON_THROW_ON_ERROR)));
$imported=mod_text_library__row($db,'section',$importIds['text']);$entry=cms_content_entry($db,$imported['entry_id']);
ck($entry['state']==='draft'&&str_contains($entry['body'],'Plain text paragraph.'),'canonical draft created');
ck(cms_content_import_for_entry($db,$entry['entry_id'])['source_key']==='text-library','shared import receipt');
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__publish($db,$draft,2,'1')));
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$draft,2,json_encode($import,JSON_THROW_ON_ERROR))));
ck((int)mod_text_library__row($db,'edition',$draft)['revision']===2,'duplicate draft import rollback');
$bad=[['key'=>'root','position'=>2,'reference'=>'II','label'=>'Would be inserted'],['key'=>'cycle-a','parent'=>'cycle-b','position'=>1,'reference'=>'C1','label'=>'Cycle A'],['key'=>'cycle-b','parent'=>'cycle-a','position'=>1,'reference'=>'C2','label'=>'Cycle B']];
reject(fn()=>$tx(fn(PDO $db)=>mod_text_library__import_sections($db,$witness,3,json_encode($bad,JSON_THROW_ON_ERROR))));
ck((int)cms_query($db,'SELECT count(*) FROM mod_text_library__sections WHERE edition_id=?',[$witness])->fetchColumn()===2,'cyclic manifest rolls back valid siblings');
$tx(fn(PDO $db)=>mod_text_library__publish($db,$witness,3,'1'));
$tx(fn(PDO $db)=>mod_text_library__align($db,$leaf,$ids['leaf'],1,1,'uncertain'));
$tx(function(PDO $db)use($work,$ed,$tr,$leaf,$trLeaf,$sel){
    ck(mod_text_library__ai_grants($db,$work)===[],'AI source rights default deny');
    mod_text_library__ai_grant($db,$ed,36,'allow','1','none');
    mod_text_library__ai_grant($db,$tr,3,'allow','1','none');
    reject(fn()=>mod_text_library__ai_grant($db,$tr,3,'allow','1','none'));
    $m=mod_text_library__browse($db,$sel);
    $target=mod_text_library__ai_target($m);$grants=mod_text_library__ai_grants($db,$work);
    $options=mod_text_library__ai_options($m['readings'],$grants);
    ck(array_keys($options)===[$trLeaf],'scan-only source not sent and witness lacks grant');
    $context=mod_text_library__ai_context($target,1,$options,[$trLeaf],1,$m['readings']);
    ck(count($context['materials'])===1&&!str_contains(json_encode($context['materials']),'PRIVATE'),'only selected public text projected');
    $v=mod_text_library__ai_validate(['supported'=>true,'answer'=>'Translation','sources'=>[['id'=>$trLeaf,'evidence'=>'Перевод рукописи']]],$context);
    ck($v['sources'][0]['edition']===$tr&&$v['sources'][0]['quote_start']===0,'verified exact revision citation');
    reject(fn()=>mod_text_library__ai_validate(['supported'=>true,'answer'=>'Invented','sources'=>[['id'=>$trLeaf,'evidence'=>'NOT PRESENT']]],$context));
    reject(fn()=>mod_text_library__ai_context($target,1,$options,[$leaf],1,$m['readings']));
    mod_text_library__ai_grant($db,$tr,3,'deny','1',$grants[$tr]['generation']);
    ck(mod_text_library__ai_options($m['readings'],mod_text_library__ai_grants($db,$work))===[],'revoked AI permission excludes source');
});
$r=$browse($sel);ck(count($r['readings'])===3&&$r['readings'][2]['edition']['kind']==='witness'&&$r['readings'][2]['text']===''&&count($r['readings'][2]['files'])===2,'parallel independent scan-only witness');
ck($r['readings'][2]['citation']!==$r['readings'][0]['citation'],'distinct citations for manuscript witnesses');
$tx(fn(PDO $db)=>mod_text_library__withdraw($db,$witness,4,'1'));
$head=cms_media_record_by_address($db,$f1);
ck(cms_media_expected_head($head,['file_version'=>(string)$head['head_version'],'file_sha256'=>$head['sha256']]),'exact media head');
ck(!cms_media_expected_head($head,['file_version'=>'1']),'incomplete media precondition');
fixture_media_replace($db,$f1,$png.'fixture');
ck(!cms_media_expected_head(cms_media_record_by_address($db,$f1),['file_version'=>(string)$head['head_version'],'file_sha256'=>$head['sha256']]),'changed file head blocked');
$tx(function(PDO $db)use($f1,$head,$png,$leaf){
    $old=cms_media_record_version($db,$f1,(int)$head['head_version'],$head['sha256']);
    ck($old!==null&&(int)$old['head_version']>1,'owner resolves retained exact version');
    $open=cms_file_record_open($db,$old);try{ck(stream_get_contents($open['stream'])===$png,'historical payload verified');}finally{fclose($open['stream']);}
    ck(cms_media_record_version($db,$f1,1,str_repeat('0',64))===null,'wrong historical hash rejected');
    ck(cms_media_record_version($db,$f1,999,$head['sha256'])===null,'missing historical version rejected');
    $pins=mod_text_library__owner_files($db,mod_text_library__row($db,'section',$leaf));
    ck(count($pins)===2&&$pins[0]['url']!==null&&count(array_filter($pins,static fn($p)=>$p['historical']))===1,'owner preview links pin the exact version');
});
$r=$browse($sel);ck(count($r['readings'][0]['files'])===1&&$r['readings'][0]['unavailable_files']===1,'replacement does not silently alter source');
$tx(fn(PDO $db)=>mod_text_library__withdraw($db,$tr,3,'1'));
ck(count($browse($sel)['readings'])===1,'withdrawn translation hidden');
ck(count($browse(['q'=>'рукописи'])['hits'])===0,'withdrawn search posting hidden');
$tx(fn(PDO $db)=>cms_query($db,'UPDATE core_content_entries SET revision=revision+1 WHERE entry_id=?',[$a]));
ck($browse($sel)['mode']==='missing','changed material revision hidden');
ck($tx(fn(PDO $db)=>mod_text_library__note_target($db,'history',$work,$ed,$leaf))===null,'revoked note target unavailable');
ck(!in_array($leaf,array_column(array_column($browse(['q'=>'Folio'])['hits'],'section'),'id'),true),'stale source excluded from search');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'FK integrity');
echo "PASS: $n library domain and source integrity checks.\n";
