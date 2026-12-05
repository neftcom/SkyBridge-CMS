<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/system/core/workspace-copy.php';
trait WorkspaceBatchCounter {
    public int $reads=0;
    public array $statements=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) {$this->reads++;$this->statements[]=$query;}
        return parent::prepare($query,$options);
    }
    public function resetReads(): void {$this->reads=0;$this->statements=[];}
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';
    class WorkspaceBatchPDO extends CmsFixturePDO {use WorkspaceBatchCounter;}
    $db=new WorkspaceBatchPDO();
} else {
    class WorkspaceBatchPDO extends PDO {use WorkspaceBatchCounter;}
    $db=new WorkspaceBatchPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;function wb_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function wb_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){wb_check(true,'reject');return;}throw new LogicException('Expected rejection');}
function wb_id(int $n): string {return sprintf('%032x',$n);}
// Reference root orchestration before the batch change: same authorized
// children reader, per-space context, masks, and quota lookups.
function wb_old_root(PDO $db,int $actor,bool $trash): array {
    return cms_transaction($db,static function(PDO $db) use($actor,$trash): array {
        cms_project_actor($db,$actor);
        $canCreate=cms_access_allowed($db,$actor,'files.private');$items=[];
        $own=cms_query($db,"SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=? AND state='active'",[$actor])->fetch();
        $sql="SELECT w.workspace_id FROM core_workspaces w WHERE w.state='active' AND (
            w.owner_account_id=? OR EXISTS(SELECT 1 FROM core_workspace_policies p WHERE p.workspace_id=w.workspace_id AND ((p.public_mask|p.registered_mask)&1)<>0)
            OR EXISTS(SELECT 1 FROM core_workspace_grants a WHERE a.workspace_id=w.workspace_id AND (a.mask&1)<>0 AND ".cms_access_principal_match_sql().")) ORDER BY w.workspace_id";
        foreach(cms_query($db,$sql,[$actor,$actor,$actor,$actor]) as $row) {
            try {$listing=cms_workspace_children($db,$actor,$row['workspace_id'],'',$trash);} catch(DomainException $e) {continue;}
            array_push($items,...$listing['items']);
        }
        usort($items,static fn($a,$b)=>[$a['kind']==='file',$a['name'],$a['workspace_id'],$a['node_id']]<=>[$b['kind']==='file',$b['name'],$b['workspace_id'],$b['node_id']]);
        $canWrite=false;if ($canCreate&&!$trash) {try {cms_workspace_storage_budget($db,$actor,$actor);$canWrite=true;} catch(DomainException $e) {}}
        return ['workspace_id'=>$own['workspace_id']??'','revision'=>(int)($own['revision']??1),'title'=>'','can_create'=>$canCreate&&!$trash,
            'can_write_content'=>$canWrite,'items'=>$items,'used'=>cms_file_account_usage($db,$actor),'quota'=>cms_access_quota($db,$actor)];
    });
}
cms_access_initialize($db);
cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','files.upload')");
cms_query($db,"UPDATE core_group_records SET quota_bytes=100 WHERE kind='site' AND group_id='members'");
cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','file-policy.json','json',?,1)",['{"uploads_enabled":true,"max_file_bytes":1024}']);
foreach(range(1,404) as $i) {
    cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
    if ($i!==403) cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$i]);
}
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,404)');
function wb_add_space(PDO $db,int $owner): void {
    $w=wb_id($owner);$folder=wb_id(1000+$owner);$file=wb_id(2000+$owner);$hidden=wb_id(3000+$owner);$trash=wb_id(4000+$owner);
    cms_transaction($db,static function(PDO $db) use($w,$owner,$folder,$file,$hidden,$trash): void {
        cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1)',[$w,$owner]);
        foreach([[$folder,'folder',null],[$hidden,'hidden',null],[$trash,'trash',1]] as [$id,$name,$deleted]) {
            cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,deleted_at,created_at,updated_at) VALUES(?,?,?,'folder',?,1,1)",[$w,$id,$name,$deleted]);
            cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask) VALUES(?,?,?,?)',[$w,$id,$id===$folder?1:0,$id===$trash?33:0]);
        }
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,'file','file',1,1,1)",[$w,$file]);
        cms_query($db,'INSERT OR IGNORE INTO core_file_payloads(sha256,bytes) VALUES(?,0)',[hash('sha256','')]);
        cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,'text/plain',0,?,?,1)",[$w,$file,hash('sha256',''),$owner]);
        cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$w,$file]);
        cms_query($db,"INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask) VALUES(?,?,'account',1,9)",[$w,$file]);
    });
}
$last=0;$measure=[];
foreach([1,20,100,401] as $count) {
    foreach(range($last+1,$count) as $owner) wb_add_space($db,$owner);$last=$count;
    $db->resetReads();$old=wb_old_root($db,1,false);$before=$db->reads;
    $db->resetReads();$new=cms_workspace_root($db,1,false);$after=$db->reads;
    wb_check($old===$new,'root exact projection');
    wb_check(count($new['items'])===2*$count+1,'private nodes stay private');
    wb_check($after<=20+5*(int)ceil($count/400),'bounded root SQL');
    if ($count>1) wb_check($after<$before,'root reduced SQL');
    $measure[]="$count:$before->$after";
}
foreach([[1,true],[2,false],[2,true],[403,false],[403,true]] as [$actor,$trash]) {
    wb_check(wb_old_root($db,$actor,$trash)===cms_workspace_root($db,$actor,$trash),'root actor/trash equivalence');
}
wb_check(count(cms_workspace_root($db,403,false)['items'])===401,'public-only registered actor');
wb_check(cms_workspace_root($db,403,true)['items']===[],'public-only actor cannot see private trash');
wb_reject(fn()=>cms_workspace_root($db,404,false));
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=2',[time()+3600]);wb_reject(fn()=>cms_workspace_root($db,2,false));
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=2');
// Two namespaces (including the second batch) share one project ceiling.
$group=wb_id(9000);
cms_transaction($db,static function(PDO $db) use($group): void {
    cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES('project',?,'Fixture',3,1)",[$group]);
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,3,'active',1),('project',?,2,'active',1)",[$group,$group]);
    cms_query($db,"INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('project',?,'reader','Reader')",[$group]);
    cms_query($db,"INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('project',?,'reader','project.files.read')",[$group]);
    cms_query($db,"INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('project',?,'account',2,'reader')",[$group]);
    cms_query($db,"INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,project_group_id,mask) VALUES(?,?,'project_group',?,9)",[wb_id(3),wb_id(3003),$group]);
    cms_query($db,"INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,project_group_id,role_id,mask) VALUES(?,?,'project_role',?,'reader',9)",[wb_id(401),wb_id(3401),$group]);
});
$old=wb_old_root($db,2,false);$db->resetReads();$new=cms_workspace_root($db,2,false);
wb_check($new===$old,'project grant projection');
$granted=array_filter($new['items'],static fn($item)=>in_array($item['node_id'],[wb_id(3003),wb_id(3401)],true));
wb_check(count($granted)===2&&array_column($granted,'mask')===[1,1],'ceiling narrows group and role');
wb_check(count(array_filter($db->statements,static fn($q)=>str_contains($q,'FROM core_project_grant_candidates')))===1,'one project ceiling read');
cms_query($db,"UPDATE core_group_records SET state='archived' WHERE kind='project' AND group_id=?",[$group]);
wb_check(!array_filter(cms_workspace_root($db,2,false)['items'],static fn($item)=>in_array($item['node_id'],[wb_id(3003),wb_id(3401)],true)),'archived group grants disappear');
// Metadata and lineage have one SQL projection. Compare the complete old
// authorized row against the current path reader, not just statement counts.
$pathMetric=cms_transaction($db,static function(PDO $db): array {
    $w=wb_id(1);$ctx=cms_workspace_context($db,$w,1);$node=wb_id(2001);
    $db->resetReads();
    $old=cms_query($db,cms_workspace_row_sql().' WHERE n.workspace_id=? AND n.node_id=?',[$w,$node])->fetch();
    $trail=cms_workspace_tree_lineage($db,$w,$node);$old['scope_id']=$trail[0]['node_id'];$old['mask']=cms_workspace_mask($db,$ctx,$old['scope_id']);
    $before=$db->reads;$db->resetReads();$new=cms_workspace_path($db,$ctx,$node);$after=$db->reads;
    wb_check($old===$new&&$before===$after+1,'current version and ancestry in one projection');
    wb_reject(fn()=>cms_workspace_path($db,$ctx,wb_id(4001)));
    wb_check(cms_workspace_path($db,$ctx,wb_id(4001),true)['deleted_at']===1,'trash leaf admitted explicitly');
    return [$before,$after];
});
// A delegated write uses the destination owner's quota, never the actor's.
$stream=cms_workspace_text_stream(str_repeat('x',60));
try {cms_transaction($db,fn(PDO $db)=>cms_workspace_save_inside($db,1,wb_id(2),1,wb_id(2002),1,$stream,'text/plain'));}
finally {fclose($stream);}
cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,quota_bytes) VALUES('site','tiny','Tiny',20)");
cms_query($db,"INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','group','tiny','member')");
cms_query($db,"DELETE FROM core_group_memberships WHERE kind='site' AND account_id=2");
cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',2,'tiny')");
wb_check(cms_file_account_usages($db,[1,2])===[1=>0,2=>60],'per-owner usage');
$old=wb_old_root($db,1,false);$new=cms_workspace_root($db,1,false);
wb_check($old===$new,'owner-specific quota projection');
$indexed=array_column($new['items'],null,'node_id');
wb_check(!$indexed[wb_id(2002)]['can_write_content']&&$indexed[wb_id(2003)]['can_write_content'],'over-quota owner cannot accept writes');
cms_transaction($db,static function(PDO $db): void {
    $w=wb_id(1);$ctx=cms_workspace_context($db,$w,1);$guest=cms_workspace_context($db,$w,null);
    wb_check(cms_workspace_masks_many($db,[$w=>$ctx])[$w]===cms_workspace_masks($db,$ctx),'scalar mask adapter');
    wb_check(cms_workspace_masks($db,$guest)[wb_id(1001)]===1&&cms_workspace_masks($db,$guest)[wb_id(2001)]===0,'guest rights');
    $other=cms_workspace_context($db,wb_id(2),2);
    try {cms_workspace_masks_many($db,[$w=>$ctx,wb_id(2)=>$other]);throw new RuntimeException('Mixed actor accepted');} catch(LogicException $e) {wb_check(true,'mixed actor rejected');}
    $scope=wb_id(1001);
    for($i=1;$i<=100;$i++) {
        $id=wb_id(5000+$i);
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,name,kind,created_at,updated_at) VALUES(?,?,?,'folder',1,1)",[$w,$id,'scope'.$i]);
        cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,registered_mask) VALUES(?,?,?)',[$w,$id,$i%64]);
    }
    $keys=array_keys(cms_workspace_policy_catalog($db,$w));$db->resetReads();$old=[];
    foreach($keys as $key) $old[$key]=cms_workspace_policy_union(cms_workspace_policy_data($db,$w,$key));
    $before=$db->reads;$db->resetReads();$unions=cms_workspace_policy_unions($db,$w);
    wb_check($unions===$old&&$before===2*count($keys)&&$db->reads===2,'policy catalog and query budget');
    $db->resetReads();$receipt=cms_workspace_audience_inside($db,1,$w,(int)$ctx['revision'],$scope,3,1);
    wb_check($receipt['revision']===(int)$ctx['revision']+1,'one policy revision');
    wb_check(!array_filter($db->statements,static fn($q)=>str_contains($q,'ORDER BY g.title,r.title,r.role_id')),'no UI catalog during mutation');
    wb_check(cms_workspace_policy_data($db,$w,$scope)['public_mask']===3,'live policy changed');
    wb_reject(fn()=>cms_workspace_audience_inside($db,1,$w,(int)$ctx['revision'],$scope,0,0));
    wb_check($db->inTransaction(),'outer transaction retained');
});
// The batch quota/usage readers include zero owners and do not cache writes.
wb_check(cms_access_quotas($db,[1,403,9999,1])===[1=>100,403=>0,9999=>0],'quota map');
wb_check(cms_file_account_usages($db,[1,403,9999])===[1=>0,403=>0,9999=>0],'usage map');
cms_query($db,"UPDATE core_group_records SET quota_bytes=0 WHERE kind='site' AND group_id='members'");
wb_check(wb_old_root($db,1,false)===cms_workspace_root($db,1,false),'zero quota');
wb_check(!cms_workspace_root($db,1,false)['can_write_content'],'quota denies writes');
wb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' workspace batch checks; root prepared reads '.implode(', ',$measure).'; path reads '.implode('->',$pathMetric).".\n";
