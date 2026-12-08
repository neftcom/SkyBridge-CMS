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


require_once __DIR__.'/database-schema-candidate-objects.php';
require_once __DIR__.'/database-schema-candidate-run.php';
