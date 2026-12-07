<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('generic_check')) exit(2);
// Type permission and placement acceptance remain separate after a matrix
// write and after saving the ordinary structure settings.
$applyFeatures(['allow_create'=>'0','accept_entries'=>'1']);
$readConfig=static fn()=>json_decode(cms_site_builder_rows($db,$uid)[$uid]['config_json'],true,32,JSON_THROW_ON_ERROR);
$local=$readConfig();
generic_check($local['accept_entries']===1&&cms_content_submission_definition($db,$local)!==null&&cms_content_submission_model($db,$local)===null,'stored submission definition survives type permission denial');
$ordinary=cms_structure_catalog($db,$primary,'forum',$uid)['selected'];
cms_structure_save($db,['section_uid'=>$uid,'sections'=>[$uid=>$ordinary]],$primary);
generic_check($readConfig()['accept_entries']===1,'ordinary settings do not reset independent placement preference');
$applyFeatures(['allow_create'=>'1']);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'restored type permission reuses saved placement');
require_once $source.'/system/core/content-management.php';
$delegated=cms_account_create('p0-rule-admin','p0-rule-admin@example.test','fixture-password-rules',true);
$typeKey=$visible['type_key'];
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$typeKey,$delegated]);
$settingsInput=static function() use($db,$typeKey,$delegated): array {
    $m=cms_content_manage_model($db,$delegated,['manage_type'=>$typeKey]);
    return [$typeKey,$m['settings']['revision'],cms_content_rule_values($m['settings'])];
};
$placementInput=static function() use($db,$visible,$delegated): array {
    $m=cms_content_manage_model($db,$delegated,['manage_block'=>(string)$visible['block_id']]);$p=$m['placement'];
    return [$p['id'],$p['revision'],$p['accept_entries']];
};
$saveRules=static fn(array $p)=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_type_rules_inside($db,$delegated,...$p));
$savePlacement=static fn(array $p)=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_placement_inside($db,$delegated,...$p));
$input=$settingsInput();$input[2]['allow_create']=0;$saveRules($input);
generic_check($readConfig()['accept_entries']===1&&cms_content_submission_model($db,$readConfig())===null,'delegated type denial preserves placement');
$input=$settingsInput();$input[2]['allow_create']=1;$saveRules($input);
$stale=$placementInput();$input=$stale;$input[2]=0;$savePlacement($input);
generic_check((int)cms_content_type($db,$typeKey)['allow_create']===1&&$readConfig()['accept_entries']===0,'delegated placement denial preserves type permission');
$input=$placementInput();
foreach([[$forum['block_id'],$input[1],1],$stale,[$input[0],$input[1],2]] as $bad) {
    $before=cms_site_builder_rows($db,$uid)[$uid];
    try {$savePlacement($bad);throw new LogicException('Invalid delegated placement accepted');}
    catch(DomainException|InvalidArgumentException $expected) {generic_check(cms_site_builder_rows($db,$uid)[$uid]===$before,'invalid delegated write is atomic');}
}
$before=cms_site_builder_rows($db,$uid)[$uid];$mixed=$settingsInput();$mixed[2]['accept_entries']=1;
try {$saveRules($mixed);throw new LogicException('Mixed scope accepted');}
catch(InvalidArgumentException $expected) {generic_check(cms_site_builder_rows($db,$uid)[$uid]===$before,'mixed scope changes neither object');}
$input[2]=1;$savePlacement($input);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'delegated placement restored');
// A hidden group keeps its configuration but never becomes an author target.
cms_query($db,'UPDATE core_content_sets SET public=0,revision=revision+1 WHERE set_key=?',[$visible['set_key']]);
generic_check(cms_content_submission_definition($db,$readConfig())!==null&&cms_content_submission_model($db,$readConfig())===null,'hidden group preserves definition but denies submission');
cms_query($db,'UPDATE core_content_sets SET public=1,revision=revision+1 WHERE set_key=?',[$visible['set_key']]);
generic_check(cms_content_submission_model($db,$readConfig())!==null,'restored group uses original definition');
$applyFeatures(['search_index'=>'0','rss'=>'0','json'=>'1']);
$blockId=(int)$visible['block_id'];
generic_check(!in_array($uid,$publicPages(),true)&&cms_site_section_page_allowed($db,$uid,''),'search exclusion preserves the public page');
generic_check(cms_content_feed_model($db,$blockId,'rss','en')===null&&cms_content_feed_model($db,$blockId,'json','en')!==null,'matrix controls the two public feed formats independently');
$applyFeatures(['search_index'=>'auto','rss'=>'1']);
generic_check(in_array($uid,$publicPages(),true)&&cms_content_feed_model($db,$blockId,'rss','en')!==null,'restored search inheritance and RSS reappear');
$visible=cms_site_builder_rows($db)[$uid];
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($visible),'active'=>'0']);
$hidden=cms_site_builder_rows($db)[$uid];
generic_check(!cms_site_section_page_allowed($db,$uid,'')&&(int)$hidden['type_enabled']===1&&cms_content_entry($db,$thirdEntry)!==null,'hide preserves records and type');
try {cms_structure_delete($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($hidden)]);throw new LogicException('Unconfirmed deletion accepted');}
catch(DomainException $expected) {generic_check(true,'confirmation required');}
cms_structure_delete($db,['section_uid'=>$uid,'token'=>cms_function_policy_token($hidden),'confirm'=>'1']);
generic_check(!isset(cms_site_builder_rows($db)[$uid])&&cms_content_entry($db,$thirdEntry)!==null&&cms_content_type($db,$hidden['type_key'])!==null,'delete instance, preserve records');
generic_check(array_intersect_key(cms_site_builder_rows($db),$beforeSections)===$beforeSections,'delete preserves other sections');
$shared=cms_structure_create($db,['preset'=>'forum','title'=>'Shared domain forum','address'=>'https://gallery.example.test/community/forum'],$primary);
$sr=cms_site_builder_rows($db)[$shared];
generic_check($sr['host_origin']===$gallery['host_origin']&&$sr['route_path']==='/community/forum','multiple routes on one domain');
generic_check(cms_site_builder_rows($db)[$gallery['page_uid']]['host_locale']===$gallery['host_locale'],'new nested route does not change domain language');
generic_check(cms_site_section_resolve($db,'/',$gallery['host_origin'])['page_uid']===$gallery['page_uid']&&cms_site_section_resolve($db,'/community/forum',$gallery['host_origin'])['page_uid']===$shared,'root and nested route resolve independently');
try {cms_structure_create($db,['preset'=>'forum','title'=>'Collision','address'=>'https://gallery.example.test/community/forum'],$primary);throw new LogicException('Duplicate address accepted');}
catch(DomainException $expected) {generic_check(true,'duplicate address rejected');}
cms_structure_delete($db,['section_uid'=>$shared,'token'=>cms_function_policy_token($sr),'confirm'=>'1']);
generic_check(cms_site_section_resolve($db,'/',$gallery['host_origin'])['page_uid']===$gallery['page_uid'],'delete nested route preserves domain root');
generic_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'section foreign keys');
$after=cms_site_config();
generic_check(sps_admin_password_verify($password,$after['adminPassword']),'new password hash');
generic_check(strlen($after['salt'])===64 && strlen($after['ticketSalt'])===64 && $after['salt']!==$after['ticketSalt'],'fresh independent salts');
generic_check($after['header']==='Новый &amp; сайт' && $after['adminEmail']==='admin@example.test','configured identity');
generic_check(sps_site_profile_record($root)['origin']==='https://example.test','configured origin');
generic_check((fileperms(cms_db_path())&0077)===0,'credentials mode 0600');
generic_check((fileperms($root.'/data/private')&0077)===0,'private directory 0700');
try {sps_install_site($root,'Second','admin@example.test','https://example.test','different-password');throw new LogicException('reset accepted');}
catch (DomainException $expected) {generic_check(cms_site_config()===$after,'repeat setup rejected');}
generic_check(!file_exists($root.'/data/config/config.dat'),'no separate physical credential file');
generic_check(cms_owner_row()['email']==='admin@example.test','owner in unified accounts');
generic_check(cms_account_authenticate('owner',$password)===null,'owner cannot bypass factor via visitor login');
