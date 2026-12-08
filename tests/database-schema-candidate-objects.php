<?php
// Internal fixture companion; loaded by database-schema-candidate.php.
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


