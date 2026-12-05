<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/backup-restore-plan.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function publication_fixture(PDO $db): void {
    $db->exec('PRAGMA foreign_keys=ON');$db->exec('PRAGMA trusted_schema=OFF');
    $db->exec('CREATE TABLE core_content_entries(entry_id TEXT PRIMARY KEY,state TEXT NOT NULL,publish_at INTEGER NOT NULL,title TEXT NOT NULL,thread_id TEXT) STRICT');
    $db->exec(cms_core_read_sql('content-delivery.sql'));
    $db->exec('PRAGMA user_version=38');
    $old='c-'.str_repeat('a',32);$first='c-'.str_repeat('b',32);$second='c-'.str_repeat('c',32);$draft='c-'.str_repeat('d',32);
    cms_query($db,"INSERT INTO core_content_entries(entry_id,state,publish_at,title) VALUES(?,'published',0,'existing')",[$old]);
    cms_query($db,'UPDATE core_content_publications SET opened_at=10 WHERE entry_id=?',[$old]);
    $db->exec("UPDATE sqlite_sequence SET seq=200 WHERE name='core_content_publications'");
    $initial=cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$old])->fetch();
    $entry=static fn($id,$state)=>['entry_id'=>$id,'state'=>$state,'publish_at'=>0,'title'=>'fixture','thread_id'=>null];
    $publication=static fn($seq,$id,$at)=>['seq'=>$seq,'entry_id'=>$id,'opened_at'=>$at];
    $data=['core_content_entries'=>[$entry($first,'published'),$entry($second,'published'),$entry($draft,'draft')],
        'core_content_publications'=>[$publication(77,$first,1),$publication(120,$second,2)]];
    $restore=static function(array $rows) use($db): int {
        $stream=fopen('php://temp','w+b');$manifest=['version'=>2,'kind'=>'selection','scope'=>['content/fixture/*/all'],'schema'=>38,'tables'=>[],'modules'=>[],'files'=>['selection/records.jsonl'=>str_repeat('0',64)],'external_count'=>0,'missing_media_count'=>0];
        try {
            foreach($rows as $table=>$items) {
                $schema=cms_query($db,"SELECT sql FROM sqlite_schema WHERE name=?",[$table])->fetchColumn();
                $manifest['tables'][$table]=['schema_sha256'=>hash('sha256',$schema),'columns'=>array_keys($items[0]),'count'=>count($items),'owner'=>'@content'];
                foreach($items as $row) cms_backup_stream_write($stream,['kind'=>'row','table'=>$table,'row'=>$row]);
            }
            return cms_transaction($db,static fn(PDO $db)=>cms_backup_restore_insert($db,$stream,$manifest));
        } finally {fclose($stream);}
    };
    $reject=static function(array $rows) use($restore,$db,$initial,$old,$first,$second): void {
        try {$restore($rows);throw new LogicException('Conflicting publication accepted.');}
        catch(DomainException|RuntimeException $e) {ck(true,'conflict rejected');}
        ck(cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$old])->fetch()===$initial,'existing publication preserved on rollback');
        ck(cms_query($db,'SELECT count(*) FROM core_content_entries WHERE entry_id IN (?,?)',[$first,$second])->fetchColumn()===0,'new entries rolled back');
        ck((int)$db->query("SELECT seq FROM sqlite_sequence WHERE name='core_content_publications'")->fetchColumn()===200,'sequence rolled back');
    };
    $bad=$data;$bad['core_content_publications'][0]['seq']=$initial['seq'];$reject($bad);
    $bad=$data;array_pop($bad['core_content_publications']);$reject($bad);
    $bad=$data;$bad['core_content_publications'][]=$publication(99,$first,3);$reject($bad);
    ck($restore($data)===5,'three entries and two exact publications inserted');
    foreach($data['core_content_publications'] as $row) ck(cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$row['entry_id']])->fetch()===$row,'archive seq and opened_at');
    ck(cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$old])->fetch()===$initial,'existing publication unchanged');
    ck(cms_query($db,'SELECT 1 FROM core_content_publications WHERE entry_id=?',[$draft])->fetchColumn()===false,'draft not published');
    ck((int)$db->query("SELECT seq FROM sqlite_sequence WHERE name='core_content_publications'")->fetchColumn()===200,'no artificial sequence advance');
    ck($restore($data)===0,'repeated restoration is identical');
    $bad=['core_content_publications'=>[$publication(78,$first,1)]];
    try {$restore($bad);throw new LogicException('Different existing entry marker accepted.');} catch(DomainException $e) {ck(true,'existing publication identity is protected');}
    cms_query($db,"UPDATE core_content_entries SET state='published' WHERE entry_id=?",[$draft]);
    ck((int)cms_query($db,'SELECT seq FROM core_content_publications WHERE entry_id=?',[$draft])->fetchColumn()===201,'next genuine publication advances preserved cursor');
    cms_db_integrity($db,true);ck(true,'integrity and foreign keys');
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
publication_fixture($db);
echo "PASS: $n publication restoration and rollback checks.\n";
