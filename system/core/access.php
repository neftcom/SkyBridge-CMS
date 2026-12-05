<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/access-relations.php';
require_once __DIR__.'/membership.php';
require_once __DIR__.'/access-principals.php';
function cms_access_initialize(PDO $db): void {
    if (!$db->inTransaction()) {cms_transaction($db,static fn(PDO $db)=>cms_access_initialize($db));return;}
    cms_access_named_role_save_inside($db,null,'member','Member',0,['page.restricted','files.private']);
    cms_group_record_create_inside($db,'site','members','Members');
    cms_access_relation_replace_inside($db,'site.group.roles',['members'],['member']);
}
function cms_permission_catalog(): array {
    $out=['page.restricted'=>'permission_restricted','files.private'=>'permission_files','files.upload'=>'permission_upload','project.create'=>'permission_project_create'];
    foreach(cms_module_discovery()['packages'] as $id=>$p) foreach($p['permissions']??[] as $name)
        $out['module.'.$id.'.'.$name]='module.'.$id.'.'.$name;
    return $out;
}
function cms_access_permission_label(string $key): string {
    $label=cms_permission_catalog()[$key]??$key;
    if ($label!==$key) return cms_t($label);
    if (preg_match('/^module\.(.+)\.([a-z][a-z0-9_-]*)$/D',$key,$m))
        return cms_mt($m[1],'title',$m[1]).' · '.cms_mt($m[1],'permission.'.$m[2],$m[2]==='interact'?cms_t('j0526'):$m[2]);
    return $key;
}
function cms_owner_id(PDO $db): ?int {
    $id=$db->query('SELECT account_id FROM core_site_owner WHERE singleton=1')->fetchColumn();
    return $id===false?null:(int)$id;
}
function cms_access_owner(PDO $db,int $id): bool {return cms_owner_id($db)===$id;}
// Shared live public principal predicate. SQL fragments are core-owned.
function cms_access_public_actor_predicate(string $clock): string {
    if (!in_array($clock,['?','x.now'],true)) throw new LogicException('Invalid principal clock.');
    return 'a.email_checked=1 AND a.banned_until<='.$clock.' AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)';
}
function cms_access_public_actor(PDO $db,int $id): bool {
    return cms_query($db,'SELECT 1 FROM core_accounts a WHERE a.id=? AND '.cms_access_public_actor_predicate('?'),[$id,time()])->fetchColumn()!==false;
}
function cms_access_current(PDO $db,int $id): bool {
    return cms_query($db,'SELECT 1 FROM core_accounts WHERE id=? AND email_checked=1 AND banned_until<=?',[$id,time()])->fetchColumn()!==false;
}
function cms_access_individual_enabled(PDO $db,int $id): bool {
    return cms_query($db,'SELECT 1 FROM core_account_individual WHERE account_id=?',[$id])->fetchColumn()!==false;
}
function cms_access_role_grants(PDO $db,int $id): array {
    $rows=cms_query($db,'SELECT DISTINCT p.permission FROM core_role_permissions p WHERE p.role_id IN ('.cms_access_site_roles_sql('?').')',[$id,$id])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_intersect($rows,array_keys(cms_permission_catalog())));
}
// A single statement checks the actor and the selected grant source. Do not
// split this decision across independently timed reads or cache permissions.
function cms_access_permission_predicate(): string {
    return "CASE WHEN EXISTS(SELECT 1 FROM core_account_individual i WHERE i.account_id=a.id)
            THEN EXISTS(SELECT 1 FROM core_account_individual_permissions ip WHERE ip.account_id=a.id AND ip.permission=x.permission)
            ELSE EXISTS(SELECT 1 FROM core_role_permissions p WHERE p.permission=x.permission
                AND p.role_id IN (".cms_access_site_roles_sql('a.id').")) END";
}
function cms_access_allowed_predicate(): string {
    return cms_access_public_actor_predicate('x.now').' AND '.cms_access_permission_predicate();
}
function cms_access_allowed_sql(bool $includeDenied=false): string {
    $projection=$includeDenied?'CASE WHEN '.cms_access_permission_predicate().' THEN 1 ELSE 0 END AS allowed':'1';
    $predicate=$includeDenied?cms_access_public_actor_predicate('x.now'):cms_access_allowed_predicate();
    return "WITH params(actor,now,permission) AS (VALUES(?,?,?))
        SELECT $projection FROM core_accounts a JOIN params x ON x.actor=a.id WHERE ".$predicate;
}
// Internal resource queries can join the live eligible account projection
// rather than authorizing in a separate statement. The permission catalog
// remains the authority even if a stale grant is present in the database.
function cms_access_resource_scope(string $permission,?int $actor=null): array {
    if (!isset(cms_permission_catalog()[$permission]))
        return ['WITH eligible(account_id) AS (SELECT NULL WHERE 0)',[]];
    $sql='WITH params(now,permission) AS (VALUES(?,?)), eligible(account_id) AS (
        SELECT a.id FROM core_accounts a CROSS JOIN params x WHERE '.cms_access_allowed_predicate();
    $args=[time(),$permission];
    if ($actor!==null) {$sql.=' AND a.id=?';$args[]=$actor;}
    return [$sql.')',$args];
}
// Eligibility and a site capability in the same live read. Invalid accounts
// differ from eligible accounts with no permission (e.g. public file access).
function cms_access_actor_permission(PDO $db,int $id,string $permission): array {
    if (!isset(cms_permission_catalog()[$permission])) return ['valid'=>cms_access_public_actor($db,$id),'allowed'=>false];
    $row=cms_query($db,cms_access_allowed_sql(true),[$id,time(),$permission])->fetch();
    return ['valid'=>$row!==false,'allowed'=>$row!==false&&(int)$row['allowed']===1];
}
// All named permissions in one live snapshot. No cache survives a write;
// unknown catalog entries cannot become effective even if present in SQL.
function cms_access_allowed_many(PDO $db,int $id,array $permissions): array {
    $catalog=cms_permission_catalog();$out=[];$known=[];
    foreach($permissions as $p) {
        if (!is_string($p)) throw new InvalidArgumentException('Invalid permission.');
        $out[$p]=false;if (isset($catalog[$p])) $known[$p]=$p;
    }
    if (!$known) return $out;
    $read=static function(PDO $db) use($id,$known,$out): array {
        $now=time();
        foreach(array_chunk(array_values($known),400) as $batch) {
            $values=implode(',',array_fill(0,count($batch),'(?)'));
            $sql="WITH actor(id,now) AS (VALUES(?,?)), wanted(permission) AS (VALUES $values),
                params(actor,now,permission) AS (SELECT id,now,permission FROM actor CROSS JOIN wanted)
                SELECT x.permission FROM core_accounts a JOIN params x ON x.actor=a.id WHERE ".cms_access_allowed_predicate();
            foreach(cms_query($db,$sql,[$id,$now,...$batch]) as $r) $out[$r['permission']]=true;
        }
        return $out;
    };
    return count($known)>400&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
}
// Administrative catalog of eligible accounts with every required grant.
// A missing/unknown permission cannot match anyone.
function cms_access_accounts_with(PDO $db,array $permissions): array {
    if (!$permissions) return [];
    $catalog=cms_permission_catalog();$keys=[];
    foreach($permissions as $p) {
        if (!is_string($p)||!isset($catalog[$p])) return [];
        $keys[$p]=$p;
    }
    $read=static function(PDO $db) use($keys): array {
        $out=null;$now=time();
        foreach(array_chunk(array_values($keys),400) as $batch) {
            $values=implode(',',array_fill(0,count($batch),'(?)'));
            $sql="WITH wanted(permission) AS (VALUES $values) SELECT a.id,a.login FROM core_accounts a WHERE ".cms_access_public_actor_predicate('?')."
                AND NOT EXISTS(SELECT 1 FROM wanted x WHERE NOT (".cms_access_permission_predicate().")) ORDER BY a.login,a.id";
            $rows=array_column(cms_query($db,$sql,[...$batch,$now])->fetchAll(),null,'id');
            $out=$out===null?$rows:array_intersect_key($out,$rows);
        }
        return array_values($out??[]);
    };
    return count($keys)>400&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
}
function cms_access_allowed(PDO $db,int $id,string $permission): bool {
    if (!isset(cms_permission_catalog()[$permission])) return false;
    return cms_query($db,cms_access_allowed_sql(),[$id,time(),$permission])->fetchColumn()!==false;
}
function cms_user_can(?object $user,string $permission): bool {
    return ($user->authorized??false)&&is_int($user->id??null)&&cms_db_exists()&&cms_access_allowed(cms_db(),$user->id,$permission);
}
function cms_access_quotas(PDO $db,array $accounts): array {
    $out=array_fill_keys($accounts,0);
    foreach(array_chunk(array_keys($out),400) as $ids) {
        $in=implode(',',array_fill(0,count($ids),'?'));
        foreach(cms_query($db,"SELECT ag.account_id,max(g.quota_bytes) AS quota FROM core_groups g JOIN core_account_groups ag ON ag.group_id=g.group_id WHERE ag.account_id IN ($in) GROUP BY ag.account_id",$ids) as $row)
            $out[(int)$row['account_id']]=(int)$row['quota'];
    }
    return $out;
}
function cms_access_quota(PDO $db,int $id): int {
    return cms_access_quotas($db,[$id])[$id];
}
function cms_access_key($value): string {
    if (!is_string($value)||!preg_match('/^[a-z][a-z0-9]*(?:[-_][a-z0-9]+)*$/D',$value)) throw new InvalidArgumentException('Invalid role/group ID.');
    return $value;
}
function cms_access_list($values,array $allowed): array {
    if (!is_array($values)||!array_is_list($values)) throw new InvalidArgumentException('Invalid selection.');
    foreach($values as $v) if (!is_string($v)||!isset($allowed[$v])) throw new InvalidArgumentException('Unknown permission, role or group.');
    return array_values(array_unique($values));
}
function cms_access_title($value): string {
    if (!is_string($value)||trim($value)===''||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value)) throw new InvalidArgumentException('Invalid title.');
    return trim($value);
}
function cms_access_number($value): int {
    return cms_input_integer($value,0,null,'Invalid number.');
}
