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
require_once $root.'/system/core/backup-selection.php';
require_once $root.'/system/core/backup-restore-plan.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$db->exec('PRAGMA user_version='.CMS_DB_SCHEMA);
$n=0;function hu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function hu_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|JsonException $e){hu_check(true,'reject');return;}throw new LogicException('Expected rejection');}
function hu_json(array $v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
function hu_material(string $id,int $version): string {
    return hu_json(['entry'=>['entry_id'=>$id,'revision'=>$version,'body'=>'<a href="/files/history-only.pdf">Old</a>'],'sets'=>[],'values'=>[],'translations'=>[]]);
}
function hu_page(string $id,int $version): string {
    return hu_json(['saved'=>$version,'row'=>implode('<||>',['Title','Title','','','1','no/module','1','def/template','1','',$id]),'article'=>['schema'=>'sps.article','source_html'=>'old']]);
}
function hu_template(array $context,int $time): string {return hu_json(['schema'=>'sps.editor.draft','version'=>1,'updated'=>$time,'context'=>$context,'data'=>['source'=>['source '.$time]]]);}
$a=str_repeat('a',32);$b=str_repeat('b',32);$material='c-'.$a;$other='c-'.$b;$reply='c-'.str_repeat('c',32);
$context=['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/page.php','base'=>str_repeat('d',64)];$template=cms_history_draft_identity($context);
$db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')");
foreach([$material,$other] as $id) cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Title','','en','draft',0,1,1)",[$id]);
cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'fixture','','Reply','en','pending',0,1,1,?,1)",[$reply,$material]);
// Mixed revision kinds and overlapping IDs share one physical table, with
// numeric material ordering and independent page/template histories.
$versions=[];$templates=[];
cms_transaction($db,static function(PDO $db) use($a,$b,$material,$other,$reply,$template,$context,&$versions,&$templates): void {
    foreach([1,2,10,101] as $v) cms_history_append_inside($db,'material',$material,$v,hu_material($material,$v),$v);
    foreach([$other,$reply] as $id) cms_history_append_inside($db,'material',$id,1,hu_material($id,1),1);
    foreach([1,2,10] as $v) {
        $stamp=sprintf('20261205-010000-%06d-01234567',$v);$versions[]=$stamp;
        cms_history_append_inside($db,'page',$a,$stamp,hu_page($a,$v),$v);
        cms_history_append_inside($db,'page',$b,$stamp,hu_page($b,$v),$v);
    }
    foreach(range(1,401) as $i) {
        $v=hu_template($context,$i);$key=cms_history_token($v);$templates[]=$key;
        cms_history_append_inside($db,'template',$template,$key,$v,1000-$i);
    }
});
hu_check(array_column(cms_history_list($db,'material',$material),'version')===[101,10,2,1],'numeric revisions');
hu_check(cms_history_count($db,'page',$a)===3&&cms_history_count($db,'material',$other)===1,'kind and subject isolation');
hu_check(array_column(cms_history_list($db,'page',$a),'version')===array_reverse($versions),'page stamp order');
hu_check(cms_history_list($db,'template',$template,1,1)===[['version'=>$templates[399],'saved'=>400,'base'=>$context['base']]],'captured clock, not append clock');
hu_check(cms_history_time($db,'template',$template,$templates[400])===599,'original append clock');
hu_check(cms_history_time($db,'page',$a,'20261205-010000-000000-01234567')===false,'missing revision time');
$pair=cms_history_material_pair($db,$material,101,'previous');hu_check($pair['target']===10&&$pair['other']===hu_material($material,10),'previous numeric revision');
$paths=iterator_to_array(cms_history_paths($db),false);hu_check(count($paths)===413&&count(array_unique($paths))===413,'all snapshot identities enumerated once');
foreach([['material',$material,10],['page',$a,$versions[1]],['template',$template,$templates[400]]] as [$kind,$id,$v]) {
    $key=cms_history_key($kind,$id,$v);$path=DR.'/data/history/'.$key;
    hu_check(cms_history_logical_identity($key)===[$kind,$id,$v],'logical identity exact');
    hu_check(in_array($key,$paths,true)&&sps_record_read_bytes($path,false,$db)===cms_history_read_raw($db,$kind,$id,$v),'logical reader same physical snapshot');
}
// Primary key lookup/range and template order index; no temporary payload sort.
foreach([
    ["SELECT version,created_at AS saved FROM core_history_snapshots WHERE kind=? AND subject=? ORDER BY version DESC",['material',$material],'PRIMARY KEY'],
    ["SELECT version,captured_at AS saved,base_token AS base FROM core_history_snapshots WHERE kind='template' AND subject=? ORDER BY captured_at DESC,version DESC",[$template],'core_history_template_order']
] as [$sql,$args,$index]) {
    $plan=implode(' ',array_column(cms_query($db,'EXPLAIN QUERY PLAN '.$sql,$args)->fetchAll(),'detail'));
    hu_check(str_contains($plan,$index)&&!str_contains($plan,'TEMP B-TREE'),'indexed catalogue: '.$plan);
}
// The old physical stores cannot be written; strict typed IDs and material FK.
hu_check($db->query("SELECT 1 FROM sqlite_schema WHERE name='core_content_history'")->fetchColumn()===false,'retired material history table absent');
hu_reject(fn()=>cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('history',?,'json','{}',1)",[cms_history_key('page',$a,$versions[0])]));
foreach([['material',$material,'3'],['material','c-'.str_repeat('f',32),3],['page',$a,3],['page',$a,'20261205-010000-xxxxxx-01234567'],['template',$a,str_repeat('e',64)]] as [$kind,$id,$v])
    hu_reject(fn()=>cms_query($db,'INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES(?,?,?,?,1)',[$kind,$id,$v,'{}']));
hu_reject(fn()=>cms_query($db,"UPDATE core_history_snapshots SET snapshot='{}' WHERE kind='material' AND subject=? AND version=1",[$material]));
hu_check(cms_history_read_raw($db,'material',$material,1)===hu_material($material,1),'SQL update cannot alter immutable snapshot');
$badContext=array_replace($context,['id'=>'base-minimal/site/bad.php']);$badSubject=cms_history_draft_identity($badContext);
$badRaw=hu_json(['schema'=>'sps.editor.draft','version'=>1,'updated'=>'1','context'=>$badContext,'data'=>[]]);$badVersion=cms_history_token($badRaw);
hu_reject(fn()=>cms_transaction($db,fn()=>cms_history_append_inside($db,'template',$badSubject,$badVersion,$badRaw,1)));
cms_query($db,"INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('template',?,?,?,1)",[$badSubject,$badVersion,$badRaw]);
hu_reject(fn()=>cms_history_list($db,'template',$badSubject));
hu_reject(fn()=>cms_history_read_raw($db,'template',$badSubject,$badVersion));
cms_query($db,"DELETE FROM core_history_snapshots WHERE kind='template' AND subject=?",[$badSubject]);
// Use actual backup scope predicate and actual stream exporter/restore, not a
// second implementation. Only root+reply history and the selected page leave
// the database; no template history or general records are exportable.
$db->exec('CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER);');
$db->exec('CREATE TEMP TABLE backup_page_history(uid TEXT PRIMARY KEY); CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY);');
cms_query($db,'INSERT INTO backup_entries VALUES(?,7)',[$material]);
cms_query($db,'INSERT INTO backup_page_history VALUES(?)',[$a]);
$specs=cms_backup_table_specs();$table='core_history_snapshots';
hu_check(!array_intersect(['core_records','core_record_rows','core_content_history'],array_keys($specs))&&!in_array('core_records',cms_backup_core_tables(),true),'no general record export');
$plan=implode(' ',array_column($db->query('EXPLAIN QUERY PLAN SELECT * FROM core_history_snapshots AS t WHERE '.$specs[$table])->fetchAll(),'detail'));
hu_check(substr_count($plan,'SEARCH t USING PRIMARY KEY (kind=? AND subject=?)')>=2&&!str_contains($plan,'SCAN t'),'material/page scope uses subject keys: '.$plan);
hu_check(str_contains($plan,'SEARCH h USING PRIMARY KEY (kind=? AND subject=?)'),'latest translation revision uses subject key: '.$plan);
$stream=fopen('php://temp','w+b');
try {
    $spec=cms_backup_emit_table($db,$stream,$table,$specs[$table],[],'@content');
    hu_check($spec['count']===8&&$spec['columns']===['kind','subject','version','snapshot','created_at'],'one export table, generated columns excluded');
    hu_check(count($spec['foreign_keys'])===1&&$spec['foreign_keys'][0]['from']==='material_id','cascade FK represented');
    $manifest=['version'=>2,'kind'=>'selection','scope'=>['content/fixture/*/all','page/'.$a.'/history'],'schema'=>CMS_DB_SCHEMA,'tables'=>[$table=>$spec],
        'modules'=>[],'external_count'=>0,'missing_media_count'=>0,'files'=>['selection/records.jsonl'=>str_repeat('0',64)]];
    rewind($stream);cms_backup_stream_verify($stream,$manifest);hu_check(true,'verified mixed snapshot stream');
    rewind($stream);$rows=[];while (($line=fgets($stream))!==false) {$r=json_decode($line,true,32,JSON_THROW_ON_ERROR);$rows[]=$r['row'];}
    hu_check(count(array_filter($rows,static fn($r)=>$r['kind']==='material'))===5&&count(array_filter($rows,static fn($r)=>$r['kind']==='page'))===3,'material root/reply and page only');
    hu_check(!array_filter($rows,static fn($r)=>in_array($r['subject'],[$other,$b,$template],true)),'private and unselected subjects excluded');
    $before=cms_backup_restore_preview($db,$stream,$manifest,DR);hu_check($before['identical']===8&&$before['ready_for_merge_review'],'identical preview');
    // Delete only the selected snapshots in the disposable fixture, then use
    // the real insert-only staged recovery writer to restore those rows.
    cms_query($db,'DELETE FROM core_history_snapshots AS t WHERE '.$specs[$table]);
    $preview=cms_backup_restore_preview($db,$stream,$manifest,DR);hu_check($preview['absent']===8&&$preview['ready_for_merge_review'],'missing snapshots preview');
    $inserted=cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest));hu_check($inserted===8,'restored snapshots');
    $after=cms_backup_restore_preview($db,$stream,$manifest,DR);hu_check($after['identical']===8&&$after['ready_for_merge_review'],'restore identity and bytes');
    hu_check(cms_history_count($db,'template',$template)===401&&cms_history_count($db,'page',$b)===3,'other histories untouched');
    $retry=cms_transaction($db,fn()=>cms_backup_restore_insert($db,$stream,$manifest));hu_check($retry===0,'idempotent restore');
} finally {fclose($stream);}
// Keep material cascade and independent page/template retention.
cms_transaction($db,fn()=>cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$material]));
hu_check(cms_history_count($db,'material',$material)===0&&cms_history_count($db,'material',$reply)===0,'material and replies cascade');
hu_check(cms_history_count($db,'material',$other)===1&&cms_history_count($db,'page',$a)===3&&cms_history_count($db,'template',$template)===401,'independent lifetimes');
hu_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n unified snapshot schema, indexed catalog, mixed selection and staged restore checks.\n";
