<?php
// Real domain/SQL fixture. --bridge is a test-only PHP/SQLite adapter.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require_once DR.'/modules/text-library/notes.php';
require_once DR.'/system/core/module-catalog.php';
require_once DR.'/system/core/module-migration-plan.php';
require_once DR.'/system/storage/media-http.php';
require_once DR.'/tests/media-record-fixture.php';
// Count actual prepared reads on both fixture transports, without adding a
// production query observer or weakening native PDO qualification.
trait LibraryFixtureReadCounter {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
if(($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';
    class LibraryFixturePDO extends CmsFixturePDO {use LibraryFixtureReadCounter;}
    $db=new LibraryFixturePDO();
} else {
    class LibraryFixturePDO extends PDO {use LibraryFixtureReadCounter;}
    $db=new LibraryFixturePDO('sqlite::memory:',null,null,cms_database_pdo_options());
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=5000');
    CmsDatabaseConnections::remember($db,cms_database_adapter('sqlite'));
    foreach(cms_core_base_sql() as $sql)$db->exec($sql);
}
$m=cms_module_manifest_validate(json_decode(file_get_contents(DR.'/modules/text-library/module.json'),true,32,JSON_THROW_ON_ERROR),'text-library');
foreach(cms_module_ddl(file_get_contents(DR.'/modules/text-library/schema.sql'),'mod_text_library__') as $sql)$db->exec($sql);
$n=0;function ck($v,string $why): void {global $n;if(!$v)throw new LogicException($why);++$n;}
ck($m['schema_base']===6&&$m['schema_version']===6&&empty($m['schema_steps']),'one current library baseline');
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
$fields=['work_id'=>$work,'title'=>'Original','language'=>'sa-Deva','kind'=>'original','bibliography'=>'Fixture provenance','license'=>'Fixture license','attribution'=>'Fixture author','evidence'=>'PRIVATE evidence'];
$ed=$tx(fn(PDO $db)=>mod_text_library__save_edition($db,$fields));
ck(mod_text_library__row($db,'edition',$ed)['language']==='sa-deva','edition preserves the script in the normalized storage tag');
$browse=static fn(array $p=[])=>$tx(fn(PDO $db)=>mod_text_library__browse($db,$p+['number'=>1,'size'=>20,'collection'=>'','work'=>0,'edition'=>0,'section'=>0,'comparison'=>1,'q'=>'']));
$discovery=static fn(string $collection='')=>$tx(fn(PDO $db)=>iterator_to_array(mod_text_library__discovery_rows($db,['config'=>['collection'=>$collection]],'all'),false));
ck($discovery()===[],'draft absent from common discovery');
$generation=static fn()=>cms_core_event_generation($db,'public.catalog.changed');
$beforePublish=$generation();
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
ck($generation()===$beforePublish+2,'published editions signal common catalogue in their transaction');
// Independently traverse each ancestor chain, then compare the bounded
// recursive union and real SQL query counts in the same live snapshot.
$tx(function(PDO $db)use($ed,$tr,$leaf,$a,$source): void {
    $sections=cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id IN (?,?) ORDER BY id',[$ed,$tr])->fetchAll();
    $before=$db->reads;$expected=[];
    foreach($sections as $section) {
        $by=array_column(mod_text_library__ancestors($db,(int)$section['edition_id'],(int)$section['id']),null,'id');
        $id=(int)$section['id'];$path=[];$seen=[];
        while($id!==0) {
            if(!isset($by[$id])||isset($seen[$id])) continue 2;
            $seen[$id]=true;$r=$by[$id];
            if(($r['entry_id']!==null||$r['entry_revision']!==null)&&mod_text_library__public_source($db,$r)===null) continue 2;
            $path[]=mod_text_library__section_model($r);$id=(int)($r['parent_id']??0);
        }
        $expected[(int)$section['id']]=array_reverse($path);
    }
    $scalarReads=$db->reads-$before;
    $before=$db->reads;$cache=[];
    $batch=mod_text_library__visibility_batch($db,$sections,$cache,true);
    $batchReads=$db->reads-$before;
    ck($batch['paths']===$expected&&count($batch['paths'][$leaf])===34,'batched paths equal independent multi-edition traversal');
    ck($batchReads<$scalarReads,'batch reduces actual prepared reads');
    echo "LIBRARY_VISIBILITY_READS=$scalarReads->$batchReads\n";
    $pins=[['entry_id'=>$a,'entry_revision'=>1],['entry_id'=>$a,'entry_revision'=>999],['entry_id'=>$source,'entry_revision'=>1]];
    $sources=mod_text_library__public_sources($db,$pins);
    ck(count($sources)===2&&!isset($sources[mod_text_library__source_key($pins[1])]),'batch rejects stale pinned revision');
    $entries=cms_content_entries_many($db,[$a,$source,$a]);
    ck(count($entries)===2&&$entries[$a]===cms_content_entry($db,$a)&&$entries[$source]===cms_content_entry($db,$source),'shared root lookup matches scalar rows and deduplicates');
});
$discovered=$discovery();
ck(count(array_filter($discovered,static fn($r)=>$r['kind']==='text-library.work'))===1,'one work in common discovery');
ck(count(array_filter($discovered,static fn($r)=>$r['kind']==='text-library.edition'))===2,'published editions');
ck(count(array_filter($discovered,static fn($r)=>$r['kind']==='text-library.section'))===35,'all visible sections including deep hierarchy');
ck($discovery('other')===[]&&$discovery('history')===$discovered,'placement collection bound');
ck(!str_contains(json_encode($discovered),'PRIVATE'),'only discovery metadata');
$before=$generation();$db->beginTransaction();mod_text_library__withdraw($db,$ed,36,'1');$db->rollBack();
ck($generation()===$before&&$discovery()===$discovered,'withdrawal and signal roll back together');

ck($browse(['collection'=>'other','work'=>$work])['mode']==='missing','collection bound');
$sel=['work'=>$work,'edition'=>$ed,'section'=>$leaf];$r=$browse($sel);
ck(count($r['breadcrumbs'])===34,'arbitrary depth');
// The direct browse model already contains scalar work/edition/section records.
// Only the typed API projection wraps them in one-element lists.
$identityModel=$r;
$identity=mod_text_library__public_identity($identityModel);
ck($identity!==null&&$identity['params']===['tlw'=>$work,'tle'=>$ed,'tls'=>$leaf],'reader and discovery share exact resource identity');
ck(mod_text_library__public_identity(array_replace($identityModel,['q'=>'search']))===null,'search is not an indexable identity');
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
require __DIR__.'/text-library-model-search.php';
