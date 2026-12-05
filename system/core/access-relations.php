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
function cms_access_relation_replace_inside(PDO $db,string $kind,array $keys,array $values): void {
    if (!$db->inTransaction()) throw new LogicException('Access relation transaction required.');
    [$table,$columns,$where,$value,$single]=cms_access_relation_definition($kind,$keys);
    if (!array_is_list($values)||($single&&count($values)>1))
        throw new InvalidArgumentException('Invalid access relation cardinality.');
    foreach($values as $v) if (!is_string($v)||$v==='') throw new InvalidArgumentException('Invalid access relation value.');
    if (count(array_unique($values,SORT_STRING))!==count($values))
        throw new InvalidArgumentException('Duplicate access relation value.');
    cms_query($db,"DELETE FROM $table WHERE $where",$keys);
    $fields=implode(',',[...$columns,$value]);
    cms_insert_batches($db,"INSERT INTO $table($fields) VALUES",
        array_map(static fn(string $v)=>[...$keys,$v],$values));
}
// One site role projection for effective permission checks and individual-mode
// snapshots. The role graph is not itself proof of a live eligible actor.
function cms_access_site_roles_sql(string $actor): string {
    if (!in_array($actor,['?','a.id'],true)) throw new LogicException('Invalid role actor expression.');
    return "SELECT role_id FROM core_account_roles WHERE account_id=$actor
        UNION SELECT gr.role_id FROM (".cms_access_memberships_sql('site',$actor).") ag JOIN core_group_roles gr ON gr.group_id=ag.group_id";
}
