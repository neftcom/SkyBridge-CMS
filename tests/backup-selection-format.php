<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/backup-validation.php';
require dirname(__DIR__).'/system/backup-retention.php';
$n=0;
function ck($ok): void {global $n;if (!$ok) throw new LogicException('Selection check '.($n+1));++$n;}
function rejected(callable $f): void {try {$f();}catch(RuntimeException|InvalidArgumentException|JsonException|TypeError $e){ck(true);return;}throw new LogicException('Unsafe selection accepted.');}
$uid=str_repeat('a',32);$record=str_repeat('b',64);
$scope=['module/ai-chat/group/conversation/'.$record,'module/news-digest/imports','content/article/album/records','page/'.$uid.'/history','content/*/empty/definition','module/contact-inbox/record/'.$record];
$sorted=$scope;sort($sorted,SORT_STRING);
ck(cms_backup_scope($scope)===$sorted);
ck(cms_backup_scope_hash($scope)===cms_backup_scope_hash(array_reverse($scope)));
ck(cms_backup_scope_hash($scope)!==cms_backup_scope_hash([$scope[0]]));
foreach([[],['content/*/*/all'],['content/article/album/access'],['content/article/album/definition'],['page/../all'],['module/../all'],['module/ai-chat/table/core_accounts;DROP'],['module/ai-chat/group/conversation/short'],['module/ai-chat/record/short'],['content/a/b/unknown'],['module/telegram/all','module/telegram/all'],[[]],['a'=>1]] as $bad) rejected(fn()=>cms_backup_scope($bad));
ck(cms_backup_sql_name('mod_ai_chat__turns')==='"mod_ai_chat__turns"');
rejected(fn()=>cms_backup_sql_name('t";DROP'));
$h=hash('sha256','fixture');$fileId=str_repeat('c',32);$address='/files/'.$fileId.'.pdf';$sha=hash('sha256','abc');
$desc=static fn(array $cols,int $count,string $owner='@content')=>['count'=>$count,'owner'=>$owner,'schema_sha256'=>$h,'columns'=>$cols,'foreign_keys'=>[]];
$manifest=['version'=>2,'kind'=>'selection','scope'=>['content/article/*/media'],'schema'=>60,
    'tables'=>['core_media_claims'=>$desc(['path'],3),'core_media_references'=>$desc(['path','record_key'],1),'mod_ai_chat__turns'=>$desc(['id','blob'],1,'ai-chat')],
    'modules'=>['ai-chat'=>['tables'=>['mod_ai_chat__turns']]],'external_count'=>1,'missing_media_count'=>1,
    'files'=>['selection/records.jsonl'=>$h]];
$rows=[
    ['kind'=>'row','table'=>'core_media_claims','row'=>['path'=>$address]],
    ['kind'=>'row','table'=>'core_media_claims','row'=>['path'=>'/files/other.pdf']],
    ['kind'=>'row','table'=>'core_media_claims','row'=>['path'=>'/files/missing.pdf']],
    ['kind'=>'row','table'=>'core_media_references','row'=>['path'=>$address,'record_key'=>'fixture']],
    ['kind'=>'row','table'=>'mod_ai_chat__turns','row'=>['id'=>1,'blob'=>['base64'=>base64_encode("0")]]],
    ['kind'=>'external','source'=>'core_media_references','target'=>'media','key'=>['path'=>'/files/other.pdf']],
    ['kind'=>'missing_media','path'=>'/files/missing.pdf']
];
$fileRows=[
    'core_workspaces'=>['workspace_id'=>CMS_MEDIA_WORKSPACE,'owner_account_id'=>null,'state'=>'media','revision'=>1,'created_at'=>1],
    'core_workspace_nodes'=>['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>$fileId,'parent_id'=>null,'name'=>'a.pdf','kind'=>'file','revision'=>1,'head_version'=>1,'deleted_at'=>null,'created_at'=>1,'updated_at'=>1],
    'core_file_payloads'=>['sha256'=>$sha,'bytes'=>3],
    'core_file_payload_chunks'=>['sha256'=>$sha,'ordinal'=>0,'data'=>['base64'=>base64_encode('abc')]],
    'core_workspace_versions'=>['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>$fileId,'version'=>1,'mime'=>'application/pdf','bytes'=>3,'sha256'=>$sha,'actor_id'=>1,'created_at'=>1]
];
foreach($fileRows as $table=>$row) {$manifest['tables'][$table]=$desc(array_keys($row),1);$rows[]=['kind'=>'row','table'=>$table,'row'=>$row];}
function verify_fixture(array $manifest,array $rows): void {
    $stream=fopen('php://temp','w+b');
    try {foreach($rows as $row) cms_backup_stream_write($stream,$row);rewind($stream);cms_backup_stream_verify($stream,$manifest);}
    finally {fclose($stream);}
}
verify_fixture($manifest,$rows);ck(true);
// Exercise the real preview's verification boundary even on a PHP build
// without PDO_SQLITE. The full database scenarios live in backup-selection.php.
require_once dirname(__DIR__).'/system/core/backup-restore-plan.php';
final class PreviewStreamProbe extends PDO {
    public int $calls=0;
    public function __construct(private $stream) {}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        if ($query!=='PRAGMA user_version'||ftell($this->stream)!==0) throw new LogicException('Preview did not rewind verified data.');
        ++$this->calls;throw new LogicException('verification-boundary');
    }
}
$stream=fopen('php://temp','w+b');
try {
    foreach($rows as $row) cms_backup_stream_write($stream,$row);
    $probe=new PreviewStreamProbe($stream);
    foreach(['eof','partial','start'] as $position) {
        if ($position==='eof') {fseek($stream,0,SEEK_END);fgetc($stream);}
        else {rewind($stream);if ($position==='partial') fgets($stream);}
        try {cms_backup_restore_preview($probe,$stream,$manifest,'unused');throw new LogicException('Preview skipped database boundary.');}
        catch(LogicException $e) {ck($e->getMessage()==='verification-boundary');}
    }
    ck($probe->calls===3);
    $invalid=$manifest;++$invalid['tables']['core_media_claims']['count'];
    rejected(fn()=>cms_backup_restore_preview($probe,$stream,$invalid,'unused'));
    ck($probe->calls===3); // invalid stream is rejected before database access
} finally {fclose($stream);}
$entries=[['name'=>'manifest.json','size'=>100],['name'=>'selection/records.jsonl','size'=>100]];
ck(sps_backup_preflight($manifest,$entries,['data/config/site-files'],100)['bytes']===100);
rejected(fn()=>sps_backup_preflight($manifest,$entries,['data/config/site-files'],99));
$bad=$manifest;$bad['files']['data/private/core/site.sqlite3']=$h;
rejected(fn()=>sps_backup_preflight($bad,[...$entries,['name'=>'data/private/core/site.sqlite3','size'=>1]],['data/config/site-files'],1000));
$bad=$manifest;$bad['files']['selection/evil.php']=$h;
rejected(fn()=>sps_backup_preflight($bad,[...$entries,['name'=>'selection/evil.php','size'=>1]],['data/config/site-files'],1000));
$bad=$manifest;$bad['tables']['core_accounts']=$desc(['password_hash'],0);
rejected(fn()=>cms_backup_selection_manifest($bad));
$bad=$manifest;$bad['modules']=[];
rejected(fn()=>cms_backup_selection_manifest($bad));
$bad=$manifest;$bad['tables']['core_media_claims']['count']=2;
rejected(fn()=>verify_fixture($bad,$rows));
$bad=$manifest;$bad['external_count']=0;
rejected(fn()=>verify_fixture($bad,$rows));
$bad=$manifest;$bad['files']['data/media/unowned.pdf']=$h;
rejected(fn()=>verify_fixture($bad,$rows));
$bad=$rows;$bad[4]['row']['blob']=['base64'=>'!'];
rejected(fn()=>verify_fixture($manifest,$bad));
$bad=$rows;$bad[5]['key']['path']=$address;
rejected(fn()=>verify_fixture($manifest,$bad));
$bad=$manifest;$bad['tables']['core_records']=$desc(['space','record_key'],1);
rejected(fn()=>verify_fixture($bad,[...$rows,['kind'=>'row','table'=>'core_records','row'=>['space'=>'private','record_key'=>'ai/connection.json']]]));
// Selected snapshots use the same validated identity as live history.
$version='20261205-010000-000000-01234567';
$pageRow=['kind'=>'page','subject'=>$uid,'version'=>$version,'snapshot'=>json_encode(['saved'=>1,'row'=>implode('<||>',['Title','Title','','','1','no/module','1','def/template','1','',$uid]),'article'=>['schema'=>'sps.article']],JSON_THROW_ON_ERROR),'created_at'=>1];
$selected=$manifest;$selected['tables']['core_history_snapshots']=$desc(array_keys($pageRow),1);
$recordRow=static fn(array $row)=>['kind'=>'row','table'=>'core_history_snapshots','row'=>$row];
verify_fixture($selected,[...$rows,$recordRow($pageRow)]);ck(true);
foreach([['subject'=>str_repeat('c',32)],['version'=>'invalid'],['kind'=>'template'],['snapshot'=>'{}'],['version'=>2]] as $bad)
    rejected(fn()=>verify_fixture($selected,[...$rows,$recordRow(array_replace($pageRow,$bad))]));
$materialId='c-'.$uid;$materialRow=['kind'=>'material','subject'=>$materialId,'version'=>1,'snapshot'=>json_encode(['entry'=>['entry_id'=>$materialId,'revision'=>1],'sets'=>[],'values'=>[],'translations'=>[]],JSON_THROW_ON_ERROR),'created_at'=>1];
$selected['tables']['core_history_snapshots']['count']=2;
$materialRecord=$recordRow($materialRow);
verify_fixture($selected,[...$rows,$recordRow($pageRow),$materialRecord]);ck(true);
$materialRecord['row']['version']=2;
rejected(fn()=>verify_fixture($selected,[...$rows,$recordRow($pageRow),$materialRecord]));
$blank=['storage'=>'records','version'=>null,'records'=>[],'groups'=>[],'tables'=>[],'shared'=>['delivery']];
ck(cms_backup_module_scope_error(null,['module','contact-inbox','all'])!==null);
foreach(['all','record','group','table'] as $part)
    ck(str_contains(cms_backup_module_scope_error($blank,['module','contact-inbox',$part]),'not initialized'));
foreach(['placements','media','delivery'] as $part)
    ck(cms_backup_module_scope_error($blank,['module','contact-inbox',$part])===null);
$empty=array_replace($blank,['version'=>1,'tables'=>['mod_contact_inbox__records']]);
ck(cms_backup_module_scope_error($empty,['module','contact-inbox','all'])===null);
ck(cms_backup_module_scope_error($empty,['module','contact-inbox','table','mod_contact_inbox__records'])===null);
ck(cms_backup_module_scope_error($empty,['module','contact-inbox','record',$record])!==null);
$identity=['id'=>1,'login'=>'one','email'=>'one@example.test','created_at'=>1];
$digest=cms_backup_identity_digest('core_accounts',$identity);
ck($digest===cms_backup_identity_digest('core_accounts',$identity+['password_hash'=>'not exported']));
ck($digest!==cms_backup_identity_digest('core_accounts',array_replace($identity,['login'=>'other'])));
ck($digest!==cms_backup_identity_digest('core_accounts',array_replace($identity,['created_at'=>2])));
$identityRow=['kind'=>'external','source'=>'mod_ai_chat__turns','target'=>'core_accounts','key'=>['id'=>1],'identity'=>$digest];
$extra=$manifest;$extra['external_count']++;
verify_fixture($extra,[...$rows,$identityRow]);ck(true);
// The batch stream works without a database driver and preserves all rows,
 // dependency order and oversized records (single-record processing).
$batchStream=fopen('php://temp/maxmemory:1048576','w+b');$batchRows=[];
for($i=0;$i<130;++$i) $batchRows[]=['kind'=>'row','table'=>'fixture','row'=>['id'=>$i]];
for($i=0;$i<65;++$i) $batchRows[]=['kind'=>'external','target'=>'core_accounts','key'=>['id'=>$i]];
$batchRows[]=['kind'=>'missing_media','path'=>'/files/missing.pdf'];
$batchRows[]=['kind'=>'row','table'=>'fixture','row'=>['data'=>str_repeat('a',2200000)]];
$batchRows[]=['kind'=>'row','table'=>'fixture','row'=>['id'=>131]];
foreach($batchRows as $r) cms_backup_stream_write($batchStream,$r);
rewind($batchStream);$batches=iterator_to_array(cms_backup_restore_batches($batchStream),false);fclose($batchStream);
ck(array_map('count',$batches)===[64,64,2,64,1,1,1,1]&&array_merge(...$batches)===$batchRows);
$identityRow['identity']='invalid';
rejected(fn()=>verify_fixture($extra,[...$rows,$identityRow]));
unset($identityRow['identity']);
rejected(fn()=>verify_fixture($extra,[...$rows,$identityRow]));
$hash=cms_backup_scope_hash($scope);
$ids=['2026-11-28-p'.$hash,'2026-11-27-p'.$hash,'2026-11-26-p'.$hash,'2026-11-26','2026-11-26-p'.str_repeat('c',64)];
ck(sps_backup_retention_candidates($ids,$ids[0],2)===[$ids[2]]);
echo "PASS: $n scoped backup format, ownership, coverage and retention checks.\n";
