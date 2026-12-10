<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/access-relations.php';
require_once __DIR__.'/membership.php';
require_once __DIR__.'/access-principals.php';
require_once __DIR__.'/resource-access.php';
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
// A reserved policy row in the existing named-role store. Its identifier
// cannot be entered through the role editor or assigned to an account/group.
// Public eligibility comes from the manifest, not from installing it.
const CMS_PUBLIC_FEATURE_ROLE='@public-features';
function cms_public_feature_catalog(): array {
    $out=[];
    foreach(cms_module_discovery()['packages'] as $id=>$p) foreach($p['public_permissions']??[] as $name)
        $out['module.'.$id.'.'.$name]=true;
    return $out;
}
function cms_public_feature_policy(PDO $db): array {
    $role=cms_query($db,"SELECT revision FROM core_named_roles WHERE scope_kind='site' AND scope_key='' AND role_id=?",
        [CMS_PUBLIC_FEATURE_ROLE])->fetchColumn();
    $permissions=$role===false?[]:array_values(array_intersect(
        cms_access_relation_values($db,'site.role.permissions',[CMS_PUBLIC_FEATURE_ROLE]),array_keys(cms_public_feature_catalog())));
    return ['revision'=>$role===false?0:(int)$role,'permissions'=>$permissions];
}
// This opt-in resolver is for public/registered feature presentation and
// calculation consumers. It does not widen any account-only module API,
// administrative action, private resource, or other existing ACL.
function cms_access_features(PDO $db,?int $actor,array $permissions): array {
    $read=static function(PDO $db) use($actor,$permissions): array {
        $catalog=cms_permission_catalog();$out=[];$known=[];
        foreach($permissions as $p){
            if(!is_string($p))throw new InvalidArgumentException('Invalid permission.');
            $out[$p]=false;if(isset($catalog[$p]))$known[]=$p;
        }
        if(!$known||($actor!==null&&!cms_access_public_actor($db,$actor)))return $out;
        $public=array_fill_keys(cms_public_feature_policy($db)['permissions'],true);
        $grants=$actor===null?[]:cms_access_allowed_many($db,$actor,$known);
        foreach($known as $p)$out[$p]=isset($public[$p])||($grants[$p]??false);
        return $out;
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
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
            $values=cms_database_values(count($batch),['string']);
            $sql="WITH actor(id,now) AS (VALUES(CAST(? AS BIGINT),CAST(? AS BIGINT))), wanted(permission) AS (VALUES $values),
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
            $values=cms_database_values(count($batch),['string']);
            $sql="WITH wanted(permission) AS (VALUES $values) SELECT a.id,a.login FROM core_accounts a WHERE ".cms_access_public_actor_predicate('?')."
                AND NOT EXISTS(SELECT 1 FROM wanted x WHERE NOT (".cms_access_permission_predicate().")) ORDER BY a.login,a.id";
            $rows=array_column(cms_query($db,$sql,[...$batch,$now])->fetchAll(),null,'id');
            $out=$out===null?$rows:array_intersect_key($out,$rows);
        }
        return array_values($out??[]);
    };
    return count($keys)>400&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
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
