<?php
// SPDX-License-Identifier: MIT
// Native physical-schema candidate, never a site installer. PostgreSQL uses
// the disposable local database provisioned by the adapter workflow only.
if(PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
require_once $root.'/system/core/db.php';
require_once $root.'/system/core/scheduler.php';
require_once $root.'/system/core/project-groups.php';
require_once $root.'/modules/sitemap/state.php';
$pg=($argv[1]??'')==='--postgresql';
if(count($argv)!==($pg?2:1)) exit(2);
$n=0;
function sc_check(bool $ok,string $label): void {
    global $n;
    if(!$ok) throw new LogicException($label);
    ++$n;
}
function sc_denied(PDO $db,callable $fn): void {
    try {cms_transaction($db,$fn);}
    catch(PDOException $e) {sc_check(!$db->inTransaction(),'rejected write rolled back');return;}
    throw new LogicException('Expected physical constraint rejection.');
}
function sc_read(string $path): string {
    $raw=file_get_contents($path);
    if(!is_string($raw)||trim($raw)==='') throw new RuntimeException('Candidate source missing.');
    return $raw;
}
function sc_exec(PDO $db,string $sql): void {
    if($db->exec($sql)===false) throw new RuntimeException('Candidate DDL failed.');
}

function sc_domain_denied(PDO $db,callable $fn): void {
    try {cms_transaction($db,$fn);}
    catch(DomainException|InvalidArgumentException $e) {sc_check(!$db->inTransaction(),'domain rejection rolled back');return;}
    throw new LogicException('Expected domain rejection.');
}
function sc_acl_checks(PDO $db,callable $create,int $siteOwner): void {
    $owner=$create('project-owner','project-owner@example.test');
    $peer=$create('project-peer','project-peer@example.test');
    $other=$create('project-other','project-other@example.test');
    cms_access_initialize($db);
    cms_transaction($db,static function(PDO $db) use($owner,$peer,$other): void {
        cms_access_relation_replace_inside($db,'site.role.permissions',['member'],['page.restricted','files.private','project.create']);
        cms_access_relation_replace_many_inside($db,'site.account.groups',[],[[$owner,['members']],[$peer,['members']],[$other,['members']]]);
    });
    sc_check(cms_access_allowed_many($db,$owner,['files.private','project.create','unknown'])===
        ['files.private'=>true,'project.create'=>true,'unknown'=>false],'live site group permissions');
    sc_check(!cms_access_allowed($db,$siteOwner,'files.private'),'site owner excluded from public authority');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_account_individual VALUES(?)',[$siteOwner]));
    cms_query($db,'INSERT INTO core_account_individual VALUES(?)',[$other]);
    sc_check(!cms_access_allowed($db,$other,'files.private'),'individual mode replaces inherited rights');
    cms_transaction($db,static fn(PDO $db)=>cms_access_relation_replace_inside($db,'site.account.individual',[$other],['files.private']));
    sc_check(cms_access_allowed($db,$other,'files.private')&&!cms_access_allowed($db,$other,'project.create'),'individual exact grants');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_account_individual SET account_id=? WHERE account_id=?',[$peer,$other]));
    // An automatic PostgreSQL writable view must not bypass the common
    // persistence boundary that is read-only on SQLite.
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_groups SET title='Bypass' WHERE group_id='members'"));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_account_groups(account_id,group_id) VALUES(?,'members')",[$siteOwner]));
    $incomplete=str_repeat('a',32);
    sc_denied($db,static fn(PDO $db)=>cms_group_record_create_inside($db,'project',$incomplete,'Missing owner membership',owner:$owner,created:1));
    sc_check(cms_query($db,'SELECT 1 FROM core_project_groups WHERE group_id=?',[$incomplete])->fetchColumn()===false,'deferred owner membership rollback');
    $g=cms_transaction($db,static fn(PDO $db)=>cms_project_create_inside($db,$owner,'Project fixture'));
    $group=$g['group_id'];$rev=$g['revision'];
    sc_check($rev===1&&count(cms_project_grants($db,$group,$owner))===15,'owner membership and full local ceiling');
    sc_domain_denied($db,static fn(PDO $db)=>cms_project_create_inside($db,$other,'Denied'));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"DELETE FROM core_group_memberships WHERE kind='project' AND group_id=? AND account_id=?",[$group,$owner]));
    $role=cms_transaction($db,static fn(PDO $db)=>cms_project_role_save_inside($db,$owner,$group,$rev,'','Reader',['project.files.read']));
    $rid=$role['role_id'];$rev=$role['revision'];
    $invite=cms_transaction($db,static fn(PDO $db)=>cms_project_invite_inside($db,$owner,$group,$rev,$peer,[$rid]));
    $rev=$invite['revision'];
    sc_check(cms_project_grants($db,$group,$peer)===[],'invitation does not grant authority');
    $joined=cms_transaction($db,static fn(PDO $db)=>cms_project_reply_inside($db,$peer,$group,$rev,true));
    $rev=$joined['revision'];
    sc_check(cms_project_grants($db,$group,$peer)===['project.files.read'],'actual invitation acceptance');
    sc_domain_denied($db,static fn(PDO $db)=>cms_project_role_save_inside($db,$peer,$group,$rev,'','Escalate',['project.roles.manage']));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('project',?,?,'files.private')",[$group,$rid]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_named_roles SET role_id='changed' WHERE scope_kind='project' AND scope_key=? AND role_id=?",[$group,$rid]));
    $changed=cms_transaction($db,static fn(PDO $db)=>cms_project_role_save_inside($db,$owner,$group,$rev,$rid,'No grant',[]));
    $rev=$changed['revision'];
    sc_check(cms_project_grants($db,$group,$peer)===[],'live role revocation');
    sc_domain_denied($db,static fn(PDO $db)=>cms_project_metadata_inside($db,$owner,$group,$rev-1,'Stale','private'));
    $offer=cms_transaction($db,static fn(PDO $db)=>cms_project_owner_offer_inside($db,$owner,$group,$rev,$peer));
    $rev=$offer['revision'];
    $transferred=cms_transaction($db,static fn(PDO $db)=>cms_project_owner_reply_inside($db,$peer,$group,$rev,true));
    $rev=$transferred['revision'];
    sc_check(count(cms_project_grants($db,$group,$peer))===15&&cms_project_grants($db,$group,$owner)===[],'ownership transfer and previous ceiling removed');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('project.metadata',?,?,?,1)",[$peer,$group,$rev+1]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"DELETE FROM core_group_records WHERE kind='project' AND group_id=?",[$group]));
    sc_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE domain='project' AND subject=?",[$group])->fetchColumn()===$rev,'project event and aggregate revision');
    // Shared typed chat membership is an actual dependency of AI Chat. No
    // artificial page or module table is created to claim full chat readiness.
    $chat=str_repeat('b',32);
    cms_transaction($db,static function(PDO $db) use($chat,$owner): void {
        cms_group_chat_create_inside($db,$chat,$owner);
        CmsMembershipStore::coreChat()->changeInside($db,$chat,$owner,'join',cursor:2,role:'owner');
        CmsMembershipStore::coreChat()->advanceReadInside($db,$chat,$owner,8);
        CmsMembershipStore::coreChat()->advanceReadInside($db,$chat,$owner,5);
    });
    sc_check((int)cms_query($db,'SELECT chat_private FROM core_group_records WHERE chat_group_id=?',[$chat])->fetchColumn()===1&&
        (int)cms_query($db,'SELECT read_through FROM core_chat_members WHERE chat_id=? AND account_id=?',[$chat,$owner])->fetchColumn()===8,'typed private chat and monotonic cursor');
    sc_denied($db,static fn(PDO $db)=>CmsMembershipStore::coreChat()->changeInside($db,$chat,$peer,'join'));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_group_memberships SET role='member' WHERE kind='chat' AND group_id=?",[$chat]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_group_records SET chat_account_id=? WHERE kind='chat' AND group_id=?",[$peer,$chat]));
    cms_transaction($db,static fn(PDO $db)=>cms_group_chat_remove_inside($db,$chat,$owner));
    sc_check(cms_query($db,'SELECT 1 FROM core_chat_members WHERE chat_id=?',[$chat])->fetchColumn()===false,'chat group cascade');
}


function sc_content_checks(PDO $db,callable $create): void {
    require_once dirname(__DIR__).'/system/core/pages.php';
    require_once dirname(__DIR__).'/system/core/translation-records.php';
    require_once dirname(__DIR__).'/system/core/content-access.php';
    require_once dirname(__DIR__).'/system/core/placement-write.php';
    require_once dirname(__DIR__).'/modules/ai-chat/format.php';
    require_once dirname(__DIR__).'/modules/ai-chat/message-store.php';
    require_once dirname(__DIR__).'/modules/text-library/model.php';
    $actor=$create('content-author','content-author@example.test');
    $peer=$create('content-peer','content-peer@example.test');
    $now=time();
    $uid=str_repeat('c',32);$empty=cms_content_page_empty_body();
    $fields=['slug'=>'candidate-page','name'=>'','title'=>'','access'=>1,'published'=>1,'sitemap'=>1,'modified'=>$now,'body_json'=>$empty];
    $makePage=static fn(PDO $db,string $id,array $f)=>cms_page_store_inside($db,$id,0,$f);
    cms_transaction($db,static fn(PDO $db)=>$makePage($db,$uid,$fields));
    sc_check(cms_query($db,'SELECT body_json FROM core_page_document_rows WHERE uid=?',[$uid])->fetchColumn()===$empty,'actual page writer and document bytes');
    sc_domain_denied($db,static fn(PDO $db)=>$makePage($db,str_repeat('d',32),array_replace($fields,['slug'=>'Candidate-Page'])));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,document_subject) VALUES(?,'orphan','','',1,1,1,100,1,?)",[str_repeat('e',32),str_repeat('e',32)]));
    $block=cms_transaction($db,static fn(PDO $db)=>cms_placement_store_inside($db,$uid,'@content',0,0,['scope_key'=>'','position'=>1,'config'=>['type'=>'fixture-content','set'=>'fixture-set','view'=>'list'],'enabled'=>1]));
    sc_check($block>0,'actual placement generated identity');
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-content','Fixture')");
    cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-other','Other')");
    sc_check((int)$db->query("SELECT count(*) FROM core_content_roles WHERE type_key='fixture-content'")->fetchColumn()===6,'type ACL seed trigger');
    cms_query($db,"INSERT INTO core_placement_access(block_id) VALUES(?)",[$block]);
    sc_check((int)cms_query($db,'SELECT count(*) FROM core_placement_roles WHERE block_id=?',[$block])->fetchColumn()===6,'placement ACL seed trigger');
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id) VALUES('site','members',?)",[$actor]);
    cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key='fixture-content'");
    sc_check(cms_content_access_effective($db,$actor,'fixture-content')===0,'assigned material default denied');
    cms_transaction($db,static fn(PDO $db)=>cms_access_relation_replace_inside($db,'type.account.roles',['fixture-content',$actor],['editor']));
    sc_check(cms_content_access_effective($db,$actor,'fixture-content')===39,'actual scoped role assignment');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"DELETE FROM core_scoped_roles WHERE scope_kind='type' AND scope_key='fixture-content' AND role_key='editor'"));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_page_blocks SET module_id='other' WHERE id=?",[$block]));
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('fixture-content','caption','Caption','text',1)");
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('fixture-content','price','Price','number')");
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type,target_type) VALUES('fixture-content','related','Related','reference','fixture-other')");
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('fixture-content','choice','Choice','choice')");
    $param=$db->query("SELECT parameter_key FROM core_content_fields WHERE type_key='fixture-content' AND field_key='caption'")->fetchColumn();
    sc_check(is_string($param)&&preg_match('/^p-[0-9a-f]{32}$/D',$param)===1,'parameter registration trigger');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_content_fields SET field_type='number' WHERE type_key='fixture-content' AND field_key='caption'"));
    $entry='c-'.str_repeat('1',32);$other='c-'.str_repeat('2',32);$wrong='c-'.str_repeat('3',32);
    $material=static function(PDO $db,string $id,string $type,string $state='draft') use($actor,$now): void {
        cms_query($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,author_id,state,publish_at,created_at,updated_at) VALUES(?,?,?,\'en\',?,?,?,?,?)',
            [$id,$type,'Fixture title',$actor,$state,$now,$now,$now]);
        cms_document_write_inside($db,$id,'<p>Привет café</p>',true);
    };
    cms_transaction($db,static function(PDO $db) use($material,$entry,$other,$wrong): void {
        $material($db,$entry,'fixture-content','published');
        $material($db,$other,'fixture-other');
        $material($db,$wrong,'fixture-content');
    });
    sc_check(cms_query($db,'SELECT body FROM core_material_document_rows WHERE entry_id=?',[$entry])->fetchColumn()==='<p>Привет café</p>','one material document');
    sc_check(cms_query($db,'SELECT 1 FROM core_content_publications WHERE entry_id=?',[$entry])->fetchColumn()!==false,'publication trigger');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture-content','Orphan','en','draft',1,1,1)",['c-'.str_repeat('4',32)]));
    $long=str_repeat('данные ',1600);
    cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture-content',?,'caption',?)",[$entry,$long]);
    sc_check(cms_query($db,"SELECT value FROM core_content_values WHERE entry_id=? AND field_key='caption'",[$entry])->fetchColumn()===$long,'unbounded field value not limited by PostgreSQL btree tuple');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture-content',?,'price','10')",[$entry]));
    cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES('fixture-content',?,'price','10','010')",[$entry]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_links VALUES('fixture-content',?,'related',?,0)",[$entry,$wrong]));
    cms_query($db,"INSERT INTO core_content_links VALUES('fixture-content',?,'related',?,0)",[$entry,$other]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_content_links SET position=1 WHERE entry_id=?",[$entry]));
    cms_query($db,"INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('fixture-content','choice','one','One',0)");
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_choice_values VALUES('fixture-content',?,'choice','one',1)",[$entry]));
    cms_query($db,"INSERT INTO core_content_choice_values VALUES('fixture-content',?,'choice','one',0)",[$entry]);
    cms_query($db,"INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture-set','Catalog','catalog')");
    cms_query($db,"INSERT INTO core_content_members VALUES('fixture-set',?)",[$entry]);
    cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Deutsch')",[$entry]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'en','Duplicate source')",[$entry]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'en-x','Invalid locale')",[$entry]));
    cms_query($db,"INSERT INTO core_content_value_translations VALUES('fixture-content',?,'caption','de','Übersetzung')",[$entry]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_value_translations VALUES('fixture-content',?,'price','de','10')",[$entry]));
    // Mixed-version history must retain numeric ordering, exact bytes and
    // the same typed API identities on SQLite and PostgreSQL.
    foreach([1,2,10] as $v) {
        $raw=json_encode(['entry'=>['entry_id'=>$entry,'revision'=>$v],'sets'=>[],'values'=>[],'translations'=>[]],JSON_THROW_ON_ERROR);
        cms_transaction($db,static fn(PDO $db)=>cms_history_append_inside($db,'material',$entry,$v,$raw,$now));
    }
    sc_check(cms_history_revision_head($db,'material',$entry)===10&&array_column(cms_history_list($db,'material',$entry),'version')===[10,2,1],'numeric history order and head');
    sc_check(cms_history_material_pair($db,$entry,10,'previous')['target']===2,'numeric predecessor');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_history_snapshots SET snapshot='{}' WHERE kind='material' AND subject=?",[$entry]));
    $translation=['title'=>'Deutsch','summary'=>'','body'=>'Text'];
    cms_transaction($db,static fn(PDO $db)=>cms_translation_record_write_inside($db,'page',$uid,'de',$translation,0));
    cms_transaction($db,static fn(PDO $db)=>cms_translation_record_write_inside($db,'page',$uid,'de',null,1));
    $lineage=cms_history_translation_subject($uid,'de');
    $history=cms_history_list($db,'translation',$lineage);
    sc_check(array_column($history,'version')===[2,1]&&(int)$history[0]['deleted']===1&&(int)$history[1]['deleted']===0,'translation tombstone history');
    cms_transaction($db,static fn(PDO $db)=>cms_translation_record_restore_inside($db,$uid,'de',1,0,2));
    sc_check((int)cms_translation_record_read($db,'page',$uid,'de')['revision']===3,'actual translation restoration as new revision');
    // A reply may not become an independently published collection object.
    $reply='c-'.str_repeat('5',32);
    cms_transaction($db,static function(PDO $db) use($reply,$entry,$actor,$now): void {
        cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,author_id,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'fixture-content','','en',?,'published',?,?,?,?,7)",[$reply,$actor,$now,$now,$now,$entry]);
        cms_document_write_inside($db,$reply,'Reply',true);
    });
    sc_check((int)$db->query('SELECT last_no FROM core_content_reply_counter')->fetchColumn()===7,'reply counter');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_content_members VALUES('fixture-set',?)",[$reply]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_content_publications(entry_id,opened_at) VALUES(?,1)',[$reply]));
    // Managed placement and typed binding use the existing shared identities.
    cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,'news','fixture-content','fixture-set','/fixture-news')",[$uid,$block]);
    sc_check(cms_query($db,'SELECT page_uid FROM core_site_instances WHERE block_id=?',[$block])->fetchColumn()===$uid,'primary managed placement registered');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_site_instances WHERE block_id=?',[$block]));
    sc_domain_denied($db,static fn(PDO $db)=>$makePage($db,str_repeat('f',32),array_replace($fields,['slug'=>'Fixture-News'])));
    $bound=str_repeat('9',32);
    cms_transaction($db,static function(PDO $db) use($bound,$fields,$entry): void {
        $f=array_replace($fields,['slug'=>'typed-fixture']);unset($f['body_json']);
        cms_page_store_inside($db,$bound,0,$f,true);
        cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',[$bound,$entry]);
    });
    sc_check(cms_query($db,'SELECT document_subject FROM core_pages WHERE uid=?',[$bound])->fetchColumn()===null,'bound page has no duplicate document');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$bound,$empty]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_content_pages WHERE page_uid=?',[$bound]));
    // Actual AI Chat member and guest writes, without invoking an AI provider.
    $chat=str_repeat('7',32);
    cms_transaction($db,static function(PDO $db) use($chat,$actor,$now): void {
        cms_group_chat_create_inside($db,$chat,null);
        CmsMembershipStore::coreChat()->changeInside($db,$chat,$actor,'join',role:'owner');
        cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'mixed','Fixture',?)",[$chat,$now]);
    });
    $nonce=str_repeat('8',32);
    $append=static fn(PDO $db)=>cms_chat_store_append_inside($db,false,$chat,$actor,'mixed',0,'Message %_','en',$nonce,null,null);
    $message=cms_transaction($db,$append);$replay=cms_transaction($db,$append);
    sc_check($message['new']&&!$replay['new']&&$message['id']===$replay['id'],'actual member message idempotency');
    $guest=str_repeat('6',32);
    cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,title,created_at,block_id,block_revision,origin,mode,expires_at) VALUES(?,'guest','guest','',?, ?,1,'https://example.test','ai',?)",[$guest,$now,$block,$now+3600]);
    $job=static fn(PDO $db)=>cms_chat_store_append_inside($db,true,$guest,'guest','ai',0,'Question','en',$nonce,null,['prompt_revision'=>'prompt','stamp'=>'grant']);
    $request=cms_transaction($db,$job);$repeat=cms_transaction($db,$job);
    sc_check($request['new']&&!$repeat['new']&&$request['id']===$repeat['id'],'nullable guest actor and pending receipt');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE mod_ai_chat__jobs SET status='complete' WHERE message_id=?",[$request['id']]));
    cms_transaction($db,static fn(PDO $db)=>cms_chat_store_read_inside($db,true,$guest,0,$request['id']));
    sc_check((int)cms_query($db,'SELECT read_through FROM mod_ai_chat__conversations WHERE chat_id=?',[$guest])->fetchColumn()===$request['id'],'guest monotonic read cursor');
    // Bibliographic domain writes use the canonical content revision, not a
    // second text repository. No source/file pin work is fabricated here.
    $work=cms_transaction($db,static fn(PDO $db)=>mod_text_library__save_work($db,['entry_id'=>$other,'entry_revision'=>1,'kind'=>'book']));
    $edition=cms_transaction($db,static fn(PDO $db)=>mod_text_library__save_edition($db,['work_id'=>$work,'title'=>'Edition','language'=>'en','kind'=>'original','bibliography'=>'Fixture source']));
    $section=cms_transaction($db,static fn(PDO $db)=>mod_text_library__save_section($db,['edition_id'=>$edition,'edition_revision'=>1,'position'=>1,'reference'=>'1','label'=>'Chapter']));
    sc_check($work>0&&$edition>0&&$section>0,'actual library statement identities');
    sc_domain_denied($db,static fn(PDO $db)=>mod_text_library__save_section($db,['edition_id'=>$edition,'edition_revision'=>1,'position'=>2,'reference'=>'2','label'=>'Stale']));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO mod_text_library__sections(edition_id,position,reference,label) VALUES(?,1,'2','Duplicate position')",[$edition]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM mod_text_library__works WHERE id=?',[$work]));
}


// Exhaustive logical object coverage from the deployed baseline, independent
// of the physical candidate's declarations. This is a source/metadata gate,
// not a claim that arbitrary SQL expressions have identical semantics.
function sc_logical_inventory(array $sources): array {
    $out=['tables'=>[],'views'=>[],'indexes'=>[],'triggers'=>[],'foreign_keys'=>0];
    foreach($sources as $sql) {
        $sql=preg_replace('/^--[^\r\n]*$/m','',$sql);
        foreach(['tables'=>'TABLE','views'=>'VIEW'] as $key=>$kind) {
            preg_match_all('/^CREATE '.$kind.' "?([a-z][a-z0-9_]*)"?\b/im',$sql,$matches);
            foreach($matches[1] as $name) {
                if(isset($out[$key][$name])) throw new LogicException('Duplicate logical relation '.$name);
                $out[$key][$name]=true;
            }
        }
        preg_match_all('/^CREATE (UNIQUE )?INDEX ([a-z][a-z0-9_]*) ON "?([a-z][a-z0-9_]*)"?\s*\([\s\S]*?;/im',$sql,$matches,PREG_SET_ORDER);
        foreach($matches as $m) {
            if(isset($out['indexes'][$m[2]])) throw new LogicException('Duplicate logical index '.$m[2]);
            $out['indexes'][$m[2]]=[$m[3],$m[1]!=='',preg_match('/\bWHERE\b/i',$m[0])===1];
        }
        preg_match_all('/^CREATE TRIGGER ([a-z][a-z0-9_]*) (BEFORE|AFTER) (INSERT|UPDATE|DELETE)(?:\s+OF [\w,\s]+?)? ON "?([a-z][a-z0-9_]*)"?\b/im',$sql,$matches,PREG_SET_ORDER);
        foreach($matches as $m) {
            if(isset($out['triggers'][$m[1]])) throw new LogicException('Duplicate logical trigger '.$m[1]);
            $out['triggers'][$m[1]]=[$m[4],1+($m[2]==='BEFORE'?2:0)+match($m[3]){'INSERT'=>4,'DELETE'=>8,'UPDATE'=>16}];
        }
        sc_check(count($matches)===preg_match_all('/^CREATE TRIGGER /im',$sql),'all logical trigger declarations inventoried');
        $out['foreign_keys']+=preg_match_all('/\bREFERENCES\s+"?[a-z][a-z0-9_]*"?\s*\(/i',$sql);
    }
    foreach(['tables','views','indexes','triggers'] as $k) ksort($out[$k],SORT_STRING);
    return $out;
}
function sc_physical_objects(PDO $db,array $logical,bool $pg): void {
    if($pg) {
        $views=$db->query("SELECT c.relname FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='cms_site' AND c.relkind='v'")->fetchAll(PDO::FETCH_COLUMN);
        $indexes=[];
        foreach($db->query("SELECT i.relname AS name,t.relname AS relation,x.indisunique,x.indpred IS NOT NULL AS partial
            FROM pg_catalog.pg_index x JOIN pg_catalog.pg_class i ON i.oid=x.indexrelid
            JOIN pg_catalog.pg_class t ON t.oid=x.indrelid JOIN pg_catalog.pg_namespace n ON n.oid=t.relnamespace
            WHERE n.nspname='cms_site'") as $row)
            $indexes[$row['name']]=[$row['relation'],(bool)$row['indisunique'],(bool)$row['partial']];
        $triggers=[];
        foreach($db->query("SELECT t.tgname,c.relname,t.tgtype,t.tgenabled FROM pg_catalog.pg_trigger t
            JOIN pg_catalog.pg_class c ON c.oid=t.tgrelid JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND NOT t.tgisinternal") as $row) {
            sc_check($row['tgenabled']==='O','ordinary trigger enabled '.$row['tgname']);
            $triggers[$row['tgname']]=[$row['relname'],(int)$row['tgtype']];
        }
        $wanted=$logical['triggers'];$wanted['core_operation_event_immutable_truncate']=['core_operation_events',34];
        $wanted['core_title_index_postings_no_truncate']=['core_title_index_postings',34];
        ksort($wanted,SORT_STRING);ksort($triggers,SORT_STRING);
        sc_check($triggers===$wanted,'exact triggers and truncate guards');
        $fk=(int)$db->query("SELECT count(*) FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_namespace n ON n.oid=c.connamespace WHERE n.nspname='cms_site' AND c.contype='f'")->fetchColumn();
    } else {
        $views=$db->query("SELECT name FROM sqlite_schema WHERE type='view'")->fetchAll(PDO::FETCH_COLUMN);
        $triggers=$db->query("SELECT name,tbl_name FROM sqlite_schema WHERE type='trigger' ORDER BY name")->fetchAll();
        $want=array_map(static fn(array $v)=>$v[0],$logical['triggers']);
        sc_check(array_column($triggers,'tbl_name','name')===$want,'exact SQLite trigger inventory');
        $indexes=[];
        foreach($logical['tables'] as $table=>$_)
            foreach($db->query('PRAGMA index_list("'.$table.'")') as $row)
                $indexes[$row['name']]=[$table,(bool)$row['unique'],(bool)$row['partial']];
        $fk=0;
        foreach($logical['tables'] as $table=>$_) {
            $ids=array_column($db->query('PRAGMA foreign_key_list("'.$table.'")')->fetchAll(),'id');
            $fk+=count(array_unique($ids));
        }
    }
    sort($views,SORT_STRING);
    sc_check($views===array_keys($logical['views']),'exact logical read-view inventory');
    foreach($logical['indexes'] as $name=>$spec)
        sc_check(($indexes[$name]??null)===$spec,'named index relation/unique/partial contract '.$name);
    sc_check($fk===$logical['foreign_keys'],'complete logical foreign key count');
}
function sc_file_checks(PDO $db,callable $create): void {
    require_once dirname(__DIR__).'/system/core/workspace-copy.php';
    $owner=$create('file-owner','file-owner@example.test');
    $peer=$create('file-peer','file-peer@example.test');
    cms_transaction($db,static function(PDO $db) use($owner,$peer): void {
        cms_access_relation_replace_many_inside($db,'site.account.groups',[],[[$owner,['members']],[$peer,['members']]]);
        cms_access_relation_replace_inside($db,'site.role.permissions',['member'],['page.restricted','files.private','files.upload','project.create']);
        cms_group_record_update_inside($db,'site','members',['quota_bytes'=>8*CMS_FILE_BLOCK_BYTES]);
    });
    $folder=cms_transaction($db,static fn(PDO $db)=>cms_workspace_insert_node_inside($db,$owner,'',1,'','Fixture root','folder'));
    $w=$folder['workspace_id'];$root=$folder['node_id'];$rev=$folder['revision'];
    $child=cms_transaction($db,static fn(PDO $db)=>cms_workspace_insert_node_inside($db,$owner,$w,$rev,$root,'Nested','folder'));
    $rev=$child['revision'];$dir=$child['node_id'];
    $bytes=str_repeat(pack('C*',...range(0,255)),2049)."\x00\xff";
    $hash=hash('sha256',$bytes);$size=strlen($bytes);
    $input=cms_file_stream_temp();
    try {
        cms_file_stream_write($input,$bytes);rewind($input);
        $file=cms_transaction($db,static fn(PDO $db)=>cms_workspace_insert_node_inside($db,$owner,$w,$rev,$dir,'Binary.bin','file',$input));
        $rev=$file['revision'];$node=$file['node_id'];
        rewind($input);
        $updated=cms_transaction($db,static fn(PDO $db)=>cms_workspace_save_inside($db,$owner,$w,$rev,$node,1,$input,'application/octet-stream'));
        $rev=$updated['revision'];
    } finally {fclose($input);}
    sc_check((int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()===1&&
        (int)$db->query('SELECT count(*) FROM core_file_payload_chunks')->fetchColumn()===3,'binary blocks deduplicated across versions');
    sc_check(cms_file_account_usage($db,$owner)===2*$size,'logical quota charges both versions');
    $read=static function(int $actor,string $space,string $node,int $permission) use($db,$bytes,$hash,$size): void {
        $v=cms_workspace_open_current($db,$actor,$space,$node,$permission);
        try {
            sc_check($v['sha256']===$hash&&$v['bytes']===$size&&stream_get_contents($v['stream'])===$bytes,'verified exact authorized binary bytes');
        } finally {fclose($v['stream']);}
    };
    $read($owner,$w,$node,CMS_WS_READ);
    sc_domain_denied($db,static fn(PDO $db)=>cms_workspace_open_current($db,$peer,$w,$node,CMS_WS_READ));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_workspace_nodes SET parent_id=? WHERE workspace_id=? AND node_id=?',[$dir,$w,$root]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$w,$dir]));
    sc_denied($db,static fn(PDO $db)=>cms_file_record_insert_inside($db,$w,$dir,'Unfinished','file'));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_file_payload_chunks SET data=data WHERE sha256=? AND ordinal=0',[$hash]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_file_payload_chunks WHERE sha256=? AND ordinal=0',[$hash]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'INSERT INTO core_file_payload_chunks SELECT sha256,ordinal+100,data FROM core_file_payload_chunks WHERE sha256=? AND ordinal=0',[$hash]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_workspace_versions SET bytes=0 WHERE workspace_id=? AND node_id=?',[$w,$node]));
    $grant=['principal'=>'account','account_id'=>$peer,'site_group_id'=>'','project_group_id'=>'','role_id'=>'','mask'=>3];
    $policy=['public_mask'=>0,'registered_mask'=>0,'grants'=>[$grant]];
    $writePolicy=static fn(int $revision,array $p)=>cms_transaction($db,static fn(PDO $db)=>cms_workspace_policy_write_inside($db,$owner,$w,$revision,$root,$p));
    $rev=$writePolicy($rev,$policy)['revision'];$read($peer,$w,$node,CMS_WS_DOWNLOAD);
    $gid=cms_query($db,'SELECT grant_id FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$w,$root])->fetchColumn();
    $policy['grants'][0]['mask']=1;
    $rev=$writePolicy($rev,$policy)['revision'];
    sc_check(cms_query($db,'SELECT grant_id FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$w,$root])->fetchColumn()===$gid,'grant update retains identity');
    sc_domain_denied($db,static fn(PDO $db)=>cms_workspace_open_current($db,$peer,$w,$node,CMS_WS_DOWNLOAD));
    $policy['grants'][0]['mask']=3;$rev=$writePolicy($rev,$policy)['revision'];
    $copy=cms_transaction($db,static fn(PDO $db)=>cms_workspace_copy_inside($db,$peer,$w,$rev,$node,2,'',1,'','Copy.bin',false));
    $cw=$copy['workspace_id'];$cn=$copy['node_id'];$cr=$copy['revision'];
    sc_check($cw!==$w&&$cn!==$node&&cms_file_account_usage($db,$peer)===$size&&
        (int)$db->query('SELECT count(*) FROM core_file_payload_chunks')->fetchColumn()===3,'cross-owner copy shares bytes but not quota or identity');
    $policy['grants']=[];$rev=$writePolicy($rev,$policy)['revision'];
    sc_domain_denied($db,static fn(PDO $db)=>cms_workspace_open_current($db,$peer,$w,$node,CMS_WS_READ));
    $read($peer,$cw,$cn,CMS_WS_READ);
    $trash=cms_transaction($db,static fn(PDO $db)=>cms_workspace_delete_inside($db,$owner,$w,$rev,$node,2,false));
    $rev=$trash['revision'];
    sc_check(cms_file_account_usage($db,$owner)===2*$size,'trash retains version quota');
    $purge=cms_transaction($db,static fn(PDO $db)=>cms_workspace_purge_inside($db,$owner,$w,$rev,$node,3));
    $rev=$purge['revision'];
    sc_check(cms_file_account_usage($db,$owner)===0&&(int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()===1,'purge releases only own references');
    $read($peer,$cw,$cn,CMS_WS_READ);
    $trash=cms_transaction($db,static fn(PDO $db)=>cms_workspace_delete_inside($db,$peer,$cw,$cr,$cn,1,false));
    cms_transaction($db,static fn(PDO $db)=>cms_workspace_purge_inside($db,$peer,$cw,$trash['revision'],$cn,2));
    sc_check((int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_file_payload_chunks')->fetchColumn()===0,'last logical reference releases physical payload');
    $input=cms_file_stream_temp();
    try {
        $empty=cms_transaction($db,static fn(PDO $db)=>cms_workspace_insert_node_inside($db,$owner,$w,$rev,$dir,'Empty.bin','file',$input));
    } finally {fclose($input);}
    $rev=$empty['revision'];
    sc_check(cms_file_account_usage($db,$owner)===0&&(int)$db->query('SELECT count(*) FROM core_file_payloads')->fetchColumn()===1&&
        (int)$db->query('SELECT count(*) FROM core_file_payload_chunks')->fetchColumn()===0,'empty file has no physical blocks');
    cms_transaction($db,static function(PDO $db): void {cms_workspace_verify_storage($db);});
    sc_check(true,'all retained file receipts and payloads verified');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('file.node.delete',?,?,?,1)",[$owner,$w,$rev+1]));
    sc_check((int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE domain='file' AND subject=?",[$w])->fetchColumn()===$rev,'workspace event and aggregate revision');
}
function sc_paid_checks(PDO $db,callable $create,?PDO $probe=null): void {
    require_once dirname(__DIR__).'/system/core/paid-entitlements.php';
    $actor=$create('paid-actor','paid-actor@example.test');
    $peer=$create('paid-peer','paid-peer@example.test');
    $now=time();$origin='https://example.test';$service=str_repeat('a',32);
    $resource=['kind'=>'module.consultation','id'=>'fixture-one'];
    $terms=['service_id'=>$service,'revision'=>1,'title'=>'Fixture service','currency'=>'RUB','amount_minor'=>12345,
        'access_mode'=>'metered','duration_seconds'=>0,'units'=>2];
    $id=static fn(int $n)=>sprintf('%032x',$n);
    $settle=static fn(int $n,array $change=[])=>['quote'=>cms_paid_quote_snapshot(array_replace($terms,$change),$actor,$origin),
        'resource'=>$resource,'receipt_sha256'=>sprintf('%064x',$n),'paid_at'=>$now];
    $allowed=true;
    $acl=static function(PDO $db,int $a,string $o,string $s,array $r) use(&$allowed,$actor,$origin,$service,$resource): bool {
        return $allowed&&$a===$actor&&$o===$origin&&$s===$service&&$r===$resource;
    };
    $fulfill=static fn(int $n,array $v)=>cms_transaction($db,static fn(PDO $db)=>cms_paid_fulfill_inside($db,$id($n),static fn()=>$v,$now));
    $preview=static fn(int $a)=>cms_transaction($db,static fn(PDO $db)=>cms_paid_access_allowed($db,$a,$origin,$service,$resource,$acl,$now));
    $use=static fn(int $n)=>cms_transaction($db,static fn(PDO $db)=>cms_paid_use_inside($db,$actor,$origin,$service,$resource,$id($n),$acl,$now));
    sc_check(!$preview($actor),'no purchase grants no rights');
    sc_domain_denied($db,static fn(PDO $db)=>cms_paid_fulfill_inside($db,$id(1),static fn()=>null,$now));
    sc_check($fulfill(1,$settle(1))===$id(1)&&$fulfill(1,$settle(1))===$id(1),'verified settlement idempotent');
    sc_check($preview($actor)&&!$preview($peer),'paid scope actor isolation');
    $allowed=false;sc_check(!$preview($actor),'paid purchase cannot bypass live ACL');
    sc_domain_denied($db,static fn(PDO $db)=>cms_paid_use_inside($db,$actor,$origin,$service,$resource,$id(101),$acl,$now));$allowed=true;
    cms_rollback_snapshot($db,static fn(PDO $db)=>cms_paid_use_inside($db,$actor,$origin,$service,$resource,$id(101),$acl,$now));
    sc_check((int)$db->query('SELECT units_left FROM core_paid_entitlements')->fetchColumn()===2&&
        (int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===0,'rollback restores entitlement balance and receipt');
    sc_check(!$use(101)['replayed']&&$use(101)['replayed']&&$preview($actor),'meter debit and replay');
    if($probe!==null) {
        $probe->beginTransaction();
        try {
            sc_check((int)cms_query($probe,'SELECT units_left FROM core_paid_entitlements WHERE entitlement_id=?',[$id(1)])->fetchColumn()===1,'old debit snapshot observes last unit');
            sc_check(!$use(102)['replayed']&&!$preview($actor),'meter exhaustion');
            try {
                cms_query($probe,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,?)',[$id(199),$id(1),$now]);
                throw new LogicException('Stale debit snapshot accepted.');
            } catch(PDOException $e) {
                sc_check(cms_database_failure_class($e,$probe)==='serialization','stale debit snapshot rejected as serialization conflict');
            }
        } finally {if($probe->inTransaction()) $probe->rollBack();}
        sc_check((int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===2,'conflicting debit leaves no receipt');
    } else sc_check(!$use(102)['replayed']&&!$preview($actor),'meter exhaustion');
    sc_domain_denied($db,static fn(PDO $db)=>cms_paid_use_inside($db,$actor,$origin,$service,$resource,$id(103),$acl,$now));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_paid_entitlements SET units_left=1 WHERE entitlement_id=?',[$id(1)]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_paid_uses SET used_at=used_at WHERE request_key=?',[$id(101)]));
    sc_check($fulfill(1,$settle(1))===$id(1)&&!$preview($actor),'settlement replay never refills balance');
    $fulfill(2,$settle(2,['access_mode'=>'unlimited','units'=>0]));
    sc_check($preview($actor),'independent unlimited grant');
    cms_transaction($db,static fn(PDO $db)=>cms_paid_revoke_inside($db,$id(2),'refund',str_repeat('f',64),static fn()=>true,$now));
    sc_check(!$preview($actor),'revocation removes current right');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_paid_entitlements SET revoked_at=NULL,revoke_reason=NULL,revoke_receipt_sha256=NULL WHERE entitlement_id=?',[$id(2)]));
    cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$actor]);
    sc_check((int)$db->query('SELECT count(*) FROM core_paid_entitlements WHERE account_id IS NULL')->fetchColumn()===2&&
        (int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===2,'account erasure detaches entitlement history without restoring rights');
}


// Independently created receipt, never a self-approved live inventory.
// Alterations remain in a rollback-only transaction, so the tested schema
// is unchanged even on failure. No application or user rows enter a hash.
function sc_pg_schema_tamper_checks(PDO $db,CmsPostgresqlSchemaPlan $plan,array $reference): void {
    $reject=static function(callable $change,string $label) use($db,$plan,$reference): void {
        cms_rollback_snapshot($db,static function(PDO $db) use($change,$label,$plan,$reference): void {
            $change($db);
            try {$plan->verifyInside($db,$reference);}
            catch(RuntimeException $e) {sc_check(true,'schema tamper rejected: '.$label);return;}
            throw new LogicException('Schema tamper accepted: '.$label);
        });
    };
    $cases=[
        'changed column default'=>"ALTER TABLE core_accounts ALTER COLUMN banned_until SET DEFAULT 1",
        'added check'=>"ALTER TABLE core_accounts ADD CONSTRAINT fixture_extra_check CHECK(id>0)",
        'extra table'=>"CREATE TABLE core_fixture_extra(id bigint)",
        'extra module object'=>"CREATE TABLE mod_sitemap__unexpected(id bigint)",
        'changed view'=>"CREATE OR REPLACE VIEW core_groups AS SELECT group_id,title,revision,quota_bytes FROM core_group_records WHERE kind='site' AND false OFFSET 0",
        'disabled trigger'=>"ALTER TABLE core_history_snapshots DISABLE TRIGGER core_history_snapshot_immutable",
        'changed index'=>"DROP INDEX core_pages_order; CREATE INDEX core_pages_order ON core_pages(uid,position)",
        'changed function'=>"CREATE OR REPLACE FUNCTION core_history_snapshot_immutable_fn() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,cms_site,pg_temp AS $$ BEGIN RETURN NEW; END; $$",
        'changed identity sequence'=>"ALTER SEQUENCE core_accounts_id_seq INCREMENT BY 2",
        'unowned sequence'=>"CREATE SEQUENCE core_fixture_unowned",
        'changed table grant'=>"GRANT SELECT ON core_accounts TO PUBLIC",
        'changed schema grant'=>"GRANT USAGE ON SCHEMA cms_site TO PUBLIC",
        'foreign trigger binding'=>"CREATE TRIGGER fixture_cross_owner BEFORE UPDATE ON mod_sitemap__connections FOR EACH ROW EXECUTE FUNCTION core_history_snapshot_immutable_fn()",
        'module cross foreign key'=>"ALTER TABLE mod_sitemap__connections ADD COLUMN fixture_fk bigint REFERENCES mod_text_library__works(id)",
        'unsupported type'=>"CREATE TYPE core_fixture_enum AS ENUM ('x')",
        'external inbound FK'=>"CREATE TABLE public.cms_fixture_inbound(id bigint REFERENCES cms_site.core_accounts(id))",
        'extra policy'=>"CREATE POLICY fixture_open ON core_accounts USING (true)"
    ];
    foreach($cases as $label=>$sql) $reject(static fn(PDO $db)=>sc_exec($db,$sql),$label);
    $bad=$reference;$bad['schema_sha256']=str_repeat('0',64);
    try {cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$bad));throw new LogicException('Forged reference accepted.');}
    catch(RuntimeException $e) {sc_check(true,'forged fingerprint refused');}
    $ids=array_keys($plan->modules);
    // Removing even a no-table package changes composition identity.
    $none=null;foreach($plan->modules as $id=>$m) if($m['storage']==='none') {$none=$id;break;}
    if($none!==null) {
        $other=CmsPostgresqlSchemaPlan::create(array_values(array_diff($ids,[$none])));
        sc_check($other->sha256!==$plan->sha256,'no-table module participates in plan identity');
        try {cms_transaction($db,static fn(PDO $db)=>$other->verifyInside($db,$reference));throw new LogicException('Wrong composition accepted.');}
        catch(RuntimeException $e) {sc_check(true,'wrong module composition refused');}
    }
    cms_transaction($db,static function(PDO $db) use($plan,$reference): void {
        $before=$db->query('SHOW search_path')->fetchColumn();
        $plan->verifyInside($db,$reference);
        sc_check($db->query('SHOW search_path')->fetchColumn()===$before,'catalogue deparser restores caller search path');
    });
    sc_check(true,'all schema tampering rolled back');
}

require_once $root.'/system/database/postgresql/plan.php';
$selected=[];
foreach(glob($root.'/modules/*/module.json')?:[] as $path) $selected[]=basename(dirname($path));
$plan=CmsPostgresqlSchemaPlan::create($selected);
$ddl=$plan->ddl;$expected=array_keys($plan->tables);
sc_check(!cms_database_backends()['postgresql']['installable'],'honest candidate status');
sc_check(CmsPostgresqlSchemaPlan::create(array_reverse($selected))->sha256===$plan->sha256,'physical plan independent of module selection order');
try {CmsPostgresqlSchemaPlan::create([...$selected,$selected[0]]);throw new LogicException('Duplicate module accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'duplicate physical composition refused');}
try {CmsPostgresqlSchemaPlan::create(['unknown-physical-package']);throw new LogicException('Unknown module accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'unknown physical module refused');}
foreach([CMS_DB_SCHEMA-1,CMS_DB_SCHEMA+1] as $wrongVersion) {
    try {CmsPostgresqlSchemaPlan::create($selected,$wrongVersion);throw new LogicException('Unsupported migration accepted.');}
    catch(DomainException $e) {sc_check(true,'unsupported physical migration refused');}
}
$recordModules=[];$sqlModules=[];
$oldTemplate=sc_read($root.'/system/core/module-store.sql');
foreach($plan->modules as $id=>$scope) {
    $p=cms_module_package($id);
    if($scope['storage']==='sql') $sqlModules[$id]=['package'=>$p,'logical'=>cms_module_current_sql($p)];
    if($scope['storage']!=='records') continue;
    $prefix=$scope['prefix'];
    $old=str_replace(['core_record_rows','core_records','space TEXT NOT NULL,'],
        [$prefix.'record_rows',$prefix.'records',"space TEXT NOT NULL CHECK(space='module:".$id."'),"],$oldTemplate);
    sc_check(cms_module_migration_sql($p,1)===$old,'unchanged SQLite migration bytes '.$id);
    $recordModules[$id]=['package'=>$p,'prefix'=>$prefix];
}
sc_check(isset($sqlModules['sitemap']),'owned Sitemap physical candidate member');
$bad=$sqlModules['sitemap']['package'];$bad['database_candidates']['postgresql']['tables']=['core_accounts'];
try {cms_module_manifest_validate($bad,'sitemap');throw new LogicException('Foreign candidate table accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'foreign candidate ownership refused');}
$bad=$sqlModules['sitemap']['package'];$bad['database_candidates']['postgresql']['schema_version']++;
try {cms_module_manifest_validate($bad,'sitemap');throw new LogicException('Stale candidate version accepted.');}
catch(InvalidArgumentException $e) {sc_check(true,'stale candidate version refused');}
sc_check(count($expected)===count(array_unique($expected)),'no duplicate physical table claims');
sort($expected,SORT_STRING);
$logicalSources=cms_core_base_sql();
foreach($recordModules as $m) $logicalSources[]=cms_module_migration_sql($m['package'],1);
foreach($sqlModules as $m) $logicalSources[]=$m['logical'];
$logical=sc_logical_inventory($logicalSources);
$expectedLogical=array_values(array_diff($expected,['core_write_scopes']));
sc_check($expectedLogical===array_keys($logical['tables']),'all logical baseline and selected module tables covered');
$adapter=cms_database_adapter($pg?'postgresql':'sqlite');
if($pg) {
    $socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($socket)||!str_starts_with($socket,'/')||!is_string($port)||!ctype_digit($port)||!is_string($user))
        throw new LogicException('Disposable local PostgreSQL test configuration required.');
    $db=$adapter->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
    sc_check($db->query('SELECT current_database()')->fetchColumn()==='cms_adapter_fixture','exact isolated database');
    if((int)$db->query("SELECT count(*) FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()!==0)
        throw new LogicException('Candidate schema already exists; refuse replacement.');
} else {
    $db=$adapter->connect(['path'=>':memory:']);
    cms_db_require_version($db);
}
$created=false;
try {
    if($pg) {
        $corePlan=CmsPostgresqlSchemaPlan::create([]);
        $coreReference=$corePlan->reference($db);
        sc_check(array_keys($coreReference['scopes'])===['@core'],'core-only physical schema is independently buildable');
        $subset=CmsPostgresqlSchemaPlan::create(['sitemap','avatars','feeds']);
        $subsetReceipt=$subset->reference($db);
        sc_check(array_keys($subsetReceipt['scopes'])===['@core','avatars','feeds','sitemap']&&
            $subsetReceipt['scopes']['feeds']['objects']===0&&$subsetReceipt['scopes']['avatars']['objects']>0&&
            $subsetReceipt['scopes']['sitemap']['objects']>0,'selected SQL, record and no-table composition');
        $reference=$plan->reference($db);
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()===0,'reference DDL rollback');
        sc_check($reference===$plan->reference($db),'reference fingerprint independent of recreated object OIDs');
        cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));$created=true;
        // Test the actual unqualified shared readers/writers in this private
        // schema. A future site bootstrap must separately secure this choice.
        sc_exec($db,'SET search_path TO cms_site,pg_catalog,pg_temp');
        cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$reference));
        sc_check(true,'independent physical reference matches deployed schema');
        sc_domain_denied($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_install_inside($db));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_migrate_inside($db,CMS_DB_SCHEMA,null));
        sc_domain_denied($db,static fn(PDO $db)=>cms_core_verify_schema($db,CMS_DB_SCHEMA));
        $actual=$db->query("SELECT c.relname FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','p') ORDER BY c.relname")->fetchAll(PDO::FETCH_COLUMN);
        sort($actual,SORT_STRING);
        sc_check($actual===$expected,'exact declared candidate table inventory');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_namespace n ON n.oid=c.connamespace
            WHERE n.nspname='cms_site' AND NOT c.convalidated")->fetchColumn()===0,'all physical constraints validated');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_namespace n ON n.oid=c.connamespace
            JOIN pg_catalog.pg_class t ON t.oid=c.confrelid JOIN pg_catalog.pg_namespace target ON target.oid=t.relnamespace
            WHERE n.nspname='cms_site' AND c.contype='f' AND target.nspname<>'cms_site'")->fetchColumn()===0,'no cross-schema foreign keys');
        sc_check((int)$db->query("SELECT count(*) FROM pg_catalog.pg_index i JOIN pg_catalog.pg_class t ON t.oid=i.indrelid
            JOIN pg_catalog.pg_namespace n ON n.oid=t.relnamespace
            WHERE n.nspname='cms_site' AND (NOT i.indisvalid OR NOT i.indisready)")->fetchColumn()===0,'all physical indexes valid');
        try {
            cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,['id'=>'sitemap'],false));
            throw new LogicException('Candidate DDL incorrectly enabled installation.');
        } catch(DomainException $e) {sc_check($e->getMessage()==='Module schema backend is not qualified.','runtime module gate stays closed');}
    } else {
        cms_transaction($db,static function(PDO $db) use($recordModules,$sqlModules): void {
            foreach(cms_core_base_sql() as $sql) sc_exec($db,$sql);
            foreach($recordModules as $m) sc_exec($db,cms_module_migration_sql($m['package'],1));
            foreach($sqlModules as $m) sc_exec($db,$m['logical']);
        });
        foreach($expected as $name) {
            if($name==='core_write_scopes') continue;
            sc_check(cms_query($db,"SELECT 1 FROM sqlite_schema WHERE name=? AND type='table'",[$name])->fetchColumn()!==false,'corresponding SQLite table '.$name);
        }
    }
    sc_physical_objects($db,$logical,$pg);
    if($pg) sc_pg_schema_tamper_checks($db,$plan,$reference);
    $now=4102444800;
    $create=static fn(string $login,string $email)=>cms_transaction($db,static fn(PDO $db)=>
        cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',[$login,$email,'fixture-hash',$now]));
    $alice=$create('Alice','Alice@example.test');$bob=$create('bob','bob@example.test');
    sc_check($alice>0&&$bob>$alice,'statement identity and 64-bit time');
    sc_denied($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['aLiCe','new@example.test','fixture',$now]));
    sc_denied($db,static fn(PDO $db)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',['new','ALICE@example.test','fixture',$now]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_accounts SET email_checked=2 WHERE id=?',[$alice]));
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,?)',[$alice]);
    sc_acl_checks($db,$create,$alice);
    sc_content_checks($db,$create);
    sc_file_checks($db,$create);
    $probe=$pg?$adapter->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]):null;
    if($probe!==null) sc_exec($probe,'SET search_path TO cms_site,pg_catalog,pg_temp');
    sc_paid_checks($db,$create,$probe);
    $probe=null;
    // The full Veda fixture may add reviewed module-specific domain checks.
    // Open CMS uses this exact common test without any optional callback.
    if(function_exists('sc_edition_module_checks')) sc_edition_module_checks($db,$create);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$alice]));
    $token=str_repeat('a',64);
    cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[$token,$bob,'https://example.test',$now+100]);
    cms_query($db,"INSERT INTO core_native_device_requests(device_hash,user_hash,client_id,origin,scope,issued_at,expires_at,next_poll_at,poll_interval,state)
        VALUES(?,?,?,?,?,?,?,?,?,'pending')",[$token,str_repeat('b',64),'fixture','https://example.test','account.read',$now,$now+100,$now,5]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_native_device_requests SET state='approved' WHERE device_hash=?",[$token]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_native_device_requests SET device_hash=? WHERE device_hash=?",[str_repeat('z',64),$token]));
    $grant=str_repeat('c',32);
    cms_query($db,'INSERT INTO core_native_grants VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$grant,$bob,str_repeat('d',64),'fixture','https://example.test','account.read',str_repeat('e',64),str_repeat('f',64),$now,$now+100,$now+200]);
    cms_query($db,'INSERT INTO core_native_refresh_spent VALUES(?,?)',[str_repeat('1',64),$grant]);
    // Test the actual common rate bucket and logical record writer.
    cms_transaction($db,static function(PDO $db) use($now): void {
        sc_check(cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'first rate reservation');
        sc_check(cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'second rate reservation');
        sc_check(!cms_rate_reserve_inside($db,'fixture','actor',2,60,$now),'rate ceiling');
    });
    $bytes='{"name":"Привет café", "values":[1,2]}';
    cms_transaction($db,static function(PDO $db) use($bytes): void {
        cms_store_record_upsert($db,'core_records',['space'=>'core','key'=>'fixture.json'],'json',$bytes);
        cms_store_record_upsert($db,'core_records',['space'=>'core','key'=>'fixture.json'],'json',$bytes);
    });
    $r=$db->query("SELECT payload,revision FROM core_records WHERE space='core' AND record_key='fixture.json'")->fetch();
    sc_check($r['payload']===$bytes&&(int)$r['revision']===2,'record payload and revision unchanged by dialect');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('history','bad','text','x',1)"));
    foreach($recordModules as $id=>$m) {
        $prefix=$m['prefix'];$space='module:'.$id;
        cms_transaction($db,static function(PDO $db) use($prefix,$space,$bytes): void {
            cms_store_record_upsert($db,$prefix.'records',['space'=>$space,'key'=>'fixture.dat'],'rows',$bytes);
            cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,0,?)",[$space,'fixture.dat','one',$bytes]);
        });
        sc_check(cms_query($db,"SELECT fields_json FROM {$prefix}record_rows WHERE space=? AND record_key=? AND item_id=?",[$space,'fixture.dat','one'])->fetchColumn()===$bytes,'module row bytes '.$id);
        sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,1,?)",['module:other','fixture.dat','two',$bytes]));
        sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO {$prefix}record_rows VALUES(?,?,?,0,?)",[$space,'fixture.dat','two',$bytes]));
        cms_query($db,"DELETE FROM {$prefix}records WHERE space=? AND record_key=?",[$space,'fixture.dat']);
        sc_check((int)$db->query("SELECT count(*) FROM {$prefix}record_rows")->fetchColumn()===0,'module row cascade '.$id);
    }
    cms_query($db,"INSERT INTO core_module_schema VALUES('sitemap','mod_sitemap__','sql',1,?)",[$now]);
    cms_query($db,'INSERT INTO core_module_migrations VALUES(?,?,?,?)',['sitemap',1,str_repeat('2',64),$now]);
    cms_query($db,"INSERT INTO core_module_objects VALUES('mod_sitemap__connections','sitemap','table',?)",[str_repeat('3',64)]);
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_module_objects VALUES('MOD_SITEMAP__CONNECTIONS','sitemap','table',?)",[str_repeat('3',64)]));
    cms_query($db,"DELETE FROM core_module_schema WHERE module_id='sitemap'");
    sc_check((int)$db->query('SELECT count(*) FROM core_module_migrations')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_module_objects')->fetchColumn()===0,'schema ownership metadata cascade');
    // Real scheduler reservation, claim and completion against actual DDL.
    // The test authorizer is deliberately a fixture, not a site ACL test.
    $key=str_repeat('4',32);$input='{"value":"Привет café"}';
    $reserve=static fn(PDO $db)=>cms_scheduler_reserve_inside($db,$bob,$key,'calculation.batch',$input,$now+1,$now,0,static fn()=>null);
    $createdJob=cms_transaction($db,$reserve);$replay=cms_transaction($db,$reserve);
    $job=$createdJob['row']['job_id'];
    sc_check($createdJob['created']&&!$replay['created']&&$replay['row']['job_id']===$job,'scheduler idempotency and writer barrier');
    cms_query($db,'INSERT INTO core_calculation_items(job_id,position,input_json) VALUES(?,0,?)',[$job,$input]);
    sc_check((int)$db->query('SELECT payload_bytes FROM core_calculation_items')->fetchColumn()===strlen($input),'generated UTF-8 byte budget');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_calculation_items SET result_json='{}' WHERE job_id=?",[$job]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE core_scheduled_operations SET input_json='[]' WHERE job_id=?",[$job]));
    $claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,$now+1,60));
    sc_check($claim['job_id']===$job&&$claim['state']==='leased','actual scheduler claim');
    sc_check(cms_transaction($db,static fn(PDO $db)=>cms_scheduler_lock_claim($db,$job,str_repeat('5',32),$now+1))===null,'stale lease refused');
    cms_transaction($db,static fn(PDO $db)=>cms_scheduler_finish($db,$claim,'completed',$now+2,['ok'=>true]));
    sc_check(cms_query($db,'SELECT state FROM core_scheduled_operations WHERE job_id=?',[$job])->fetchColumn()==='completed','actual scheduler completion');
    $events=(int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE subject=?',[$job])->fetchColumn();
    sc_check($events===3,'committed scheduler receipts');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'UPDATE core_operation_events SET revision=99 WHERE subject=?',[$job]));
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM core_operation_events WHERE subject=?',[$job]));
    if($pg) sc_denied($db,static fn(PDO $db)=>sc_exec($db,'TRUNCATE core_operation_events'));
    cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$bob]);
    $jobRow=cms_query($db,'SELECT actor_id,state,input_json,last_result_json FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch();
    sc_check($jobRow===['actor_id'=>null,'state'=>'cancelled','input_json'=>'{}','last_result_json'=>null]&&
        (int)$db->query('SELECT count(*) FROM core_calculation_items')->fetchColumn()===0,'account erasure clears private calculation data');
    sc_check((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_native_grants')->fetchColumn()===0&&
        (int)$db->query('SELECT count(*) FROM core_native_refresh_spent')->fetchColumn()===0,'session and native token cascade');
    sc_check((int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE subject=? AND actor_id=?',[$job,$bob])->fetchColumn()===$events,'historical actor survives erasure');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('scheduler.created',?,?,1,?)",[$bob,$job,$now]));
    // Actual Sitemap queue operates on the complete native module DDL.
    $scope=str_repeat('6',64);$origin='https://example.test';
    cms_query($db,'INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,updated_at) VALUES(?,?,?,?,1,1,?)',[$scope,$origin,'bing',$origin.'/',$now]);
    $connection=mod_sitemap__connection($db,$scope);
    $queue=static fn(string $k)=>cms_transaction($db,static fn(PDO $db)=>mod_sitemap__insert_attempt($db,$connection,'monitor','manual',$k,$now));
    $first=str_repeat('7',32);$second=str_repeat('8',32);
    sc_check($queue($first)&&!$queue($first)&&!$queue($second),'module request and pending uniqueness');
    $a=$db->query('SELECT attempt_id,sequence FROM mod_sitemap__attempts')->fetch();
    sc_denied($db,static fn(PDO $db)=>cms_query($db,"UPDATE mod_sitemap__attempts SET state='done' WHERE attempt_id=?",[$a['attempt_id']]));
    cms_transaction($db,static fn(PDO $db)=>mod_sitemap__complete_inside($db,$a['attempt_id'],mod_sitemap__result('observed',200),$now+1));
    sc_check(!$queue($first)&&$queue($second),'module replay terminal and next request');
    $seq=(int)$db->query('SELECT max(sequence) FROM mod_sitemap__attempts')->fetchColumn();
    sc_check($seq>(int)$a['sequence'],'module sequence monotonic');
    sc_denied($db,static fn(PDO $db)=>cms_query($db,'DELETE FROM mod_sitemap__connections WHERE scope=?',[$scope]));
    if($pg) {
        cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$reference));
        sc_check(true,'reference fingerprint unchanged by actual application rows and sequence advances');
        echo 'POSTGRESQL_SCHEMA_PLAN_SHA256='.$reference['plan_sha256'].PHP_EOL;
        echo 'POSTGRESQL_SCHEMA_FINGERPRINT='.json_encode($reference,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    } else sc_check(cms_sqlite_integrity_checks($db,true)===['integrity'=>true,'foreign_keys'=>true],'SQLite reference integrity');
    echo ($pg?'POSTGRESQL_PHYSICAL_CANDIDATE':'SQLITE_PHYSICAL_REFERENCE')."=PASS checks=$n tables=".count($expected)." record_modules=".count($recordModules)." sql_modules=".count($sqlModules)." version=".$adapter->version($db).PHP_EOL;
    if($pg) foreach($ddl as $path=>$sql) echo 'SCHEMA_CANDIDATE_SHA256 '.$path.' '.hash('sha256',$sql).PHP_EOL;
} finally {
    if($db->inTransaction()) $db->rollBack();
    if($pg&&$created) sc_exec($db,'SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_site CASCADE');
}
