<?php
// SPDX-License-Identifier: MIT
// Native tests in an owned file fixture; no installed user database.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/scheduler.php';
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';

function crash_title_audit_scheduler_checks(): void {
    CmsTitleIndexCandidate::withSqliteFileFixture('delete',
        static function(PDO $db,CmsTitleIndexCandidate $index,PDO $other,CmsTitleIndexCandidate $unused,string $file): void {
            $op=CMS_SCHEDULER_TITLE_AUDIT;$now=time();$id=cms_scheduler_system_id($op);
            $entry=static fn(int $i): string=>'c-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);
            cms_transaction($db,static function(PDO $db)use($index,$entry): void {
                cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-audit','Fixture')");
                $rows=[];$docs=[];
                for($i=1;$i<=130;++$i) {
                    $rows[]=[$entry($i),'fixture-audit','Title '.$i,'en','draft',0,1,1];
                    $docs[]=[$entry($i),'Fixture'];
                }
                cms_insert_batches($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES ',$rows);
                cms_insert_batches($db,'INSERT INTO core_content_documents(subject,body) VALUES ',$docs);
                crash_check($index->refreshInside([$entry(1)])===['indexed'=>1,'fallback'=>0],'scheduled fixture seed');
            });
            $refuse=static function(callable $fn,string $label): void {
                $denied=false;try {$fn();}catch(DomainException|InvalidArgumentException $e){$denied=true;}
                crash_check($denied,$label);
            };
            $refuse(fn()=>cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_set_inside($db,$op,60,0,$now)),'audit minimum period');
            $refuse(fn()=>cms_scheduler_system_poll($db,$op),'direct poll refused');
            $job=cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_set_inside($db,$op,300,0,$now));
            crash_check($job['state']==='queued'&&$job['job_id']===$id,'explicit operator audit configured');
            $claim=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
            $row=static fn()=>cms_query($other,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
            $cursor=static fn()=>cms_query($other,"SELECT payload FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_AUDIT_CURSOR])->fetchColumn();
            $a=$claim();crash_check($a!==null&&$a['job_id']===$id,'first audit lease');
            $refuse(fn()=>cms_scheduler_system_run_claim($db,$id,$a['lease_token'],static fn()=>[]),'no arbitrary poller replacement');
            crash_check(cms_scheduler_run_claim($db,$id,$a['lease_token'])==='yielded','first audit yields');
            $state=$row();$public=cms_scheduler_model($state)['last_result'];$private=json_decode($cursor(),true,8,JSON_THROW_ON_ERROR);
            crash_check($public===['outcome'=>'audited-page','title_index'=>['suite'=>1,'checked'=>64,'current'=>1,
                'missing'=>63,'stale'=>0,'mismatch'=>0,'fallback'=>0,'more'=>true]]&&$private['after']===$entry(64),
                'page aggregate and private committed cursor');
            crash_check(!str_contains(json_encode($public),$entry(64))&&(int)$db->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===1,
                'no source identity in result and no repair');
            crash_check(cms_scheduler_run_claim($db,$id,$a['lease_token'])==='stale','consumed lease cannot repeat audit');
            $b=$claim();crash_check($b!==null,'second lease');
            cms_query($db,'UPDATE core_scheduled_operations SET lease_until=? WHERE job_id=?',[time()-1,$id]);
            crash_check(cms_scheduler_run_claim($db,$id,$b['lease_token'])==='stale'&&json_decode($cursor(),true)['after']===$entry(64),
                'expired lease cannot advance cursor');
            $c=$claim();crash_check($c!==null&&$c['lease_token']!==$b['lease_token'],'expired lease reclaimed');
            // A failed result transaction must roll back cursor movement too.
            // This temporary trigger is fixture-only; it aborts just a changed
            // result publication, not the subsequent retry receipt.
            $db->exec("CREATE TEMP TRIGGER audit_fixture_abort BEFORE UPDATE OF last_result_json ON main.core_scheduled_operations
                WHEN NEW.last_result_json IS NOT OLD.last_result_json AND NEW.last_result_json IS NOT NULL
                BEGIN SELECT RAISE(ABORT,'fixture result interruption'); END");
            crash_check(cms_scheduler_run_claim($db,$id,$c['lease_token'])==='retry'&&json_decode($cursor(),true)['after']===$entry(64),
                'failed publication leaves last committed cursor');
            $db->exec('DROP TRIGGER temp.audit_fixture_abort');
            $state=$row();crash_check(cms_scheduler_model($state)['last_result']===$public,'failed page does not publish facts');
            // Move retry time to now in this synthetic runner, no real sleep.
            cms_query($db,'UPDATE core_scheduled_operations SET available_at=? WHERE job_id=?',[time(),$id]);
            $d=$claim();crash_check($d!==null&&cms_scheduler_run_claim($db,$id,$d['lease_token'])==='yielded','reclaimed page commits');
            crash_check(json_decode($cursor(),true)['after']===$entry(128)&&cms_scheduler_model($row())['last_result']['title_index']['missing']===64,
                'second page starts at prior committed key');
            cms_query($db,'UPDATE core_content_entries SET title=? WHERE entry_id=?',['Later title',$entry(1)]);
            $e=$claim();crash_check($e!==null&&cms_scheduler_run_claim($db,$id,$e['lease_token'])==='completed','last page completes occurrence');
            $state=$row();$end=cms_scheduler_model($state)['last_result'];
            crash_check($cursor()===false&&$end['title_index']['checked']===2&&!$end['title_index']['more']&&
                $state['state']==='queued'&&(int)$state['available_at']>time(),'completion clears cursor and schedules next occurrence');
            crash_check((int)$db->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===0,'earlier write invalidates without automatic repair');
            $configured=cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_set_inside($db,$op,300,(int)$state['revision'],time()));
            $f=$claim();crash_check($f!==null&&cms_scheduler_run_claim($db,$id,$f['lease_token'])==='yielded','new occurrence starts from beginning');
            crash_check(cms_scheduler_model($row())['last_result']['title_index']['missing']===64,'new pass detects earlier invalidation');
            $g=$claim();crash_check($g!==null,'lease before physical snapshot');
            $path=dirname($file).'/audit-copy.sqlite3';
            try {
                require_once dirname(__DIR__).'/system/core/db-snapshot.php';
                cms_db_snapshot_file($db,$path);
                $copy=cms_db_connect($path,true);
                crash_check(cms_query($copy,"SELECT 1 FROM core_records WHERE space='private' AND record_key=?",[CMS_TITLE_AUDIT_CURSOR])->fetchColumn()===false,
                    'sealed backup discards private audit cursor');
                $copied=cms_query($copy,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$id])->fetch();
                crash_check($copied['state']==='queued'&&$copied['lease_token']===null&&$copied['last_result_json']===null,
                    'sealed backup requeues audit and removes old observation');
                unset($copy);
                crash_check($row()['state']==='leased'&&$cursor()!==false,'backup never changes live scheduler');
            } finally {if(is_file($path)) unlink($path);}
            $paused=cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_pause_inside($db,$op,(int)$row()['revision'],time()));
            crash_check($paused['state']==='paused'&&$cursor()===false&&cms_scheduler_run_claim($db,$id,$g['lease_token'])==='stale','pause revokes lease and clears continuation');
            crash_check($claim()===null,'paused job not claimed');
            cms_rollback_snapshot($db,static fn(PDO $db)=>cms_core_verify_schema($db,CMS_DB_SCHEMA));
        });
    echo "DATABASE_TITLE_INDEX_SCHEDULER=PASS bounded=64 stale=refused retry=verified snapshot=verified read_only=yes\n";
}
