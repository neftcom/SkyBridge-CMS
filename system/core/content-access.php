<?php
require_once __DIR__.'/account-session.php';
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
function cms_content_access_query(?string $typeExpr='?'): string {return cms_scoped_access_query('type',$typeExpr);}
// Absence of a local policy is identity for intersection. Explicit local
// masks only narrow the type grant; they cannot grant rights to an ineligible
// account or bypass the type's individual-mode restrictions.
function cms_placement_access_query(?string $expr='?'): string {return cms_scoped_access_query('placement',$expr);}
function cms_placement_access_read_predicate(string $expr,?int $actor=null): array {
    if (!in_array($expr,['place.id','ib.id','b.id','e.block_id'],true)) throw new LogicException('Invalid placement expression.');
    $sql="NOT EXISTS(SELECT 1 FROM core_placement_access pa WHERE pa.block_id=$expr AND pa.mode='local' AND pa.visibility<>'public')";
    if ($actor===null) return [$sql,[]];
    return ["($sql OR ((".cms_placement_access_query($expr).")&32)<>0)",[$actor,time()]];
}
function cms_placement_access_mask_sql(string $expr): string {
    if (!in_array($expr,['place.id','ib.id','b.id','e.block_id'],true)) throw new LogicException('Invalid placement expression.');
    return "CASE WHEN NOT EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=$expr AND mode='local') THEN 63 ELSE (".cms_placement_access_query($expr).") END";
}
function cms_content_access_sql(string $typeExpr='?'): string {return cms_content_access_query($typeExpr);}
// Operation-local result, never an authorization cache for a subsequent write.
function cms_content_access_effective_all(PDO $db,int $actor): array {
    $out=[];
    foreach(cms_query($db,cms_content_access_query(null),[$actor,time()]) as $row) $out[$row['type_key']]=(int)$row['permissions'];
    return $out;
}
function cms_content_access_effective(PDO $db,int $actor,string $type): int {
    return (int)cms_query($db,cms_content_access_sql(),[$actor,time(),cms_material_field_key($type)])->fetchColumn();
}
function cms_content_access_allowed(PDO $db,int $actor,string $type,string $permission): bool {
    $bit=cms_content_access_permissions()[$permission]??0;
    if (!$bit) return false;
    $mask=cms_content_access_effective($db,$actor,$type);
    return ($mask&32)!==0&&($mask&$bit)===$bit;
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
        $type=cms_query($db,'SELECT type_key FROM core_content_entries WHERE entry_id=? AND thread_id IS NULL',[cms_content_id($entryId)])->fetchColumn();
        return is_string($type)&&($key===''||$key===$type)?$type:'';
    }
    return is_string($key)?$key:'';
}
function cms_content_placement_mask(PDO $db,int $actor,array $block,?string $entryId=null): int {
    require_once __DIR__.'/content-query.php';
    try {$selection=cms_content_placed_selection($block);}
    catch(InvalidArgumentException $e) {return 0;}
    return cms_content_selection_mask($db,$actor,$selection,$entryId);
}
function cms_content_selection_require(PDO $db,int $actor,array $selection,string $permission,?string $entryId=null): void {
    $bit=cms_content_access_permissions()[$permission]??0;
    $mask=cms_content_selection_mask($db,$actor,$selection,$entryId);
    if (!$bit||($mask&32)===0||($mask&$bit)!==$bit) throw new DomainException('Access denied.');
}
function cms_content_access_block(PDO $db,int $actor,array $block,string $permission,?string $entryId=null): bool {
    if ($block['module_id']!=='@content')
        return !str_starts_with($block['module_id'],'@')&&cms_access_allowed($db,$actor,cms_block_permission($block['module_id']));
    $bit=cms_content_access_permissions()[$permission]??0;
    if (!$bit) return false;
    $mask=cms_content_placement_mask($db,$actor,$block,$entryId);
    return ($mask&32)!==0&&($mask&$bit)===$bit;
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
    $key=cms_material_field_key($key);
    if ($actor===null) return cms_query($db,"SELECT 1 FROM core_content_access WHERE type_key=? AND visibility='public'",[$key])->fetchColumn()!==false;
    // Visibility and scoped grant are evaluated from the same statement.
    $sql="SELECT 1 FROM core_content_access ca WHERE ca.type_key=? AND (ca.visibility='public' OR ((".cms_content_access_sql('ca.type_key').")&32)<>0)";
    return cms_query($db,$sql,[$key,$actor,time()])->fetchColumn()!==false;
}
// Media delivery runs before the normal User bootstrap. Revalidate the
// opaque cookie against the current registered HTTPS origin in its snapshot.
function cms_content_access_label(array $role): string {
    $title=$role['title'];return str_starts_with($title,'scope_')?cms_t($title):$title;
}
