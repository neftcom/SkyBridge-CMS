<?php
require_once __DIR__.'/access.php';
require_once __DIR__.'/material-value.php';

// Scoped rights are independent of site-wide roles. Public visibility is
// anonymous; restricted visibility additionally requires the view bit.
function cms_content_access_permissions(): array {
    return ['comment'=>1,'submit'=>2,'edit'=>4,'moderate'=>8,'settings'=>16,'view'=>32];
}
function cms_content_access_mask(array $permissions): int {
    $mask=0;$catalog=cms_content_access_permissions();
    foreach(cms_access_list($permissions,$catalog) as $p) $mask|=$catalog[$p];
    return $mask;
}
// Explicit personal role replaces group/default roles (including blocked).
// Otherwise group grants combine; a blocked group denies. With no group
// assignment use the structure's default registered-user role.
function cms_content_access_sql(string $typeExpr='?'): string {
    if (!in_array($typeExpr,['?','e.type_key','ca.type_key'],true)) throw new LogicException('Invalid scope expression.');
    return "WITH params(actor,now,type) AS (VALUES(?,?,$typeExpr)), eligible AS (
        SELECT a.id FROM core_accounts a WHERE a.id=(SELECT actor FROM params) AND a.email_checked=1 AND a.banned_until<=(SELECT now FROM params)
        AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)
    ), personal AS (
        SELECT r.permissions FROM core_content_account_roles ar JOIN core_content_roles r USING(type_key,role_key)
        WHERE ar.type_key=(SELECT type FROM params) AND ar.account_id IN (SELECT id FROM eligible)
    ), inherited AS (
        SELECT r.role_key,r.permissions FROM core_account_groups ag
        JOIN core_content_group_roles gr ON gr.group_id=ag.group_id
        JOIN core_content_roles r ON r.type_key=gr.type_key AND r.role_key=gr.role_key
        WHERE ag.account_id IN (SELECT id FROM eligible) AND gr.type_key=(SELECT type FROM params)
    )
    SELECT CASE WHEN NOT EXISTS(SELECT 1 FROM eligible) THEN 0
        WHEN EXISTS(SELECT 1 FROM core_account_individual WHERE account_id IN (SELECT id FROM eligible))
            THEN coalesce((SELECT permissions FROM core_account_individual_scopes WHERE account_id IN (SELECT id FROM eligible) AND type_key=(SELECT type FROM params)),0)
        WHEN EXISTS(SELECT 1 FROM personal) THEN (SELECT permissions FROM personal)
        WHEN EXISTS(SELECT 1 FROM inherited WHERE role_key='blocked') THEN 0
        WHEN EXISTS(SELECT 1 FROM inherited) THEN (SELECT
            max(permissions&1)|max(permissions&2)|max(permissions&4)|max(permissions&8)|max(permissions&16)|max(permissions&32) FROM inherited)
        ELSE coalesce((SELECT r.permissions FROM core_content_access c JOIN core_content_roles r
            ON r.type_key=c.type_key AND r.role_key=c.default_role WHERE c.type_key=(SELECT type FROM params) AND c.visibility<>'assigned'),0) END";
}
function cms_content_access_effective(PDO $db,int $actor,string $type): int {
    return (int)cms_query($db,cms_content_access_sql(),[$actor,time(),cms_material_field_key($type)])->fetchColumn();
}
function cms_content_access_allowed(PDO $db,int $actor,string $type,string $permission): bool {
    $bit=cms_content_access_permissions()[$permission]??0;
    $mask=cms_content_access_effective($db,$actor,$type);
    return $bit!==0&&($mask&32)!==0&&($mask&$bit)===$bit;
}
function cms_content_access_require(PDO $db,int $actor,string $type,string $permission): void {
    if (!cms_content_access_allowed($db,$actor,$type,$permission)) throw new DomainException('Access denied.');
}
function cms_content_access_user(?object $user,string $type,string $permission): bool {
    return ($user->authorized??false)&&is_int($user->id??null)&&cms_db_exists()&&cms_content_access_allowed(cms_db(),$user->id,$type,$permission);
}
function cms_content_access_type_for_block(PDO $db,array $block,?string $entryId=null): string {
    $config=$block['config']??json_decode($block['config_json']??'{}',true,32,JSON_THROW_ON_ERROR);
    $key=$config['type']??'';
    if ($entryId!==null) {
        $entry=cms_content_entry($db,$entryId);
        if (!$entry||($key!==''&&$key!==$entry['type_key'])) return '';
        return $entry['type_key'];
    }
    return is_string($key)?$key:'';
}
function cms_content_access_block(PDO $db,int $actor,array $block,string $permission,?string $entryId=null): bool {
    if ($block['module_id']!=='@content')
        return !str_starts_with($block['module_id'],'@')&&cms_access_allowed($db,$actor,cms_block_permission($block['module_id']));
    $type=cms_content_access_type_for_block($db,$block,$entryId);
    return $type!==''&&cms_content_access_allowed($db,$actor,$type,$permission);
}
function cms_content_access_visibility($value): string {
    if (!in_array($value,['public','registered','assigned'],true)) throw new InvalidArgumentException('Invalid structure visibility.');
    return $value;
}
function cms_content_access_actor(?object $user=null): ?int {
    return ($user->authorized??false)&&is_int($user->id??null)?$user->id:null;
}
// Public tools pass null deliberately. Authenticated read callers pass a
// server-validated actor; the SQL itself checks account status and grants.
function cms_content_access_read_predicate(string $expr,?int $actor=null): array {
    if ($expr!=='e.type_key') throw new LogicException('Invalid scope expression.');
    $sql="EXISTS(SELECT 1 FROM core_content_access ca WHERE ca.type_key=$expr AND (ca.visibility='public'";
    $args=[];
    if ($actor!==null) {
        $sql.=' OR (('.cms_content_access_sql('ca.type_key').')&32)<>0';
        $args=[$actor,time()];
    }
    return [$sql.'))',$args];
}
function cms_content_access_can_read(PDO $db,string $key,?int $actor=null): bool {
    $policy=cms_query($db,'SELECT visibility FROM core_content_access WHERE type_key=?',[cms_material_field_key($key)])->fetchColumn();
    return $policy==='public'||($policy!==false&&$actor!==null&&cms_content_access_allowed($db,$actor,$key,'view'));
}
// Media delivery runs before the normal User bootstrap. Revalidate the
// opaque cookie against the current registered HTTPS origin in its snapshot.
function cms_content_access_session_actor(PDO $db): ?int {
    require_once __DIR__.'/owner.php';
    if (!cms_login_public_accounts((object)cms_site_config($db))) return null;
    $token=$_COOKIE['__Host-cms_user']??null;$origin=$GLOBALS['cms_host']['origin']??null;
    if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($origin)||!str_starts_with($origin,'https://')) return null;
    $id=cms_query($db,'SELECT a.id FROM core_user_sessions s JOIN core_accounts a ON a.id=s.account_id
        WHERE s.token_hash=? AND s.origin=? AND s.expires_at>? AND a.email_checked=1 AND a.banned_until<=?
        AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)',[hash('sha256',$token),$origin,time(),time()])->fetchColumn();
    return $id===false?null:(int)$id;
}
function cms_content_access_label(array $role): string {
    $title=$role['title'];return str_starts_with($title,'scope_')?cms_t($title):$title;
}
