<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-history-fixture-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/temp',0700,true);
register_shutdown_function(static function(): void {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/content-language.php';
require_once $root.'/system/core/content-pages.php';
require_once $root.'/system/core/public-addresses.php';
require_once $root.'/system/core/backup-selection.php';
require_once $root.'/system/core/backup-restore-plan.php';
trait TranslationCounter {
    public int $reads=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class TranslationPDO extends CmsFixturePDO {use TranslationCounter;}$db=new TranslationPDO();
} else {
    class TranslationPDO extends PDO {use TranslationCounter;}
    $db=new TranslationPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
$n=0;function tu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function tu_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){tu_check(true,'reject');return;}throw new RuntimeException('Unexpected acceptance');}
function tu_id(int $i): string {return sprintf('%032x',$i);}
function tu_fields(string $title): array {return ['title'=>$title,'summary'=>'Résumé','body'=>'Text'];}
function tu_page(PDO $db,int $i,bool $typed=false): string {
    $id=tu_id($i);$title=$typed?'':'Original '.$i;
    cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,?,1,?)",[$id,'page-'.$i,$title,$title,$i,cms_content_page_empty_body()]);
    return $id;
}
function tu_entry(PDO $db,int $i,string $state='published',string $type='fixture'): string {
    $id='c-'.tu_id($i);
    cms_fixture_document_insert($db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,?,?,?,0,1,2)',[$id,$type,'Material '.$i,'Body','en',$state]);
    return $id;
}
$uid=tu_id(1);$id='c-'.$uid;$bound=tu_id(500);$other=tu_id(2);
cms_transaction($db,static function(PDO $db) use($uid,$id,$bound): void {
    foreach(['fixture','private'] as $type) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,$type]);
    cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'");
    tu_page($db,1);tu_page($db,2);tu_page($db,500,true);tu_entry($db,1);
    cms_query($db,"INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)",[$bound,$id]);
    cms_translation_record_write_inside($db,'page',$uid,'de',tu_fields('Seite'),0);
    cms_translation_record_write_inside($db,'material',$id,'de',tu_fields('Material DE'));
});
tu_check($db->query("SELECT 1 FROM sqlite_schema WHERE name='core_page_translations'")->fetchColumn()===false,'old physical table removed');
tu_check(cms_translation_record_read($db,'page',$uid,'de')===tu_fields('Seite')+['revision'=>1],'page read');
tu_check(cms_translation_record_read($db,'material',$id,'de')===tu_fields('Material DE')+['revision'=>1],'same suffix separate material');
tu_check(cms_content_translation($db,$id,'de')===tu_fields('Material DE')+['values'=>[]],'real material projection');
$write=static fn($kind,$subject,$locale,$fields,$revision=null)=>cms_transaction($db,fn()=>cms_translation_record_write_inside($db,$kind,$subject,$locale,$fields,$revision));
tu_reject(fn()=>cms_translation_record_write_inside($db,'page',$uid,'de',tu_fields('outside'),1));
tu_reject(fn()=>$write('page',$uid,'de',tu_fields('duplicate'),0));
tu_reject(fn()=>$write('page',$id,'de',tu_fields('wrong kind'),1));
tu_reject(fn()=>$write('material',$uid,'de',tu_fields('wrong kind')));
tu_reject(fn()=>$write('page',$uid,'de',null,0));
tu_reject(fn()=>$write('page',$uid,'de',tu_fields('overflow'),PHP_INT_MAX));
tu_reject(fn()=>$write('material',$id,'de',tu_fields('wrong CAS'),1));
tu_reject(fn()=>$write('page',$uid,'en_US',tu_fields('invalid locale'),0));
tu_reject(fn()=>$write('material',$id,'en',tu_fields('source language')));
tu_reject(fn()=>$write('page',$bound,'de',tu_fields('duplicate content'),0));
tu_reject(fn()=>cms_query($db,"UPDATE core_content_translations SET subject=? WHERE subject=? AND locale='de'",[$other,$uid]));
tu_reject(fn()=>cms_query($db,"UPDATE core_content_translations SET locale='fr' WHERE subject=? AND locale='de'",[$uid]));
tu_reject(fn()=>cms_query($db,"UPDATE core_content_translations SET revision=2 WHERE subject=? AND locale='de'",[$id]));
tu_reject(fn()=>cms_query($db,"INSERT INTO core_content_translations(subject,locale) VALUES(?,'de')",[str_repeat('f',32)]));
tu_reject(fn()=>cms_query($db,"INSERT INTO core_content_translations(subject,locale) VALUES(?,'de')",['c-'.str_repeat('f',32)]));
tu_reject(fn()=>cms_query($db,"INSERT INTO core_content_translations(subject,locale) VALUES(?,'de')",['x-'.str_repeat('f',32)]));
$write('page',$uid,'de',tu_fields('Revised'),1);
tu_check(cms_translation_record_read($db,'page',$uid,'de')===tu_fields('Revised')+['revision'=>2],'page CAS');
tu_reject(fn()=>$write('page',$uid,'de',null,1));
tu_check(cms_translation_record_read($db,'material',$id,'de')['title']==='Material DE','page CAS never alters material');
// Material translations retain parent-level CAS and dependent translated fields.
cms_transaction($db,static function(PDO $db) use($id): void {
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('fixture','caption','Caption','text')");
    cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'caption','Original')",[$id]);
    cms_content_write_translation($db,'fixture',$id,'fr',tu_fields('Français'),['caption'=>true],['caption'=>'Légende']);
});
tu_check(cms_content_translation($db,$id,'fr')===tu_fields('Français')+['values'=>['caption'=>'Légende']],'shared writer material header and field');
cms_transaction($db,fn()=>cms_content_write_translation($db,'fixture',$id,'fr',tu_fields(''),[],[],true));
tu_check(cms_query($db,"SELECT 1 FROM core_content_value_translations WHERE entry_id=? AND locale='fr'",[$id])->fetchColumn()===false,'language clear cascades parameter');
// Actual page list: one indexed localized query instead of a lookup for every
// page. Compare to the previous route + scalar lookup orchestration.
$GLOBALS['cms_host']=['primary'=>true,'origin'=>'https://example.test','locale'=>'de'];
$measure=[];$last=2;
foreach([20,100,401] as $count) {
    cms_transaction($db,static function(PDO $db) use($last,$count): void {
        for($i=$last+1;$i<=$count;++$i) {
            $page=tu_page($db,$i);cms_translation_record_write_inside($db,'page',$page,'de',tu_fields($i%4?'Seite '.$i:''),0);
        }
    });$last=$count;
    $db->reads=0;$old=[];
    $sql='SELECT p.uid,p.slug,p.name,p.title,p.modified,p.body_json,p.module,cp.entry_id FROM core_page_document_rows p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid WHERE p.access=1 AND p.published=1 AND p.sitemap=1 AND '.cms_site_section_visible_sql().' ORDER BY p.position,p.uid';
    foreach(cms_query($db,$sql,['']) as $row) {
        if ($row['entry_id']!==null) {
            $entry=cms_content_page_entry($db,$row['uid'],'de');
            if ($entry) $old[$row['uid']]=[$entry['title'],max((int)$entry['updated_at'],(int)$row['modified'])];
        } else {
            $tr=cms_translation_record_read($db,'page',$row['uid'],'de');$old[$row['uid']]=[$tr['title']??$row['title'],(int)$row['modified']];
        }
    }
    $before=$db->reads;$db->reads=0;$actual=[];
    foreach(cms_public_address_page_rows($db,'de') as $row) {
        if ($row['entry_id']!==null) $actual[$row['uid']]=[$row['material_title'],max((int)$row['material_modified'],(int)$row['modified'])];
        else $actual[$row['uid']]=[$row['translation_title']??$row['title'],(int)$row['modified']];
    }
    $after=$db->reads;tu_check($actual===$old,'exact page/typed title projection');
    tu_check($before===$count+2&&$after===1,'localized address query budget');
    $measure[]="$count ordinary + 1 typed:$before->$after";
}
// Check the common route gate still excludes every denied source, and empty
// material titles fall back while an authored blank title remains blank.
cms_transaction($db,static function(PDO $db): void {
    foreach([[501,'draft','fixture'],[502,'published','private']] as [$i,$state,$type]) {
        $p=tu_page($db,$i,true);$e=tu_entry($db,$i,$state,$type);cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$p,$e]);
        cms_translation_record_write_inside($db,'material',$e,'de',tu_fields('Hidden'),null);
    }
    foreach([503,504,505] as $i) tu_page($db,$i);
    cms_query($db,'UPDATE core_pages SET access=2 WHERE uid=?',[tu_id(503)]);
    cms_query($db,'UPDATE core_pages SET published=0 WHERE uid=?',[tu_id(504)]);
    cms_query($db,'UPDATE core_pages SET sitemap=0 WHERE uid=?',[tu_id(505)]);
    cms_translation_record_write_inside($db,'material','c-'.tu_id(1),'de',tu_fields(''));
});
$rows=array_column(iterator_to_array(cms_public_address_page_rows($db,'de'),false),null,'uid');
tu_check(!array_intersect_key($rows,array_fill_keys(array_map('tu_id',range(501,505)),true)),'denied routes absent');
tu_check($rows[$bound]['material_title']==='Material 1'&&$rows[tu_id(4)]['translation_title']==='','different fallback contracts retained');
// One physical selected-backup table, exact stored primary key, generated
// parent keys excluded from row stream, no unrelated translations exported.
$db->exec('CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER)');
$db->exec('CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY)');
cms_query($db,'INSERT INTO backup_entries VALUES(?,7)',[$id]);cms_query($db,'INSERT INTO backup_pages VALUES(?)',[$uid]);
$table='core_content_translations';$specs=cms_backup_table_specs();$where=$specs[$table];
tu_check(!isset($specs['core_page_translations'])&&!in_array('core_page_translations',cms_backup_core_tables(),true),'one backup owner');
$plan=implode(' ',array_column($db->query('EXPLAIN QUERY PLAN SELECT * FROM '.$table.' t WHERE '.$where)->fetchAll(),'detail'));
tu_check(str_contains($plan,'PRIMARY KEY (subject=?)')&&!str_contains($plan,'SCAN t'),'indexed selected translation query: '.$plan);
$stream=fopen('php://temp','w+b');
try {
    $spec=cms_backup_emit_table($db,$stream,$table,$where,[],'@content');
    tu_check($spec['count']===2&&$spec['columns']===['subject','locale','title','summary','body','revision'],'two selected translation rows, no generated columns');
    tu_check(count($spec['foreign_keys'])===2,'both parent FKs');
    $manifest=['version'=>2,'kind'=>'selection','scope'=>['content/fixture/*/all','page/'.$uid.'/all'],'schema'=>CMS_DB_SCHEMA,'tables'=>[$table=>$spec],
        'modules'=>[],'external_count'=>0,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
    rewind($stream);cms_backup_stream_verify($stream,$manifest);tu_check(true,'stream verified');
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);tu_check($preview['identical']===2&&$preview['ready_for_merge_review'],'identical preview');
    $otherCount=(int)$db->query('SELECT count(*) FROM core_content_translations')->fetchColumn()-2;
    cms_query($db,'DELETE FROM core_content_translations AS t WHERE '.$where);
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);tu_check($preview['absent']===2&&$preview['ready_for_merge_review'],'absent preview');
    $inserted=cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest));tu_check($inserted===2,'staged restore');
    tu_check((int)$db->query('SELECT count(*) FROM core_content_translations')->fetchColumn()===$otherCount+2,'unselected rows retained');
    tu_check(cms_translation_record_read($db,'page',$uid,'de')['revision']===2,'page CAS restored');
    tu_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest))===0,'idempotent restore');
} finally {fclose($stream);}
// The last translation revision (including a deletion) is part of every
// selection of its page; older text is included only with page history.
$write('page',$uid,'de',null,2);
$lineage=cms_history_translation_subject($uid,'de');
tu_check(cms_history_revision_head($db,'translation',$lineage)===3,'deleted high-water');
$db->exec('CREATE TEMP TABLE backup_page_history(uid TEXT PRIMARY KEY)');
$historyWhere=cms_backup_table_specs()['core_history_snapshots'];
$selectHistory=static fn()=>cms_query($db,"SELECT version FROM core_history_snapshots t WHERE (".$historyWhere.") AND kind='translation' AND subject=? ORDER BY version",[$lineage])->fetchAll(PDO::FETCH_COLUMN);
tu_check($selectHistory()===[3],'latest tombstone without full history');
cms_query($db,'INSERT INTO backup_page_history VALUES(?)',[$uid]);
tu_check($selectHistory()===[1,2,3],'all selected translation history');
$historyStream=fopen('php://temp','w+b');
try {
    $spec=cms_backup_emit_table($db,$historyStream,'core_history_snapshots',"kind='translation' AND subject=?",[$lineage],'@content');
    $manifest=['version'=>2,'kind'=>'selection','scope'=>['page/'.$uid.'/all'],'schema'=>CMS_DB_SCHEMA,'tables'=>['core_history_snapshots'=>$spec],
        'modules'=>[],'external_count'=>0,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
    cms_query($db,"DELETE FROM core_history_snapshots WHERE kind='translation' AND subject=?",[$lineage]);
    tu_check(cms_transaction($db,fn()=>cms_backup_restore_insert($db,$historyStream,$manifest))===3,'restore translation tombstone and history');
    tu_check(cms_translation_record_read($db,'page',$uid,'de')===null,'restore does not resurrect deleted text');
    $tableInfo=['columns'=>['subject','locale','title','summary','body','revision'],'primary'=>['subject','locale']];
    $old=['subject'=>$uid,'locale'=>'de']+tu_fields('Revised')+['revision'=>2];
    tu_check(cms_backup_restore_row($db,'core_content_translations',$tableInfo,$old)==='conflict','older archive cannot resurrect deleted translation');
    $write('page',$uid,'de',tu_fields('Recreated'),0);
    tu_check(cms_translation_record_read($db,'page',$uid,'de')['revision']===4,'new revision after backup restoration');
} finally {fclose($historyStream);}
// Page and material lifetimes remain independent.
cms_query($db,'DELETE FROM core_pages WHERE uid=?',[$uid]);
tu_check(cms_translation_record_read($db,'page',$uid,'de')===null&&cms_translation_record_read($db,'material',$id,'de')!==null,'page cascade independent');
cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE entry_id=?",[$id]);cms_query($db,'DELETE FROM core_content_pages WHERE entry_id=?',[$id]);cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$id]);
tu_check(cms_translation_record_read($db,'material',$id,'de')===null&&cms_translation_record_read($db,'page',tu_id(3),'de')!==null,'material cascade independent');
tu_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' unified translation, CAS, visibility, SQL budget and backup checks; '.implode(', ',$measure).".\n";
