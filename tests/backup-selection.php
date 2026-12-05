<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-backup-select-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/media',0700,true);
require dirname(__DIR__).'/system/content-backup.php';
require_once dirname(__DIR__).'/system/core/backup-selection.php';
require_once dirname(__DIR__).'/system/core/content.php';
require_once dirname(__DIR__).'/system/core/backup-recovery.php';
require __DIR__.'/media-record-fixture.php';
$n=0;function ck($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
try {
    $db=cms_db();
    $type=cms_content_type_save($db,['type_key'=>'backup-fixture','title'=>'Fixture','revision'=>0,'enabled'=>1,'comments'=>1]);
    cms_content_field_save($db,['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'field_key'=>'place','title'=>'Place','field_type'=>'text','public'=>1,'reply_input'=>1]);
    foreach(['asset'=>'file','related'=>'reference'] as $field=>$kind) cms_content_field_save($db,['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind,'public'=>1,'reply_input'=>1]);
    $other=cms_content_type_save($db,['type_key'=>'backup-other','title'=>'Other','revision'=>0,'enabled'=>1]);
    $parent=cms_content_set_save($db,['set_key'=>'backup-parent','title'=>'Parent','kind'=>'catalog','revision'=>0]);
    $child=cms_content_set_save($db,['set_key'=>'backup-child','title'=>'Child','kind'=>'catalog','revision'=>0,'parent_key'=>$parent]);
    $outside=cms_content_set_save($db,['set_key'=>'backup-outside','title'=>'Outside','kind'=>'catalog','revision'=>0]);
    $post=['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'entry_id'=>'','revision'=>0,'title'=>'Selected','body'=>'','summary'=>'','locale'=>'en','state'=>'published','values'=>['place'=>'','asset'=>'','related'=>''],'sets'=>[$child]];
    $a=cms_content_save($db,$post);
    $b=cms_content_save($db,array_replace($post,['title'=>'Not selected','sets'=>[$outside]]));
    $c=cms_content_save($db,array_replace($post,['type_key'=>$other,'type_revision'=>cms_content_type($db,$other)['revision'],'title'=>'Other type','values'=>[],'sets'=>[$child]]));
    $reply=static function(string $root,int $number,?int $parent=null,array $values=[]) use($db,$type): string {
        return cms_transaction($db,static function(PDO $db) use($root,$number,$parent,$type,$values) {
            $id=cms_content_insert_object($db,$type,null,['body'=>'Discussion','locale'=>'en','state'=>'published','thread_id'=>$root,'reply_no'=>$number,'parent_reply'=>$parent]);
            $fields=cms_content_reply_fields($db,$type);
            cms_content_write_values($db,$type,$id,$fields,['place'=>'Place '.$number]+$values);
            require_once dirname(__DIR__).'/system/core/content-media.php';cms_content_media_sync($db,$id);
            cms_content_history_append($db,$id);return $id;
        });
    };
    $reply($a,1);
    $selected=fixture_media($db,'selected.pdf','selected bytes');$unrelated=fixture_media($db,'unrelated.pdf','unrelated bytes');
    $selectedUrl=cms_media_url($selected['address']);$unrelatedUrl=cms_media_url($unrelated['address']);
    cms_query($db,"INSERT INTO core_media_claims(path) VALUES(?),(?)",[$selectedUrl,$unrelatedUrl]);
    foreach([[$a,$selectedUrl],[$b,$unrelatedUrl]] as [$id,$path])
        cms_query($db,"INSERT INTO core_media_references VALUES('@content','catalog',?,'fixture',?,0)",[$id,$path]);
    cms_module_prepare('news-digest');
    $prefix=cms_module_prefix('news-digest');
    foreach(['settings.dat','other.dat'] as $key)
        cms_query($db,'INSERT INTO '.$prefix.'records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,1)',['module:news-digest',$key,'text','fixture '.$key]);
    $catalog=cms_backup_catalog($db);
    ck($catalog['modules']['contact-inbox']['version']===null,'contact inbox not initialized');
    $clean=sps_backup_create_selected(true,['content/'.$type.'/'.$parent.'/all']);
    $cleanManifest=sps_backup_verify_archive(DR.'/data/backups/'.$clean.'.zip');
    ck($cleanManifest['tables']['core_content_entries']['count']===2,'ordinary content backup before delivery module initialization');
    ck(!isset($cleanManifest['tables'][cms_module_prefix('contact-inbox').'records'])&&cms_module_installed($db,'contact-inbox')===null,'backup does not initialize delivery storage');
    try {cms_backup_scope_validate(['module/contact-inbox/all'],$catalog);throw new LogicException('Uninitialized module accepted');}
    catch(DomainException $e) {ck(str_contains($e->getMessage(),'contact-inbox/all'),'resource-specific state diagnosis');}
    $beforeContact=sps_backup_create(true);
    cms_module_prepare('contact-inbox');
    $contactPrefix=cms_module_prefix('contact-inbox');
    $empty=sps_backup_create_selected(true,['module/contact-inbox/all']);
    $emptyManifest=sps_backup_verify_archive(DR.'/data/backups/'.$empty.'.zip');
    ck($emptyManifest['tables'][$contactPrefix.'records']['count']===0,'initialized empty module is valid');
    foreach([substr($a,2).'.dat',substr($b,2).'.dat','settings.dat'] as $key)
        cms_query($db,'INSERT INTO '.$contactPrefix.'records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,1)',
            ['module:contact-inbox',$key,'json','{"fixture":true}']);
    $newModule=sps_backup_create_selected(true,['module/contact-inbox/record/'.hash('sha256','settings.dat')]);
    $modulePlan=cms_recovery_selection($beforeContact,$newModule);
    ck($modulePlan['report']['ready_for_merge_review']&&in_array('contact-inbox',$modulePlan['report']['prepared_modules'],true),'rebuild missing schema from deployed package');
    $moduleReceipt=cms_recovery_selection($beforeContact,$newModule,'module-restored',$modulePlan['id']);
    $moduleDb=cms_db_connect(DR.'/data/temp/restore/module-restored/data/private/core/site.sqlite3');
    ck(cms_query($moduleDb,'SELECT record_key FROM '.$contactPrefix.'records')->fetchColumn()==='settings.dat','restore only selected module record');
    ck(cms_recovery_verify_stage('module-restored')['status']==='VERIFIED_STAGED_DATA','module recovery seal verified');
    $moduleDb=null;
    $catalog=cms_backup_catalog($db);
    ck(isset($catalog['types'][$type]['sets'][$parent],$catalog['modules']['news-digest']['records'][hash('sha256','settings.dat')]),'dynamic owners and group hierarchy');
    $scope=['content/'.$type.'/'.$parent.'/all','content/'.$type.'/'.$child.'/records','module/news-digest/record/'.hash('sha256','settings.dat')];
    // A base from the same site before the selected change.
    $baseId=sps_backup_create(true);
    $d=cms_content_save($db,array_replace($post,['title'=>'New recovery entry','sets'=>[$child]]));
    $replyFile=fixture_media($db,'reply-selected.txt','reply attachment');$replyUrl=cms_media_url($replyFile['address']);
    $replyRoot=$reply($d,2);$replyChild=$reply($d,3,2,['asset'=>$replyUrl,'related'=>$b]);
    // Force distinct archive and restore times and a gap in publication seq.
    // Deterministic: no dependence on the speed of the test host.
    cms_query($db,'UPDATE core_content_publications SET opened_at=1,seq=seq+100 WHERE entry_id=?',[$d]);
    $sourceMarker=cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$d])->fetch();
    $existingMarker=cms_query($db,'SELECT * FROM core_content_publications WHERE entry_id=?',[$a])->fetch();
    $id=sps_backup_create_selected(true,$scope);$file=DR.'/data/backups/'.$id.'.zip';
    $m=sps_backup_verify_archive($file);
    ck($m['tables']['core_content_entries']['count']===5,'group and type intersection, overlapping scopes deduplicated');
    ck($m['tables']['core_content_values']['count']===4,'selected reply values including file');
    ck($m['tables']['core_content_links']['count']===1&&($m['tables']['core_workspace_versions']['count']??0)===2,'reply outgoing link and file included');
    ck(!isset($m['tables']['core_content_comments'])&&$m['tables']['core_history_snapshots']['count']===5,'selected discussions and history share object storage');
    ck($m['tables'][$prefix.'records']['count']===1,'only selected module record');
    ck($m['tables'][$contactPrefix.'records']['count']===1,'only delivery linked to selected content');
    // Canonical record identity works independently of a named receiver.
    cms_query($db,'INSERT INTO '.$prefix.'records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,1)',
        ['module:news-digest',substr($a,2).'.dat','json','{"fixture":true}']);
    $linkedArchive=sps_backup_create_selected(true,['content/'.$type.'/'.$parent.'/records']);
    $linkedManifest=sps_backup_verify_archive(DR.'/data/backups/'.$linkedArchive.'.zip');
    ck($linkedManifest['tables'][$prefix.'records']['count']===1,'canonical linked record in another owned namespace');
    cms_query($db,'DELETE FROM '.$prefix.'records WHERE space=? AND record_key=?',['module:news-digest',substr($a,2).'.dat']);
    ck(array_keys($m['files'])===['selection/records.jsonl']&&($m['tables']['core_workspace_nodes']['count']??0)===2,'exact file selection without database');
    $stage=DR.'/verified';sps_backup_unpack($file,$stage);
    // A verified extracted stream is intentionally reused, including at EOF
    // and after partial reads. The result must not depend on cursor position.
    $stream=fopen($stage.'/selection/records.jsonl','rb');
    if (!$stream) throw new RuntimeException('Fixture stream unavailable.');
    try {
        $first=cms_backup_restore_preview($db,$stream,$m,DR);
        ck(feof($stream)&&$first['identical']>0,'preview consumed a nonempty verified stream');
        ck(cms_backup_restore_preview($db,$stream,$m,DR)===$first,'repeat preview at EOF');
        rewind($stream);fgets($stream);
        ck(cms_backup_restore_preview($db,$stream,$m,DR)===$first,'repeat preview after partial read');
    } finally {fclose($stream);}
    $text=file_get_contents($stage.'/selection/records.jsonl');
    ck(str_contains($text,'Selected')&&!str_contains($text,'Not selected')&&!str_contains($text,'Other type')&&!str_contains($text,'fixture other.dat'),'staged selected data');
    ck(is_file($stage.'/manifest.json')&&str_contains($text,$selected['node_id'])&&str_contains($text,hash('sha256','selected bytes'))&&!str_contains($text,$unrelated['node_id']),'staged manifest and payload');
    $mixed=sps_backup_create_selected(true,['content/*/'.$parent.'/records']);
    $m2=sps_backup_verify_archive(DR.'/data/backups/'.$mixed.'.zip');
    ck($mixed!==$id&&$m2['tables']['core_content_entries']['count']===3&&!isset($m2['tables']['core_content_comments']),'mixed group with records only');
    ck($m2['tables']['core_content_values']['count']===0,'root-only export omits reply values');
    ck($m2['tables']['core_content_links']['count']===0&&empty($m2['tables']['core_workspace_versions']['count']),'root-only export omits reply links and media');
    ck(empty($m2['tables']['core_workspace_versions']['count'])&&$m2['external_count']>0,'unrequested file is explicit dependency');
    ck(is_file($file),'another selection preserves prior copy');
    $basePath=DR.'/data/backups/'.$baseId.'.zip';$baseHash=hash_file('sha256',$basePath);
    $merge=cms_recovery_selection($baseId,$id);
    ck($merge['report']['ready_for_merge_review']&&$merge['report']['inserted']>0,'same-site selection dry run');
    $receipt=cms_recovery_selection($baseId,$id,'merge-fixture',$merge['id']);
    $restored=cms_db_connect(DR.'/data/temp/restore/merge-fixture/data/private/core/site.sqlite3');
    ck(cms_content_entry($restored,$d)['title']==='New recovery entry'&&cms_content_entry($restored,$b)['title']==='Not selected','staged insert preserves unrelated data');
    ck(cms_content_object($restored,$replyRoot)['thread_id']===$d&&cms_content_object($restored,$replyChild)['parent_reply']===2,'restore root and nested reply in dependency order');
    ck(cms_query($restored,'SELECT count(*) FROM core_content_publications WHERE entry_id IN (?,?)',[$replyRoot,$replyChild])->fetchColumn()==0,'restored replies never create publication markers');
    ck(cms_content_values($restored,$type,$replyChild)['place']['value']==='Place 3','nested reply parameter restored');
    ck(cms_content_values($restored,$type,$replyChild)['related']['value']===$b&&cms_content_values($restored,$type,$replyChild)['asset']['value']===$replyUrl,'reply links and file value restored');
    ck(fixture_media_read($restored,$replyFile['address'])==='reply attachment','reply file restored');
    ck((int)$restored->query('SELECT last_no FROM core_content_reply_counter')->fetchColumn()===3,'restore preserves reply counter');
    ck($receipt['status']==='STAGED_SELECTION'&&hash_file('sha256',$basePath)===$baseHash,'immutable source archive');
    ck(cms_query($restored,'SELECT * FROM core_content_publications WHERE entry_id=?',[$d])->fetch()===$sourceMarker,'archive publication sequence and historical time preserved');
    ck(cms_query($restored,'SELECT * FROM core_content_publications WHERE entry_id=?',[$a])->fetch()===$existingMarker,'pre-existing publication not replaced');
    ck((int)$restored->query("SELECT seq FROM sqlite_sequence WHERE name='core_content_publications'")->fetchColumn()>=(int)$sourceMarker['seq'],'publication cursor remains monotonic');
    $restored->beginTransaction();
    try {
        cms_query($restored,'UPDATE core_content_publications SET seq=seq+1000 WHERE entry_id=?',[$a]);
        $stream=fopen($stage.'/selection/records.jsonl','rb');
        try {
            $conflicted=cms_backup_restore_preview($restored,$stream,$m,DR.'/data/temp/restore/merge-fixture');
            ck(!$conflicted['ready_for_merge_review']&&$conflicted['tables']['core_content_publications']['conflict']>0,'pre-existing publication with different sequence is a conflict');
        } finally {fclose($stream);}
    } finally {$restored->rollBack();}
    $restored=null;
    $preview=sps_backup_preview_selected($file);
    ck($preview['schema_matches']&&$preview['identical']>0&&$preview['conflict']===0&&$preview['incompatible']===0,'preview of exact target');
    cms_query($db,"UPDATE core_content_entries SET title='Changed fixture' WHERE entry_id=?",[$a]);
    $preview=sps_backup_preview_selected($file);
    ck($preview['conflict']>0&&!$preview['ready_for_merge_review'],'changed target detected without overwrite');
    ck(cms_content_entry($db,$a)['title']==='Changed fixture','preview never writes to live database');
    $conflictBase=sps_backup_create(true);
    $conflict=cms_recovery_selection($conflictBase,$id);
    ck(!$conflict['report']['ready_for_merge_review']&&in_array('row-conflict',array_column($conflict['report']['issues'],'kind'),true),'conflict report contains row identity');
    try {cms_recovery_selection($conflictBase,$id,'conflict-fixture',$conflict['id']);throw new LogicException('Conflict published');} catch(DomainException $expected) {}
    ck(!file_exists(DR.'/data/temp/restore/conflict-fixture'),'conflict leaves no published stage');
    cms_transaction($db,fn()=>cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,[$selected['node_id']]));
    $previous=hash_file('sha256',$file);
    try {sps_backup_create_selected(true,$scope);throw new LogicException('Incomplete replacement accepted');} catch(RuntimeException $e) {}
    ck(hash_file('sha256',$file)===$previous,'missing requested file preserves previous archive');
    ck(cms_query($db,'SELECT count(*) FROM core_content_entries WHERE entry_id IN (?,?,?)',[$a,$b,$c])->fetchColumn()===3,'source data unchanged');
    // Damage an isolated snapshot, not the live fixture.
    $damaged=cms_db_connect(DR.'/data/temp/restore/module-restored/data/private/core/site.sqlite3');
    $damaged->exec('DROP TABLE '.$contactPrefix.'record_rows');
    try {cms_backup_module_inventory($damaged);throw new LogicException('Damaged registered module accepted');}
    catch(RuntimeException $e) {ck(str_contains($e->getMessage(),'contact-inbox'),'broken ownership diagnosed');}
    $damaged=null;
    try {cms_recovery_verify_stage('module-restored');throw new LogicException('Tampered stage accepted');}
    catch(RuntimeException $e) {ck(true,'sealed stage rejects tampering');}
    echo "PASS: $n SQLite/ZIP selection and staged restoration checks.\n";
} finally {sps_backup_remove_tree(DR);}
