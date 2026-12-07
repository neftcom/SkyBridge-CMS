<?php
// SPDX-License-Identifier: MIT
// Real installed SQLite lifecycle and independent checkpoint, using the
// existing temporary DR of database-update.php. No user site is opened.
if(PHP_SAPI!=='cli'||!function_exists('ck')||!defined('DR')) exit(2);
require_once dirname(__DIR__).'/system/core/scheduler.php';
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';

function title_repair_scheduler_checks(PDO $db): void {
    $op=CMS_SCHEDULER_TITLE_REPAIR;$id=cms_scheduler_system_id($op);
    $entry=static fn(int $i): string=>'c-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);
    cms_transaction($db,static function(PDO $db)use($entry): void {
        cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('repair-fixture','Fixture')");
        $entries=[];$docs=[];
        for($i=1;$i<=66;++$i) {
            $entries[]=[$entry($i),'repair-fixture','Title '.$i,'en','draft',0,1,1];
            $docs[]=[$entry($i),'Fixture'];
        }
        cms_insert_batches($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES ',$entries);
        cms_insert_batches($db,'INSERT INTO core_content_documents(subject,body) VALUES ',$docs);
    });
    $row=static fn()=>cms_scheduler_title_repair_row($db);
    $grant=static fn()=>cms_scheduler_title_repair_read($db);
    $claim=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
    $count=static fn()=>(int)$db->query('SELECT count(*) FROM core_title_index_state')->fetchColumn();
    $canonical=static fn()=>cms_query($db,"SELECT entry_id,title,revision FROM core_content_entries WHERE type_key='repair-fixture' ORDER BY entry_id")->fetchAll();
    $source=$canonical();
    // Generic recurring scheduling, direct polling and direct mutation
    // calls cannot substitute for explicit approval.
    reject(fn()=>cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_set_inside($db,$op,300,0,time())));
    reject(fn()=>cms_scheduler_system_poll($db,$op));
    reject(fn()=>cms_transaction($db,fn(PDO $db)=>CmsTitleIndexCandidate::repairScheduledInside($db,null,64)));
    reject(fn()=>cms_scheduler_title_repair_enqueue($db,1,null));
    $memory=cms_db_connect(':memory:');
    reject(fn()=>cms_scheduler_title_repair_enqueue($memory,0,null));unset($memory);
    $queue=cms_scheduler_title_repair_enqueue($db,0,null);
    ck($queue['status']==='QUEUED'&&$queue['counts']['missing']===64&&$queue['next_after']===$entry(64)&&
        $queue['job']['state']==='queued'&&$queue['job']['repeat_seconds']===0&&$count()===0);
    $approval=$grant();ck($approval!==null&&$approval['checkpoint']===$queue['checkpoint']&&
        cms_db_checkpoint_verify($queue['checkpoint'])['database']['sha256']===$approval['checkpoint_sha256']);
    reject(fn()=>cms_scheduler_title_repair_enqueue($db,$queue['job']['revision'],null));
    $a=$claim();ck($a!==null&&$a['job_id']===$id);
    reject(fn()=>cms_scheduler_system_run_claim($db,$id,$a['lease_token'],static fn()=>[]));
    cms_query($db,'UPDATE core_scheduled_operations SET lease_until=? WHERE job_id=?',[time()-1,$id]);
    ck(cms_scheduler_run_claim($db,$id,$a['lease_token'])==='stale'&&$grant()===$approval&&$count()===0);
    $b=$claim();ck($b!==null&&$b['lease_token']!==$a['lease_token']);
    ck(cms_scheduler_run_claim($db,$id,$b['lease_token'])==='completed');
    $done=cms_scheduler_model($row());$result=$done['last_result'];
    ck($done['state']==='completed'&&$result['outcome']==='repaired-page'&&$result['before']['missing']===64&&
        $result['title_index']['current']===64&&$result['title_index']['more']&&$result['repaired']===64&&$grant()===null);
    ck($count()===64&&$canonical()===$source&&$claim()===null&&!str_contains(json_encode($result),$entry(64)));
    ck(cms_scheduler_run_claim($db,$id,$b['lease_token'])==='stale'&&$count()===64);
    $clean=cms_scheduler_title_repair_enqueue($db,$done['revision'],null);
    ck($clean['status']==='NO_REPAIR_NEEDED'&&$clean['next_after']===$entry(64)&&$row()['state']==='completed');
    // A snapshot of pending approval must never carry an executable grant.
    $next=cms_scheduler_title_repair_enqueue($db,$done['revision'],$entry(64));$lease=$claim();
    ck($next['status']==='QUEUED'&&$next['counts']['missing']===2&&$lease!==null);
    $file=dirname(cms_db_path()).'/repair-copy.sqlite3';
    try {
        cms_db_snapshot_file($db,$file);
        $copy=cms_db_connect($file,true);
        $copied=cms_scheduler_title_repair_row($copy);
        ck($copied['state']==='cancelled'&&$copied['lease_token']===null&&
            cms_scheduler_title_repair_read($copy)===null&&(int)$copy->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===0);
        unset($copy);
        ck($row()['state']==='leased'&&$grant()!==null&&$count()===64);
    } finally {if(is_file($file)) unlink($file);}
    $cancelled=cms_transaction($db,fn(PDO $db)=>cms_scheduler_system_pause_inside($db,$op,(int)$row()['revision'],time()));
    ck($cancelled['state']==='cancelled'&&$grant()===null&&cms_scheduler_run_claim($db,$id,$lease['lease_token'])==='stale');
    // A byte-changed checkpoint is not an authorization to repair.
    $bad=cms_scheduler_title_repair_enqueue($db,$cancelled['revision'],$entry(64));
    file_put_contents(cms_db_checkpoint_directory($bad['checkpoint']).'/site.sqlite3','tampered',FILE_APPEND);
    $lease=$claim();ck($lease!==null&&cms_scheduler_run_claim($db,$id,$lease['lease_token'])==='denied');
    $denied=cms_scheduler_model($row());
    ck($denied['state']==='denied'&&$denied['last_result']===['outcome'=>'not-confirmed']&&$grant()===null&&$count()===64&&$canonical()===$source);
    // A changed identity page requires a fresh approval, not a broader repair.
    $changed=cms_scheduler_title_repair_enqueue($db,$denied['revision'],$entry(64));
    ck($changed['status']==='QUEUED');
    // Entry and authoritative document share a deferred FK boundary.
    cms_transaction($db,static function(PDO $db) use($entry): void {
        cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at)
            VALUES(?,'repair-fixture','Extra','en','draft',0,1,1)",[$entry(67)]);
        cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$entry(67),'Fixture']);
    });
    $lease=$claim();ck($lease!==null&&cms_scheduler_run_claim($db,$id,$lease['lease_token'])==='denied'&&$count()===64&&$grant()===null);
    cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$entry(67)]);
    $last=cms_scheduler_title_repair_enqueue($db,(int)$row()['revision'],$entry(64));
    $lease=$claim();ck($last['status']==='QUEUED'&&$lease!==null&&cms_scheduler_run_claim($db,$id,$lease['lease_token'])==='completed');
    $done=cms_scheduler_model($row());
    ck($done['last_result']['repaired']===2&&!$done['last_result']['title_index']['more']&&$count()===66&&
        $canonical()===$source&&$grant()===null&&$claim()===null);
    $check=cms_rollback_snapshot($db,static fn(PDO $db)=>CmsTitleIndexCandidate::auditScheduledInside($db,$entry(64),64));
    ck($check['counts']['current']===2&&!$check['counts']['more']);
    cms_db_integrity($db,true);
    echo "DATABASE_TITLE_INDEX_REPAIR_SCHEDULER=PASS bounded=64 checkpoint=verified stale=refused revoked=verified one_shot=yes\n";
}
