<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-workspaces-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
require_once $root.'/system/core/workspace-copy.php';
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require $root.'/tests/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','file-policy.json','json',?,1)",['{"uploads_enabled":true,"max_file_bytes":1048576}']);
cms_access_initialize($db);
foreach(range(1,6) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',
    [$i,'fixture'.$i,'fixture'.$i.'@example.invalid','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,6)');
foreach(['project.create','files.upload'] as $permission) cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member',?)",[$permission]);
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
foreach(range(1,5) as $i) cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
$n=0;
function ws_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function ws_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|PDOException $e){ws_check(true,'rejected');return;}throw new LogicException('Unauthorized operation accepted.');}
function ws_tx(PDO $db,callable $fn): mixed {return cms_transaction($db,$fn);}
function ws_rev(PDO $db,string $workspace): int {return (int)cms_query($db,'SELECT revision FROM core_workspaces WHERE workspace_id=?',[$workspace])->fetchColumn();}
function ws_node_rev(PDO $db,string $workspace,string $node): int {return (int)cms_query($db,'SELECT revision FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$workspace,$node])->fetchColumn();}
function ws_policy(int $public=0,int $registered=0,array $grants=[]): array {
    return ['public_mask'=>$public,'registered_mask'=>$registered,'grants'=>$grants];
}
function ws_grant(string $principal,int $account,string $site,string $project,string $role,int $mask): array {
    return ['principal'=>$principal,'account_id'=>$account,'site_group_id'=>$site,'project_group_id'=>$project,'role_id'=>$role,'mask'=>$mask];
}
function ws_file(PDO $db,int $actor,string $space,string $parent,string $name,string $body): array {
    $stream=cms_workspace_text_stream($body);
    try {return ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,$actor,$space,ws_rev($db,$space),$parent,$name,'file',$stream,'text/plain'));}
    finally {fclose($stream);}
}
function ws_save(PDO $db,int $actor,string $space,string $node,string $body): array {
    $stream=cms_workspace_text_stream($body);
    try {return ws_tx($db,fn()=>cms_workspace_save_inside($db,$actor,$space,ws_rev($db,$space),$node,ws_node_rev($db,$space,$node),$stream,'text/plain'));}
    finally {fclose($stream);}
}
$a=ws_tx($db,fn()=>cms_project_create_inside($db,1,'Alpha'))['group_id'];
$b=ws_tx($db,fn()=>cms_project_create_inside($db,3,'Beta'))['group_id'];
$read=ws_tx($db,fn()=>cms_project_role_save_inside($db,1,$a,1,'','Reader',['project.files.read']))['role_id'];
ws_tx($db,fn()=>cms_project_invite_inside($db,1,$a,2,2,[$read]));
ws_tx($db,fn()=>cms_project_reply_inside($db,2,$a,3,true));
$empty=cms_workspace_root($db,5,false);
ws_check($empty['workspace_id']===''&&$empty['can_create']&&$empty['items']===[],'account without project can create files');
$initial=ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,'',1,'','src','folder'));$w=$initial['workspace_id'];$f=$initial['node_id'];
$independent=ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,5,'',1,'','own','folder'));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,'',1,'','stale root','folder')));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,2,$w,ws_rev($db,$w),'','not mine','folder')));
ws_check(count(cms_workspace_root($db,5,false)['items'])===1,'own root without membership');
$body=str_repeat('<?php echo "stored as data"; ?>'."\n",12000);
$file=ws_file($db,1,$w,$f,'main.php',$body)['node_id'];
ws_check(cms_workspace_text($db,1,$w,$file)['text']===$body,'text roundtrip, no execution');
ws_reject(fn()=>cms_workspace_metadata($db,null,$w,$file));
ws_reject(fn()=>cms_workspace_metadata($db,2,$w,$file));
ws_reject(fn()=>cms_workspace_metadata($db,3,$w,$file));
$policy=ws_policy(0,0,[
    ws_grant('project_group',0,'',$a,'',CMS_WS_READ|CMS_WS_EDIT),
    ws_grant('project_group',0,'',$b,'',CMS_WS_READ)]);
ws_tx($db,fn()=>cms_workspace_policy_write_inside($db,1,$w,ws_rev($db,$w),$f,$policy));
ws_check(cms_workspace_metadata($db,2,$w,$file)['mask']===CMS_WS_READ,'local role is a ceiling');
ws_check(array_column(cms_workspace_root($db,2,false)['items'],'node_id')===[$f],'candidate listing uses matching live principal');
$targets=cms_workspace_policy_read($db,1,$w,$f)['targets'];
ws_check(array_column($targets['projects'],'group_id')===[$a],'target catalog only active own groups');
ws_check(in_array('Beta',$targets['labels'],true),'existing grant label includes external group');
ws_check(cms_access_principal_key($policy['grants'][0])===cms_access_principal_key(array_replace($policy['grants'][0],['mask'=>CMS_WS_READ])),'principal identity independent of permission mask');
ws_reject(fn()=>ws_save($db,2,$w,$file,'forbidden'));
ws_check(cms_workspace_text($db,3,$w,$file)['text']===$body,'explicit external project grant');
ws_check(array_column(cms_workspace_root($db,3,false)['items'],'node_id')===[$f],'shared root appears in ordinary tree');
ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,1,$w,ws_rev($db,$w),$f,'fixture5',CMS_WS_READ));
ws_check(count(cms_workspace_root($db,5,false)['items'])===2,'own and shared folders appear together');
ws_check(cms_workspace_children($db,3,$w,'',false)['title']==='','external resource does not reveal private workspace name');
ws_reject(fn()=>cms_workspace_open_current($db,3,$w,$file,CMS_WS_DOWNLOAD));
ws_reject(fn()=>cms_workspace_policy_read($db,2,$w,$f));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_policy_write_inside($db,1,$w,ws_rev($db,$w),$file,$policy)));
$policy['public_mask']=CMS_WS_READ;
ws_tx($db,fn()=>cms_workspace_policy_write_inside($db,1,$w,ws_rev($db,$w),$f,$policy));
ws_check(cms_workspace_text($db,null,$w,$file)['text']===$body,'public view explicit');
ws_reject(fn()=>cms_workspace_open_current($db,null,$w,$file,CMS_WS_DOWNLOAD));
$policy['public_mask']=CMS_WS_READ|CMS_WS_DOWNLOAD;
ws_tx($db,fn()=>cms_workspace_policy_write_inside($db,1,$w,ws_rev($db,$w),$f,$policy));
$download=cms_workspace_open_current($db,null,$w,$file,CMS_WS_DOWNLOAD);
try {ws_check(stream_get_contents($download['stream'])===$body&&$download['sha256']===hash('sha256',$body),'separate download permission');}
finally {fclose($download['stream']);}
$stream=cms_workspace_text_stream('new');
try {$prepared=CmsFilePreparedSource::prepare($stream,1048576,true);} finally {fclose($stream);}
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_save_inside($db,1,$w,ws_rev($db,$w),$file,ws_node_rev($db,$w,$file),$prepared,'text/plain','')));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_save_inside($db,2,$w,ws_rev($db,$w),$file,ws_node_rev($db,$w,$file),$prepared,'text/plain',$f)));
ws_check(cms_workspace_text($db,1,$w,$file)['text']===$body,'staged bytes do not bypass parent or live ACL');
ws_tx($db,fn()=>cms_workspace_save_inside($db,1,$w,ws_rev($db,$w),$file,ws_node_rev($db,$w,$file),$prepared,'text/plain',$f));
ws_check(cms_workspace_text($db,null,$w,$file)['text']==='new','only current revision exposed');
ws_check((int)cms_query($db,'SELECT count(*) FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$w,$file])->fetchColumn()===2,'immutable history retained');
ws_check(cms_file_account_usage($db,1)===strlen($body)+3,'all versions count toward owner quota');
$old=ws_rev($db,$w);$q=cms_file_account_usage($db,1);
cms_query($db,"UPDATE core_group_records SET quota_bytes=? WHERE kind='site' AND group_id='members'",[$q]);
ws_reject(fn()=>ws_save($db,1,$w,$file,'quota'));
ws_check(ws_rev($db,$w)===$old&&cms_workspace_text($db,1,$w,$file)['text']==='new','quota rollback');
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
$dest=ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,$w,ws_rev($db,$w),'','private','folder'))['node_id'];
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_move_inside($db,1,$w,ws_rev($db,$w),$file,ws_node_rev($db,$w,$file),$dest,'main.php',false)));
ws_tx($db,fn()=>cms_workspace_move_inside($db,1,$w,ws_rev($db,$w),$file,ws_node_rev($db,$w,$file),$dest,'main.php',true));
ws_reject(fn()=>cms_workspace_text($db,null,$w,$file));
ws_check(cms_workspace_text($db,1,$w,$file)['text']==='new','move preserves identity and bytes, applies destination ACL');
ws_tx($db,fn()=>cms_workspace_delete_inside($db,1,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest),false));
ws_reject(fn()=>cms_workspace_metadata($db,1,$w,$file));
ws_check(count(cms_workspace_children($db,1,$w,'',true)['items'])===1,'deleted scope visible in authorized trash');
ws_tx($db,fn()=>cms_workspace_delete_inside($db,1,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest),true));
ws_check(cms_workspace_text($db,1,$w,$file)['text']==='new','restore preserves descendants');
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,$w,1,'','stale','folder')));
$beforePublic=cms_workspace_policy_read($db,1,$w,$f)['policy'];
ws_tx($db,fn()=>cms_workspace_audience_inside($db,1,$w,ws_rev($db,$w),$f,0,0));
ws_tx($db,fn()=>cms_project_archive_inside($db,1,$a,4));
ws_check(cms_workspace_text($db,1,$w,$file)['text']==='new','archive of grant group does not hide owner files');
ws_reject(fn()=>cms_workspace_metadata($db,2,$w,$f));
ws_tx($db,fn()=>cms_project_restore_inside($db,1,$a,5));
ws_check(cms_workspace_metadata($db,2,$w,$f)['mask']===CMS_WS_READ,'restored group grants resume');
// Independent audience edits retain grants; exact login and single-grant
// operations use the same policy writer and aggregate revision.
$before=cms_workspace_policy_read($db,1,$w,$f)['policy'];
ws_check($before['grants']===$beforePublic['grants'],'closing public access retains explicit grants');
ws_tx($db,fn()=>cms_workspace_audience_inside($db,1,$w,ws_rev($db,$w),$f,0,0));
$changed=cms_workspace_policy_read($db,1,$w,$f)['policy'];
ws_check($changed['grants']===$before['grants']&&$changed['public_mask']===0,'audience changes preserve explicit grants');
ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,1,$w,ws_rev($db,$w),$dest,'FIXTURE5',CMS_WS_READ|CMS_WS_DOWNLOAD));
ws_check(cms_workspace_text($db,5,$w,$file)['text']==='new','verified account grant via exact login');
$grant=ws_grant('account',5,'','','',CMS_WS_READ);
ws_tx($db,fn()=>cms_workspace_grant_inside($db,1,$w,ws_rev($db,$w),$dest,$grant,true));
ws_reject(fn()=>cms_workspace_text($db,5,$w,$file));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,2,$w,ws_rev($db,$w),$dest,'fixture5',CMS_WS_READ)));
$destinations=cms_workspace_destinations($db,1,$w,$dest);
ws_check(!in_array($dest,array_column($destinations,'node_id'),true)&&in_array('',array_column($destinations,'node_id'),true),'no self destination, root retained');
ws_tx($db,fn()=>cms_project_archive_inside($db,3,$b,1));
ws_tx($db,fn()=>cms_workspace_audience_inside($db,1,$w,ws_rev($db,$w),$f,0,0));
ws_check(count(cms_workspace_policy_read($db,1,$w,$f)['policy']['grants'])===count($before['grants']),'dormant group grants do not block unrelated edit');
// A confirmed purge restores quota without removing other scopes or audit.
$beforeBytes=cms_file_account_usage($db,1);
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_purge_inside($db,1,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest))));
ws_tx($db,fn()=>cms_workspace_delete_inside($db,1,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest),false));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_purge_inside($db,5,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest))));
ws_tx($db,fn()=>cms_workspace_purge_inside($db,1,$w,ws_rev($db,$w),$dest,ws_node_rev($db,$w,$dest)));
ws_check($beforeBytes>0&&cms_file_account_usage($db,1)===0,'permanent deletion releases quota for all removed versions');
ws_check(cms_workspace_metadata($db,1,$w,$f)['kind']==='folder','other roots preserved');
ws_reject(fn()=>cms_workspace_metadata($db,1,$w,$file));
$copySource=ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,$w,ws_rev($db,$w),'','copy-source','folder'))['node_id'];
$copyFile=ws_file($db,1,$w,$copySource,'note.txt','first')['node_id'];
ws_save($db,1,$w,$copyFile,'latest');
$copyTrash=ws_tx($db,fn()=>cms_workspace_insert_node_inside($db,1,$w,ws_rev($db,$w),$copySource,'trash','folder'))['node_id'];
ws_file($db,1,$w,$copyTrash,'hidden.txt','hidden');
ws_tx($db,fn()=>cms_workspace_delete_inside($db,1,$w,ws_rev($db,$w),$copyTrash,1,false));
$copyTo=$independent['workspace_id'];$copyParent=$independent['node_id'];
$doCopy=static fn(int $actor,string $target,int $rev,string $parent,string $name,bool $confirm=false)=>ws_tx($db,fn()=>cms_workspace_copy_inside($db,$actor,$w,ws_rev($db,$w),$copySource,ws_node_rev($db,$w,$copySource),$target,$rev,$parent,$name,$confirm));
ws_reject(fn()=>$doCopy(5,$copyTo,ws_rev($db,$copyTo),'','forbidden'));
ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,1,$w,ws_rev($db,$w),$copySource,'fixture5',CMS_WS_READ));
ws_reject(fn()=>$doCopy(5,$copyTo,ws_rev($db,$copyTo),'','no-download'));
ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,1,$w,ws_rev($db,$w),$copySource,'fixture5',CMS_WS_READ|CMS_WS_DOWNLOAD));
$sourceRevision=ws_rev($db,$w);$destRevision=ws_rev($db,$copyTo);
$destinations=cms_workspace_copy_destinations($db,5,$w,$copySource);
ws_check(in_array($copyParent,array_column($destinations,'parent_id'),true)&&!in_array($copySource,array_column($destinations,'parent_id'),true),'copy destinations across namespaces, no source subtree');
ws_reject(fn()=>$doCopy(5,$copyTo,$destRevision-1,'','stale'));
$copy=$doCopy(5,$copyTo,$destRevision,'','copied');$copied=$copy['node_id'];
ws_check($copy['revision']===$destRevision+1&&ws_rev($db,$w)===$sourceRevision,'one destination revision, source unchanged');
$items=cms_workspace_children($db,5,$copyTo,$copied,false)['items'];
ws_check(count($items)===1&&$items[0]['name']==='note.txt'&&$items[0]['head_version']===1,'copy only live current versions');
ws_check($items[0]['node_id']!==$copyFile&&cms_workspace_text($db,5,$copyTo,$items[0]['node_id'])['text']==='latest','new identity and exact current bytes');
ws_reject(fn()=>cms_workspace_metadata($db,null,$copyTo,$copied));
ws_check(cms_workspace_policy_read($db,5,$copyTo,$copied)['policy']===ws_policy(),'private new root does not clone grants');
ws_reject(fn()=>$doCopy(5,$copyTo,ws_rev($db,$copyTo),'','copied'));
ws_reject(fn()=>$doCopy(1,$w,ws_rev($db,$w),$copySource,'recursive'));
ws_tx($db,fn()=>cms_workspace_policy_write_inside($db,5,$copyTo,ws_rev($db,$copyTo),$copyParent,ws_policy(CMS_WS_READ)));
ws_reject(fn()=>$doCopy(5,$copyTo,ws_rev($db,$copyTo),$copyParent,'no-share',true));
ws_tx($db,fn()=>cms_workspace_grant_login_inside($db,1,$w,ws_rev($db,$w),$copySource,'fixture5',CMS_WS_READ|CMS_WS_DOWNLOAD|CMS_WS_SHARE));
ws_reject(fn()=>$doCopy(5,$copyTo,ws_rev($db,$copyTo),$copyParent,'need-confirm'));
$publicCopy=$doCopy(5,$copyTo,ws_rev($db,$copyTo),$copyParent,'public-copy',true)['node_id'];
ws_check(cms_workspace_metadata($db,null,$copyTo,$publicCopy)['kind']==='folder','confirmed audience applies destination policy');
$before=ws_rev($db,$copyTo);$used=cms_file_account_usage($db,5);
cms_query($db,"UPDATE core_group_records SET quota_bytes=? WHERE kind='site' AND group_id='members'",[$used]);
ws_reject(fn()=>$doCopy(5,$copyTo,$before,'','quota-failed'));
ws_check(ws_rev($db,$copyTo)===$before&&cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? AND name=?',[$copyTo,'quota-failed'])->fetchColumn()===false,'whole tree rolled back on quota failure');
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
cms_workspace_verify_storage($db);
if (!$bridge) cms_db_integrity($db,true);else ws_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'full FK check');
ws_check((int)cms_query($db,'SELECT count(*) FROM core_operation_events WHERE domain=\'file\' AND subject=?',[$w])->fetchColumn()===ws_rev($db,$w),'one audit event per successful revision');
// Owner recovery preserves the logical namespace and all historical versions.
$archive=$copyTo;$retainedBytes=cms_file_account_usage($db,5);
ws_tx($db,fn()=>cms_workspace_account_delete_inside($db,5,true));
$archiveRev=ws_rev($db,$archive);
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,1,$archive,$archiveRev,5)));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,6,$archive,$archiveRev-1,5)));
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,6,$archive,$archiveRev,1)));
cms_query($db,"UPDATE core_group_records SET quota_bytes=0 WHERE kind='site' AND group_id='members'");
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,6,$archive,$archiveRev,5)));
cms_query($db,"UPDATE core_group_records SET quota_bytes=4194304 WHERE kind='site' AND group_id='members'");
ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,6,$archive,$archiveRev,5));
ws_check(cms_file_account_usage($db,5)===$retainedBytes,'all retained versions count toward restored quota');
ws_check(cms_workspace_root($db,5,false)['workspace_id']===$archive&&ws_rev($db,$archive)===$archiveRev+1,'archive recovered with same identity');
ws_reject(fn()=>ws_tx($db,fn()=>cms_workspace_recover_owner_inside($db,6,$archive,$archiveRev,5)));
ws_tx($db,static function() use($db,$archive): void {
    $context=cms_resource_workspace_subject($db,$archive,5);
    ws_check((bool)$context['actor_valid']&&(bool)$context['actor_allowed'],'restored namespace live owner capability');
    cms_query($db,'INSERT OR IGNORE INTO core_account_individual(account_id) VALUES(5)');
    cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=5');
    $context=cms_resource_workspace_subject($db,$archive,5);
    ws_check((bool)$context['actor_valid']&&!(bool)$context['actor_allowed'],'individual grant replacement');
    cms_query($db,'DELETE FROM core_account_individual WHERE account_id=5');
});
echo "PASS: $n workspace ACL, content, quota, move, trash and group lifecycle checks".($bridge?" (SQLite bridge).":".")."\n";
