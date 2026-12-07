<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('generic_check')) exit(2);
// Public account catalog uses the same scoped grants across origins.
$actor=cms_account_create('fixture-user','user@example.test','fixture-password-user',true);
$urls=static fn()=>array_column(cms_account_structure_catalog($db,$actor,$primary),'url');
generic_check(in_array('https://gallery.example.test/',$urls(),true)&&!in_array($primary.'/forum',$urls(),true),'account catalog hides assigned-only structure');
cms_transaction($db,static fn(PDO $db)=>cms_access_individual_mode_inside($db,$actor,true));
cms_query($db,'INSERT INTO core_account_individual_scopes(account_id,type_key,permissions) VALUES(?,?,32)',[$actor,$forum['type_key']]);
cms_query($db,'DELETE FROM core_account_individual_scopes WHERE account_id=? AND type_key=?',[$actor,$gallery['type_key']]);
generic_check(in_array($primary.'/forum',$urls(),true)&&!in_array('https://gallery.example.test/',$urls(),true),'individual catalog grant and deny across hosts');
generic_check(cms_content_access_can_read($db,$gallery['type_key'],null),'public visitor policy unchanged');
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=?',[time()+1000,$actor]);
generic_check($urls()===[],'banned account receives no structures');
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=?',[$actor]);
cms_transaction($db,static fn(PDO $db)=>cms_access_individual_mode_inside($db,$actor,false));
generic_check(in_array('https://gallery.example.test/',$urls(),true)&&!in_array($primary.'/forum',$urls(),true),'catalog returns to role policy');
// Owner creates a second route and a secondary instance using the same
// actual definitions. Creating, editing or deleting a placement must not
// change its common material type, group, ACL or stored data.
$original=cms_site_builder_rows($db)[$forum['page_uid']];$source=['source_type'=>$original['type_key'],'source_catalog'=>$original['set_key']];
$typeBefore=cms_content_type($db,$original['type_key']);$setBefore=cms_content_sets($db)[$original['set_key']];
$accessBefore=cms_query($db,'SELECT * FROM core_content_access WHERE type_key=?',[$original['type_key']])->fetch();
$peer=cms_structure_create($db,['preset'=>'forum','title'=>'Reused forum','address'=>'/reused-forum']+$source,$primary);
$pr=cms_site_builder_rows($db)[$peer];
generic_check($pr['type_key']===$original['type_key']&&$pr['set_key']===$original['set_key']&&$pr['block_id']!==$original['block_id']&&$pr['shared_type']==1,'reused source independent route');
generic_check(cms_content_type($db,$original['type_key'])===$typeBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore&&cms_query($db,'SELECT * FROM core_content_access WHERE type_key=?',[$original['type_key']])->fetch()===$accessBefore,'creation does not mutate shared type, catalog or ACL');
generic_check(cms_structure_navigation($db,$original['type_key'])===null,'no arbitrary type context when reused');
$item=cms_site_builder_model($db,$primary)['rows'][$peer];$bad=$item;$bad['visibility']='public';
try {cms_structure_save($db,['section_uid'=>$peer,'sections'=>[$peer=>$bad]],$primary);throw new LogicException('Implicit shared ACL write accepted');}
catch(DomainException $expected) {generic_check(cms_site_builder_rows($db)[$peer]===$pr,'shared ACL write rolled back');}
$item['title']='Reused forum renamed';cms_structure_save($db,['section_uid'=>$peer,'sections'=>[$peer=>$item]],$primary);
generic_check(cms_content_type($db,$original['type_key'])===$typeBefore,'local rename leaves shared type intact');
$second=cms_transaction($db,static fn(PDO $db)=>cms_site_builder_add_instance_inside($db,$peer,'Same source on same route',$source));
generic_check($second['type']===$original['type_key']&&$second['set']===$original['set_key']&&$second['block_id']!==$pr['block_id'],'secondary instance reuses same source');
$beforeCount=(int)$db->query('SELECT count(*) FROM core_pages')->fetchColumn();
try {cms_structure_create($db,['preset'=>'forum','title'=>'Bad source','address'=>'/bad-source','source_type'=>'missing-type'],$primary);throw new LogicException('Missing type accepted');}
catch(DomainException $expected) {generic_check((int)$db->query('SELECT count(*) FROM core_pages')->fetchColumn()===$beforeCount,'failed reused source creation rolled back');}
// Dedicated rebind command uses the same block validator and keeps ACL, route,
// source records and identities. A stale request or invalid source is rejected.
$pr=cms_site_builder_rows($db)[$peer];
$rebind=['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'block_id'=>(int)$pr['block_id'],'revision'=>(int)$pr['block_revision'],'confirm'=>'1','source_type'=>$original['type_key'],'source_catalog'=>$gallery['set_key']];
$aclBefore=cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$pr['block_id']])->fetch();
$reb=cms_structure_rebind_sources($db,$rebind);$afterRebind=cms_site_builder_rows($db)[$peer];
generic_check($reb['revision']===$rebind['revision']+1&&$afterRebind['set_key']===$gallery['set_key']&&$afterRebind['block_id']===$pr['block_id']&&$afterRebind['route_path']===$pr['route_path'],'managed rebind preserves identity and route');
generic_check(cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$pr['block_id']])->fetch()===$aclBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore,'managed rebind preserves ACL and sources');
try {cms_structure_rebind_sources($db,$rebind);throw new LogicException('Stale rebind accepted');} catch(DomainException $expected) {generic_check(true,'stale source request rejected');}
$restore=array_replace($rebind,['token'=>cms_function_policy_token($afterRebind),'revision'=>$reb['revision'],'source_catalog'=>$original['set_key']]);
try {cms_structure_rebind_sources($db,array_replace($restore,['source_catalog'=>'missing-catalog']));throw new LogicException('Missing catalog accepted');} catch(DomainException $expected) {generic_check(cms_site_builder_rows($db)[$peer]===$afterRebind,'invalid source rollback');}
cms_structure_rebind_sources($db,$restore);
// The same operation must work on a secondary instance without modifying
// the primary route, and a no-op must not create another audit event.
$pr=cms_site_builder_rows($db)[$peer];
$secondaryId=(int)$second['block_id'];
$readSecondary=static fn()=>cms_query($db,'SELECT * FROM core_page_blocks WHERE id=?',[$secondaryId])->fetch();
$oldSecondary=$readSecondary();
$eventCount=static fn()=>(int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind='placements.sources.changed' AND subject=?",[(string)$secondaryId])->fetchColumn();
$eventBefore=$eventCount();
$secondaryAcl=cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$secondaryId])->fetch();
$command=['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'block_id'=>$secondaryId,
    'revision'=>(int)$oldSecondary['revision'],'confirm'=>'1','source_type'=>$original['type_key'],'source_catalog'=>$gallery['set_key']];
$changed=cms_structure_rebind_sources($db,$command);$newSecondary=$readSecondary();
generic_check($changed['revision']===(int)$oldSecondary['revision']+1&&$newSecondary['id']===$oldSecondary['id']&&
    $newSecondary['position']===$oldSecondary['position']&&$newSecondary['enabled']===$oldSecondary['enabled']&&
    $newSecondary['scope_key']!==$oldSecondary['scope_key'],'secondary rebind preserves identity, order and state');
generic_check(cms_site_builder_rows($db)[$peer]===$pr&&cms_query($db,'SELECT * FROM core_placement_access WHERE block_id=?',[$secondaryId])->fetch()===$secondaryAcl,'secondary rebind leaves primary route and local ACL untouched');
generic_check($eventCount()===$eventBefore+1,'secondary rebind records one event');
$noop=array_replace($command,['revision'=>$changed['revision']]);
generic_check(cms_structure_rebind_sources($db,$noop)===$changed&&$readSecondary()===$newSecondary&&$eventCount()===$eventBefore+1,'same source is an audited no-op without another event');
try {cms_structure_rebind_sources($db,$command);throw new LogicException('Stale secondary rebind accepted');}
catch(DomainException $expected) {generic_check($eventCount()===$eventBefore+1&&$readSecondary()===$newSecondary,'stale secondary rebind has no side effects');}
$back=array_replace($noop,['source_catalog'=>$original['set_key']]);
cms_structure_rebind_sources($db,$back);
generic_check($eventCount()===$eventBefore+2&&cms_site_builder_rows($db)[$peer]===$pr,'secondary restore preserves primary route');
$pr=cms_site_builder_rows($db)[$peer];cms_structure_delete($db,['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'confirm'=>'1']);
generic_check(cms_site_builder_rows($db)[$peer]['block_id']===$second['block_id'],'shared-source secondary promoted');
$pr=cms_site_builder_rows($db)[$peer];cms_structure_delete($db,['section_uid'=>$peer,'token'=>cms_function_policy_token($pr),'confirm'=>'1']);
generic_check(isset(cms_site_builder_rows($db)[$forum['page_uid']])&&cms_content_type($db,$original['type_key'])===$typeBefore&&cms_content_sets($db)[$original['set_key']]===$setBefore,'deletion preserves shared source and original placement');
echo "PASS: $n clean seed and installation checks.\n";

