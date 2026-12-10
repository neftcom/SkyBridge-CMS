<?php
// Core-owned persistence of bounded kinds of ACL relations. This is not an
// authorization endpoint: domain writers must first validate their live actor,
// target, permission catalog, delegation ceiling and aggregate revision.
function cms_access_relation_spec(string $kind): array {
    return match($kind) {
        'site.role.permissions'=>['core_role_permissions',['role_id'],['string'],'permission',false],
        'site.group.roles'=>['core_group_roles',['group_id'],['string'],'role_id',false],
        'site.account.groups'=>['core_account_groups',['account_id'],['int'],'group_id',false],
        'site.account.roles'=>['core_account_roles',['account_id'],['int'],'role_id',false],
        'site.account.individual'=>['core_account_individual_permissions',['account_id'],['int'],'permission',false],
        'project.role.permissions'=>['core_project_role_permissions',['group_id','role_id'],['string','string'],'permission',false],
        'project.member.roles'=>['core_project_member_roles',['group_id','account_id'],['string','int'],'role_id',false],
        'type.account.roles'=>['core_content_account_roles',['type_key','account_id'],['string','int'],'role_key',true],
        'type.group.roles'=>['core_content_group_roles',['type_key','group_id'],['string','string'],'role_key',true],
        'placement.account.roles'=>['core_placement_account_roles',['block_id','account_id'],['int','int'],'role_key',true],
        'placement.group.roles'=>['core_placement_group_roles',['block_id','group_id'],['int','string'],'role_key',true],
        default=>throw new InvalidArgumentException('Unknown access relation.')
    };
}
function cms_access_relation_keys(array $keys,array $types): void {
    if (!array_is_list($keys)||count($keys)!==count($types))
        throw new InvalidArgumentException('Invalid access relation scope.');
    foreach($keys as $i=>$key) {
        if ($types[$i]==='int'?(!is_int($key)||$key<1):(!is_string($key)||$key===''))
            throw new InvalidArgumentException('Invalid access relation identity.');
    }
}
function cms_access_relation_definition(string $kind,array $keys): array {
    [$table,$columns,$types,$value,$single]=cms_access_relation_spec($kind);
    cms_access_relation_keys($keys,$types);
    $where=implode(' AND ',array_map(static fn(string $column)=>$column.'=?',$columns));
    return [$table,$columns,$where,$value,$single];
}
// All relations have a fixed, typed scope and one final identity. A null
// selection enumerates that scope; an empty selection reads nothing.
// This is an administrative projection, not an effective permission check.
function cms_access_relation_map(PDO $db,string $kind,array $prefix,?array $selected=null): array {
    [$table,$columns,$types,$value]=cms_access_relation_spec($kind);
    $key=array_pop($columns);$type=array_pop($types);
    cms_access_relation_keys($prefix,$types);
    $out=[];$batches=[null];
    if ($selected!==null) {
        if (!array_is_list($selected)) throw new InvalidArgumentException('Invalid access relation selection.');
        foreach($selected as $id) {cms_access_relation_keys([$id],[$type]);$out[$id]=[];}
        if (!$out) return [];
        $batches=array_chunk(array_values(array_unique($selected,SORT_STRING)),400);
    }
    $read=static function(PDO $db) use($table,$columns,$key,$value,$prefix,$batches,$out): array {
        foreach($batches as $batch) {
            $where=array_map(static fn(string $column)=>$column.'=?',$columns);$args=$prefix;
            if ($batch!==null) {$where[]=$key.' IN ('.implode(',',array_fill(0,count($batch),'?')).')';array_push($args,...$batch);}
            $sql="SELECT $key AS relation_key,$value AS relation_value FROM $table".($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY $key,$value";
            foreach(cms_query($db,$sql,$args) as $row) $out[$row['relation_key']][]=$row['relation_value'];
        }
        return $out;
    };
    return count($batches)>1&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
}
function cms_access_relation_values(PDO $db,string $kind,array $keys): array {
    // Validate the full key before splitting the final identity.
    cms_access_relation_definition($kind,$keys);$id=array_pop($keys);
    return cms_access_relation_map($db,$kind,$keys,[$id])[$id];
}
// One current administrative projection of both principal kinds. This is
// deliberately not an effective access resolver; authorization belongs to
// the caller. The scope primary key bounds the read, no per-account lookup.
function cms_access_scoped_assignments_model(PDO $db,string $kind,string|int $scope): array {
    if (!in_array($kind,['type','placement'],true)) throw new InvalidArgumentException('Invalid scope kind.');
    cms_access_relation_keys([$scope],[$kind==='type'?'string':'int']);
    $accounts=[];$groups=[];
    foreach(cms_query($db,"SELECT r.principal_kind,r.account_id,r.group_id,a.login,r.role_key
        FROM core_scoped_role_assignments r LEFT JOIN core_accounts a ON a.id=r.account_id
        WHERE r.scope_kind=? AND r.scope_key=? ORDER BY r.principal_kind,a.login,r.principal_key",[$kind,(string)$scope]) as $r) {
        if ($r['principal_kind']==='account') $accounts[]=['account_id'=>(int)$r['account_id'],'login'=>$r['login'],'role_key'=>$r['role_key']];
        else $groups[$r['group_id']]=$r['role_key'];
    }
    return [$accounts,$groups];
}
// The two ACL storage shapes (named assignments and resource masks) use
// one reconciliation rule. Identity is stable; unchanged rows are untouched.
function cms_access_relation_delta(array $before,array $after): array {
    $changed=[];
    foreach($after as $id=>$v) if (!array_key_exists($id,$before)||$before[$id]!==$v) $changed[$id]=$v;
    return [array_diff_key($before,$after),$changed];
}
// All changes share the fixed typed prefix, and are validated before writing.
// A list of [identity, values] pairs preserves string/int identity types.
function cms_access_relation_replace_many_inside(PDO $db,string $kind,array $prefix,array $replacements): void {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    [$table,$columns,$types,$value,$single]=cms_access_relation_spec($kind);
    $key=end($columns);$type=array_pop($types);cms_access_relation_keys($prefix,$types);
    if (!array_is_list($replacements)) throw new InvalidArgumentException('Invalid access relation replacements.');
    $ids=[];$seen=[];
    foreach($replacements as $row) {
        if (!is_array($row)||!array_is_list($row)||count($row)!==2||!is_array($row[1]))
            throw new InvalidArgumentException('Invalid access relation replacement.');
        [$id,$values]=$row;cms_access_relation_keys([$id],[$type]);
        if (isset($seen[$id])) throw new InvalidArgumentException('Duplicate access relation identity.');
        $seen[$id]=true;$ids[]=$id;
        if (!array_is_list($values)||($single&&count($values)>1)) throw new InvalidArgumentException('Invalid access relation cardinality.');
        foreach($values as $v) if (!is_string($v)||$v==='') throw new InvalidArgumentException('Invalid access relation value.');
        if (count(array_unique($values,SORT_STRING))!==count($values)) throw new InvalidArgumentException('Duplicate access relation value.');
    }
    if (!$ids) return;
    $old=cms_access_relation_map($db,$kind,$prefix,$ids);$remove=[];$insert=[];
    foreach($replacements as [$id,$values]) {
        [$gone,$added]=cms_access_relation_delta(array_combine($old[$id],$old[$id]),array_combine($values,$values));
        foreach($gone as $v) $remove[]=[$id,$v];
        foreach($added as $v) $insert[]=[...$prefix,$id,$v];
    }
    if ($kind==='site.account.groups') {
        require_once __DIR__.'/membership.php';
        cms_site_membership_delta_inside($db,$remove,$insert);return;
    }
    if (in_array($kind,['site.role.permissions','project.role.permissions','site.group.roles','site.account.roles','project.member.roles'],true)) {
        cms_access_named_relation_delta_inside($db,$kind,$prefix,$remove,$insert);return;
    }
    // Type and placement assignments now share one physical table. The
    // typed read projections cannot be mutated; use the canonical key.
    if ($single) {
        [$scopeKind,$principalKind]=explode('.',$kind,3);
        $scopeKey=(string)$prefix[0];
        $where='scope_kind=? AND scope_key=? AND principal_kind=?';
        $args=[$scopeKind,$scopeKey,$principalKind];
        // A changed single role updates the existing identity in place; only
        // removed principals require DELETE. Avoid delete/reinsert churn.
        $changed=[];foreach($insert as [,$id,]) $changed[(string)$id]=true;
        $remove=array_values(array_filter($remove,static fn(array $pair)=>!isset($changed[(string)$pair[0]])));
        foreach(array_chunk($remove,intdiv(800-count($args),2)) as $batch) {
            $tuples=cms_database_values(count($batch),['string','string']);
            $pairs=[];foreach($batch as [$id,$role]) {$pairs[]=(string)$id;$pairs[]=$role;}
            cms_query($db,"DELETE FROM core_scoped_role_assignments WHERE $where AND (principal_key,role_key) IN (VALUES $tuples)",[...$args,...$pairs]);
        }
        $rows=[];foreach($insert as [$scope,$id,$role]) $rows[]=[$scopeKind,(string)$scope,$principalKind,(string)$id,$role];
        cms_insert_batches($db,'INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES',$rows,' ON CONFLICT(scope_kind,scope_key,principal_kind,principal_key) DO UPDATE SET role_key=excluded.role_key');
        return;
    }
    $where=implode(' AND ',array_map(static fn(string $column)=>$column.'=?',array_slice($columns,0,-1)));
    foreach(array_chunk($remove,intdiv(800-count($prefix),2)) as $batch) {
        $tuples=cms_database_values(count($batch),[$type,'string']);
        cms_query($db,"DELETE FROM $table WHERE ".($where?$where.' AND ':'')."($key,$value) IN (VALUES $tuples)",[...$prefix,...array_merge(...$batch)]);
    }
    $fields=implode(',',[...$columns,$value]);
    cms_insert_batches($db,"INSERT INTO $table($fields) VALUES",$insert);
}
function cms_access_relation_replace_inside(PDO $db,string $kind,array $keys,array $values): void {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    cms_access_relation_definition($kind,$keys);$id=array_pop($keys);
    cms_access_relation_replace_many_inside($db,$kind,$keys,[[$id,$values]]);
}
// Resource grants carry a mask rather than a named role. The identity
// contract and the delegation ceiling still belong to their domain service.
function cms_access_workspace_grant_row(array $g): array {
    return ['principal'=>$g['principal'],'account_id'=>(int)($g['account_id']??0),
        'site_group_id'=>$g['site_group_id']??'','project_group_id'=>$g['project_group_id']??'','role_id'=>$g['role_id']??'','mask'=>(int)$g['mask']];
}
function cms_access_workspace_grants_replace_inside(PDO $db,string $workspace,string $scope,array $grants): void {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    if (!array_is_list($grants)) throw new InvalidArgumentException('Invalid resource grants.');
    $after=[];$new=[];
    foreach($grants as $g) {
        if (!is_array($g)||!is_int($g['mask']??null)||$g['mask']<1||$g['mask']>127)
            throw new InvalidArgumentException('Invalid resource grant mask.');
        $identity=cms_access_principal_identity($g);$key=json_encode($identity,JSON_THROW_ON_ERROR);
        if (isset($after[$key])) throw new InvalidArgumentException('Duplicate resource grant.');
        [$kind,$account,$site,$project,$role]=$identity;$after[$key]=$g['mask'];
        $new[$key]=[$workspace,$scope,$kind,$account===0?null:$account,$site===''?null:$site,$project===''?null:$project,$role===''?null:$role,$g['mask']];
    }
    $before=[];$ids=[];
    foreach(cms_query($db,'SELECT grant_id,principal,account_id,site_group_id,project_group_id,role_id,mask FROM core_workspace_grants WHERE workspace_id=? AND scope_id=?',[$workspace,$scope]) as $g) {
        $key=cms_access_principal_key(cms_access_workspace_grant_row($g));
        $before[$key]=(int)$g['mask'];$ids[$key]=(int)$g['grant_id'];
    }
    [$gone,$changed]=cms_access_relation_delta($before,$after);$remove=array_values(array_intersect_key($ids,$gone));
    foreach(array_chunk($remove,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        cms_query($db,"DELETE FROM core_workspace_grants WHERE workspace_id=? AND scope_id=? AND grant_id IN ($in)",[$workspace,$scope,...$batch]);
    }
    // Existing grants keep their identity. Update only known changed rows;
    // new grants are inserted once and constraints reject competing inserts.
    // Avoid SQLite's targetless ON CONFLICT DO UPDATE (PG requires a target).
    $updates=[];$inserts=[];
    foreach($changed as $key=>$mask) {
        if(array_key_exists($key,$ids)) $updates[]=[$ids[$key],$mask];
        else $inserts[]=$new[$key];
    }
    foreach(array_chunk($updates,399) as $batch) {
        $tuples=cms_database_values(count($batch),['int','int']);
        $q=cms_query($db,"UPDATE core_workspace_grants SET mask=updates.column2
            FROM (VALUES $tuples) AS updates WHERE core_workspace_grants.grant_id=updates.column1
            AND core_workspace_grants.workspace_id=? AND core_workspace_grants.scope_id=?",[...array_merge(...$batch),$workspace,$scope]);
        if($q->rowCount()!==count($batch)) throw new DomainException('Resource grants changed.');
    }
    cms_insert_batches($db,'INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,site_group_id,project_group_id,role_id,mask) VALUES',$inserts);
}
// The account lifecycle has already checked site ownership and confirmation.
// Return the exact affected resource scopes for its per-workspace audit.
function cms_access_workspace_account_revoke_inside(PDO $db,int $account): array {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    if ($account<1) throw new InvalidArgumentException('Invalid account identity.');
    $out=[];
    foreach(cms_query($db,'SELECT workspace_id,scope_id FROM core_workspace_grants WHERE account_id=? ORDER BY workspace_id,scope_id',[$account]) as $row)
        $out[$row['workspace_id']][]=$row['scope_id'];
    if ($out) cms_query($db,'DELETE FROM core_workspace_grants WHERE account_id=?',[$account]);
    return $out;
}
// One site role projection for effective permission checks and individual-mode
// snapshots. The role graph is not itself proof of a live eligible actor.
function cms_access_site_roles_sql(string $actor): string {
    if (!in_array($actor,['?','a.id'],true)) throw new LogicException('Invalid role actor expression.');
    return "SELECT role_id FROM core_account_roles WHERE account_id=$actor AND role_id<>'@public-features'
        UNION SELECT gr.role_id FROM (".cms_access_memberships_sql('site',$actor).") ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE gr.role_id<>'@public-features'";
}

// Canonical role-catalog writer for typed resource masks. The owning service
// must already have checked the policy revision, actor and allowed mask.
function cms_access_scoped_role_save_inside(PDO $db,string $kind,string|int $scope,string $role,string $title,int $mask): void {
    if (!$db->inTransaction()) throw new LogicException('Role transaction required.');
    if (!in_array($kind,['type','placement'],true)) throw new InvalidArgumentException('Invalid scope kind.');
    cms_access_relation_keys([$scope],[$kind==='type'?'string':'int']);
    if ($role===''||$mask<0||$mask>63||($role==='blocked'&&$mask!==0)||(in_array($role,['member','reader'],true)&&($mask&28)!==0))
        throw new InvalidArgumentException('Invalid scoped role.');
    cms_query($db,'INSERT INTO core_scoped_roles(scope_kind,scope_key,role_key,title,permissions) VALUES(?,?,?,?,?)
        ON CONFLICT(scope_kind,scope_key,role_key) DO UPDATE SET title=excluded.title,permissions=excluded.permissions',[$kind,(string)$scope,$role,$title,$mask]);
}
// Named permissions and assignments are two relation shapes, each with a
// single physical table. The read projections preserve domain semantics.
function cms_access_named_relation_delta_inside(PDO $db,string $kind,array $prefix,array $remove,array $insert): void {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    [$table,$columns,$fixed]=match($kind) {
        'site.role.permissions'=>['core_named_role_permissions',['role_id','permission'],['site','']],
        'project.role.permissions'=>['core_named_role_permissions',['role_id','permission'],['project',$prefix[0]]],
        'site.group.roles'=>['core_named_role_assignments',['principal_key','role_id'],['site','','group']],
        'site.account.roles'=>['core_named_role_assignments',['principal_key','role_id'],['site','','account']],
        'project.member.roles'=>['core_named_role_assignments',['principal_key','role_id'],['project',$prefix[0],'account']],
        default=>throw new LogicException('Unknown named relation.')
    };
    $fixedColumns=count($fixed)===2?['scope_kind','scope_key']:['scope_kind','scope_key','principal_kind'];
    $where=implode(' AND ',array_map(static fn(string $column)=>$column.'=?',$fixedColumns));
    $fields=implode(',',$columns);$allFields=implode(',',[...$fixedColumns,...$columns]);
    // Bind the constant scope once per statement, not once per row. Keep
    // the same bounded batch budget as the two-column domain relation.
    $limit=intdiv(800-count($fixed),2);
    $pairs=static fn(array $row): array=>array_map('strval',array_slice($row,-2));
    foreach(array_chunk(array_map($pairs,$remove),$limit) as $batch) {
        $tuples=cms_database_values(count($batch),['string','string']);
        cms_query($db,"DELETE FROM $table WHERE $where AND ($fields) IN (VALUES $tuples)",[...$fixed,...array_merge(...$batch)]);
    }
    $constants=implode(',',array_fill(0,count($fixed),'CAST(? AS TEXT)'));
    foreach(array_chunk(array_map($pairs,$insert),$limit) as $batch) {
        $tuples=cms_database_values(count($batch),['string','string']);
        cms_query($db,"INSERT INTO $table($allFields) SELECT $constants,pairs.column1,pairs.column2 FROM (VALUES $tuples) AS pairs",[...$fixed,...array_merge(...$batch)]);
    }
}
// Site and project roles use one physical named-permission catalog and CAS.
// This internal descriptor cannot be supplied by a request or a module.
function cms_access_named_role_storage(?string $project,string $role): array {
    $keys=$project===null?[$role]:[$project,$role];
    cms_access_relation_keys($keys,array_fill(0,count($keys),'string'));
    return [$project===null?'site':'project',$project??'',$keys,$project===null?'site.role.permissions':'project.role.permissions'];
}
function cms_access_named_role_save_inside(PDO $db,?string $project,string $role,string $title,int $revision,array $permissions): void {
    if (!$db->inTransaction()) throw new LogicException('Role transaction required.');
    if ($revision<0||$revision===PHP_INT_MAX) throw new InvalidArgumentException('Invalid role revision.');
    [$kind,$scope,$keys,$relation]=cms_access_named_role_storage($project,$role);
    if ($revision===0) {
        cms_query($db,'INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(?,?,?,?)',[$kind,$scope,$role,$title]);
    } else {
        if (cms_query($db,'UPDATE core_named_roles SET title=?,revision=revision+1 WHERE scope_kind=? AND scope_key=? AND role_id=? AND revision=?',[$title,$kind,$scope,$role,$revision])->rowCount()!==1)
            throw new DomainException('Role changed.');
    }
    cms_access_relation_replace_inside($db,$relation,$keys,$permissions);
}
function cms_access_named_role_delete_inside(PDO $db,?string $project,string $role,int $revision): void {
    if (!$db->inTransaction()) throw new LogicException('Role transaction required.');
    if ($revision<1) throw new DomainException('Role changed.');
    [$kind,$scope]=cms_access_named_role_storage($project,$role);
    if (cms_query($db,'DELETE FROM core_named_roles WHERE scope_kind=? AND scope_key=? AND role_id=? AND revision=?',[$kind,$scope,$role,$revision])->rowCount()!==1)
        throw new DomainException('Role changed.');
}
