<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
// The complete inventory/export is the same engine, not another archive
// format. It includes every installed-schema candidate in this edition.
$ids=[];
foreach(cms_module_installation_packages() as $id=>$package)
    if($package['storage']!=='core') $ids[]=$id;
sort($ids,SORT_STRING);
$full=new CmsPortableDataFixture($ids);
$stats=$full->plan->summary();
pt_check(count($full->plan->tables)===count($full->physical->tables)&&$stats['modules']===count($ids),'every physical relation and module has an explicit disposition');
foreach(['core_account_challenges','core_native_grants','core_user_sessions','mod_ai_chat__guest_sessions'] as $name)
    if(isset($full->plan->tables[$name])) pt_check($full->plan->tables[$name]['mode']==='credentials','ephemeral credentials explicitly excluded');
pt_check($full->plan->tables['core_content_publications']['mode']==='reconcile'&&
    $full->plan->tables['core_operation_events']['mode']==='history'&&
    $full->plan->tables['core_workspace_nodes']['mode']==='ordered'&&
    $full->plan->tables['core_workspace_grants']['identity']===['grant_id','counter'],'historical, trigger and durable sequence policies explicit');
$fullSrc=$full->plan->sqliteFixture();
$payments=isset($full->plan->modules['payments']);
$chartModules=array_values(array_intersect(['astro-natal','astro-jyotish'],$ids));
require __DIR__.'/database-portable-seed.php';
$seedFull($fullSrc);
$libraryBurn=isset($full->plan->modules['text-library'])?pt_library_burn($fullSrc,true):[];
cms_query($fullSrc,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at)
    VALUES('private','events/title-index-repair.json','json','{}',1,1)");
pt_reject(fn()=>$full->export($fullSrc,null,$budget),'complete transfer rejects local repair grant');
cms_query($fullSrc,"DELETE FROM core_records WHERE space='private' AND record_key='events/title-index-repair.json'");
cms_query($fullSrc,"INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at)
    VALUES(?,NULL,?,'system.database.title-repair-page','{}',1,1,1,1)",[str_repeat('a',32),str_repeat('a',32)]);
pt_reject(fn()=>$full->export($fullSrc,null,$budget),'complete transfer rejects pending repair even without grant');
cms_query($fullSrc,'DELETE FROM core_scheduled_operations WHERE job_id=?',[str_repeat('a',32)]);
$fullWire=$full->export($fullSrc,null,$budget);
$fullData=json_decode($fullWire,true,32,JSON_THROW_ON_ERROR)['body'];
foreach($libraryBurn as $table=>$id)
    pt_check($fullData['tables'][$table]['count']===0&&$fullData['tables'][$table]['next_id']===(string)($id+1),'SQLite deleted library identity floor '.$table);
pt_check($fullData['contract']['scope']==='fixture-complete-logical-export'&&
    array_keys($fullData['tables'])===array_keys($full->plan->exportedTables()),'complete persistent table export matches closed plan');
pt_check(!isset($fullData['tables']['core_user_sessions'])&&!isset($fullData['tables']['core_write_scopes'])&&
    !isset($fullData['tables']['core_module_objects'])&&!str_contains($fullWire,str_repeat('f',64))&&
    (int)$fullSrc->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1,'credentials and physical receipts excluded; source untouched');
pt_check($fullData['tables']['core_workspace_versions']['count']===3&&$fullData['tables']['core_workspace_grants']['next_id']==='43'&&
    $fullData['tables']['core_history_snapshots']['count']===2&&$fullData['tables']['mod_avatars__records']['count']===1,
    'workspace versions, ACL, rowid floor, history and module data exported');
pt_reject(fn()=>$full->restore($full->plan->sqliteFixture(),null,$fullWire,$budget),'complete raw restore requires independently retained checkpoint');
cms_query($fullSrc,"INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at,state,lease_token,lease_until)
    VALUES(?,7,?,'calculation.batch','{}',1,1,1,1,'leased',?,2)",[str_repeat('7',32),str_repeat('8',32),str_repeat('9',32)]);
pt_reject(fn()=>$full->export($fullSrc,null,$budget),'unsettled worker credential blocks complete export');
cms_query($fullSrc,'DELETE FROM core_scheduled_operations WHERE job_id=?',[str_repeat('7',32)]);
pt_check($full->export($fullSrc,null,$budget)===$fullWire,'complete source export remains unchanged after refusal');
