<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();define('HTTPS',true);
require_once $source.'/system/core/visualizer/terrain-region-evidence.php';
require_once $source.'/system/core/api.php';
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
cms_access_initialize($db);
$origin='https://terrain-evidence.example.test';$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];
foreach([1,2,3] as $i) {
    cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,?)',
        [$i,'actor'.$i,'actor'.$i.'@example.test','fixture-password',time()]);
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
        [hash('sha256',str_repeat((string)$i,64)),$i,$origin,time()+600]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
}
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','files.upload')");
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
$n=0;function terrain_ev_check(bool $ok,string $why): void {global $n;if(!$ok) throw new LogicException($why);++$n;}
function terrain_ev_deny(callable $run,string $why): void {
    try {$run();} catch(DomainException|InvalidArgumentException $e) {terrain_ev_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
$sample=['format'=>1,'kind'=>'selected-regional-terrain-profile','selected_samples'=>[
    ['sample_index'=>0,'height_m'=>'17','state'=>'ok']]];
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
terrain_ev_deny(fn()=>$tx(fn(PDO $db)=>cms_visualizer_region_evidence_save_inside($db,2,$sample)),'No separate public session');
$_COOKIE['__Host-cms_user']=str_repeat('1',64);
terrain_ev_check(cms_visualizer_region_evidence_destination($db)===null,'Owner remains excluded from the public actor policy');
terrain_ev_deny(fn()=>$tx(fn(PDO $db)=>cms_visualizer_region_evidence_save_inside($db,1,$sample)),'Owner credentials cannot impersonate a public workspace account');
$_COOKIE['__Host-cms_user']=str_repeat('2',64);
terrain_ev_check(cms_visualizer_region_evidence_destination($db)===['actor'=>2,'login'=>'actor2'],'Separate eligible account is the destination');
terrain_ev_deny(fn()=>$tx(fn(PDO $db)=>cms_visualizer_region_evidence_save_inside($db,3,$sample)),'Cannot nominate a different public account');
$saved=$tx(fn(PDO $db)=>cms_visualizer_region_evidence_save_inside($db,2,$sample));
$ref=$saved['receipt'];$in=$ref['input'];
terrain_ev_check($ref['operation']==='workspace.file_text'&&$saved['text']===cms_calculation_json($sample),'Reuses exact existing private file broker');
$policy=$tx(fn(PDO $db)=>cms_workspace_policy_data($db,$in['workspace_id'],$in['node_id']));
terrain_ev_check($policy===['public_mask'=>0,'registered_mask'=>0,'grants'=>[]],'New evidence file private by default');
$_COOKIE['__Host-cms_user']=str_repeat('2',64);$ctx=CmsCoreApiContext::session($db,$origin);
$read=static fn(array $ref)=>cms_core_api_call('evidence.read',$ref,$ctx,1);
terrain_ev_check($read($ref)['result']['text']===$saved['text'],'Public account reads its selected immutable text through normal evidence API');
$_COOKIE['__Host-cms_user']=str_repeat('3',64);
terrain_ev_deny(fn()=>$read($ref),'Foreign account cannot read terrain evidence');
$_COOKIE['__Host-cms_user']=str_repeat('2',64);
$bad=$ref;$bad['result_sha256']=str_repeat('0',64);
terrain_ev_deny(fn()=>$read($bad),'Digest mismatch refused');
$meta=cms_workspace_metadata($db,2,$in['workspace_id'],$in['node_id']);
$stream=cms_workspace_text_stream('changed');
try {$tx(fn(PDO $db)=>cms_workspace_save_inside($db,2,$in['workspace_id'],$meta['workspace_revision'],
    $in['node_id'],$meta['revision'],$stream,'text/plain'));}finally{fclose($stream);}
terrain_ev_deny(fn()=>$read($ref),'Modified snapshot invalidates old receipt');
echo "POSITION_TERRAIN_REGION_EVIDENCE=PASS checks=$n\n";
