<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-groups.php';
function cms_site_section_host_key(): string {
    $host=$GLOBALS['cms_host']??null;
    return $host&&!($host['primary']??false)?(string)$host['origin']:'';
}
// The page owns the address; each independently configured forum owns its
// data, enabled flag and ACL. Never count unrelated widgets or duplicated
// placements of the primary catalog as independent forum instances.
function cms_site_section_instances_sql(): string {
    return "core_page_blocks ib JOIN core_content_types it ON it.type_key=json_extract(ib.config_json,'$.type')
        JOIN core_content_access ia ON ia.type_key=it.type_key";
}
function cms_site_section_instance_match_sql(): string {
    return "ib.page_uid=s.page_uid AND ib.module_id='@content' AND
        (ib.id=s.block_id OR (s.preset='forum' AND ib.id<>s.block_id
        AND json_extract(ib.config_json,'$.view')='forum'
        AND it.type_key<>s.type_key AND json_extract(ib.config_json,'$.set')<>s.set_key
        AND EXISTS(SELECT 1 FROM core_content_sets g WHERE g.set_key=json_extract(ib.config_json,'$.set') AND g.kind='catalog')
        AND NOT EXISTS(SELECT 1 FROM core_site_sections other WHERE other.type_key=it.type_key OR other.set_key=json_extract(ib.config_json,'$.set'))))";
}
function cms_site_section_has_instance_sql(bool $public=false): string {
    return 'EXISTS(SELECT 1 FROM '.cms_site_section_instances_sql().' WHERE '.cms_site_section_instance_match_sql().
        ' AND ib.enabled=1 AND it.enabled=1'.($public?" AND ia.visibility='public'":'').')';
}
function cms_site_section_shared_forum_sql(): string {
    return 'EXISTS(SELECT 1 FROM '.cms_site_section_instances_sql().' WHERE '.cms_site_section_instance_match_sql().' AND ib.id<>s.block_id)';
}
function cms_site_section_shared_forum(PDO $db,string $uid): bool {
    return (bool)cms_query($db,'SELECT '.cms_site_section_shared_forum_sql().' FROM core_site_sections s WHERE s.page_uid=?',[$uid])->fetchColumn();
}
function cms_site_section_route(PDO $db,string $uid): ?array {
    return cms_query($db,'SELECT s.host_origin,s.route_path,p.slug,p.access,p.published,b.enabled,t.enabled AS type_enabled,s.type_key,a.visibility,'.cms_site_section_has_instance_sql().' AS route_active,'.cms_site_section_has_instance_sql(true).' AS route_public,'.cms_site_section_shared_forum_sql().' AS shared_forum FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id JOIN core_content_types t ON t.type_key=s.type_key JOIN core_content_access a ON a.type_key=s.type_key WHERE s.page_uid=?',[$uid])->fetch()?:null;
}
function cms_site_section_page_allowed(PDO $db,string $uid,?string $host=null): bool {
    if (cms_query($db,"SELECT 1 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id
        JOIN core_content_types t ON t.type_key=e.type_key WHERE cp.page_uid=? AND (t.enabled=0 OR e.state<>'published' OR e.publish_at>? OR NOT ".cms_content_group_gate_sql().")",[$uid,time()])->fetchColumn()!==false)
        return false;
    $row=cms_site_section_route($db,$uid);
    return !$row||((int)$row['route_active']===1&&($row['host_origin']??'')===($host??cms_site_section_host_key()));
}
function cms_site_section_public_link(array $row,string $primary): ?string {
    if ((int)$row['access']!==1||!(int)$row['published']||!(int)($row['route_public']??((int)$row['enabled']&&(int)$row['type_enabled']&&$row['visibility']==='public'))) return null;
    return ($row['host_origin']??$primary).$row['route_path'];
}
// Trusted page alias only. Bind host as a value before executing the query.
function cms_content_page_active_sql(string $alias='p'): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id
        JOIN core_content_types t ON t.type_key=e.type_key WHERE cp.page_uid=$alias.uid AND (t.enabled=0 OR e.state<>'published' OR e.publish_at>unixepoch() OR NOT ".cms_content_group_gate_sql()."))";
}
// This checks both a managed section landing page and a typed page.
function cms_content_page_scope_allowed(PDO $db,string $uid,?int $actor=null): bool {
    [$read,$args]=cms_content_access_read_predicate('e.type_key',$actor);
    $sql='WITH sources(type_key,kind) AS (
        SELECT it.type_key,1 FROM core_site_sections s CROSS JOIN '.cms_site_section_instances_sql().' WHERE s.page_uid=? AND '.cms_site_section_instance_match_sql().'
            AND ib.enabled=1 AND it.enabled=1
        UNION ALL SELECT e.type_key,0 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id WHERE cp.page_uid=?),
        readable(kind,allowed) AS (SELECT kind,('.$read.') FROM sources e)
        SELECT NOT EXISTS(SELECT 1 FROM readable WHERE kind=0 AND NOT allowed)
            AND (NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=?) OR EXISTS(SELECT 1 FROM readable WHERE kind=1 AND allowed))';
    return (bool)cms_query($db,$sql,[$uid,$uid,...$args,$uid])->fetchColumn();
}
function cms_content_page_scope_public_sql(string $alias='p'): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=$alias.uid AND NOT ".cms_site_section_has_instance_sql(true).")
        AND NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id
        LEFT JOIN core_content_access a ON a.type_key=e.type_key WHERE cp.page_uid=$alias.uid AND a.visibility IS NOT 'public')";
}
function cms_site_section_visible_sql(bool $publicOnly=true): string {
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=p.uid AND (NOT ".cms_site_section_has_instance_sql()." OR coalesce(s.host_origin,'')<>?)) AND ".cms_content_page_active_sql().($publicOnly?' AND '.cms_content_page_scope_public_sql():'');
}
function cms_site_section_active_sql(string $alias='p',bool $publicOnly=true): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=$alias.uid AND NOT ".cms_site_section_has_instance_sql().") AND ".cms_content_page_active_sql($alias).($publicOnly?' AND '.cms_content_page_scope_public_sql($alias):'');
}

// Exact public lookup; internal page keys must never become alternate public URLs.
function cms_site_section_resolve(PDO $db,string $path,?string $host=null): ?array {
    return cms_query($db,"SELECT p.slug,s.page_uid,s.route_path,s.host_origin FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        WHERE coalesce(s.host_origin,'')=? AND s.route_path=?",[$host??cms_site_section_host_key(),$path])->fetch()?:null;
}
// Home shows the public placements of this host, with labels in the requested language.
function cms_site_home_sections(PDO $db,string $homeUid): array {
    $rows=cms_query($db,"SELECT s.route_path,coalesce(nullif(l.title,''),p.name) AS label,
        coalesce(l.description,p.description) AS description
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        LEFT JOIN core_page_translations l ON l.page_uid=p.uid AND l.locale=?
        WHERE p.published=1 AND p.access=1 AND ".cms_site_section_has_instance_sql(true)."
        AND coalesce(s.host_origin,'')=? AND s.page_uid<>? ORDER BY p.position,p.uid",
        [cms_content_locale(),cms_site_section_host_key(),$homeUid]);
    $out=[];
    foreach ($rows as $row) $out[]=['href'=>cms_local_path($row['route_path']),
        'label'=>html_entity_decode($row['label'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
        'description'=>html_entity_decode($row['description'],ENT_QUOTES|ENT_HTML5,'UTF-8')];
    return $out;
}
function cms_site_section_register_origin(PDO $db,string $origin,string $path,string $uid,string $locale,bool $updateLocale=false): void {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    $home=$path==='/'?$uid:null;
    $row=cms_query($db,'SELECT home_uid,locale FROM core_site_hosts WHERE origin=?',[$origin])->fetch();
    if ($row&&!$updateLocale) $locale=$row['locale'];
    if ($home!==null&&$row&&$row['home_uid']!==null&&$row['home_uid']!==$uid)
        throw new DomainException('Host root already assigned.');
    cms_query($db,'INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)
        ON CONFLICT(origin) DO UPDATE SET locale=excluded.locale,home_uid=coalesce(excluded.home_uid,core_site_hosts.home_uid),revision=core_site_hosts.revision+1
        WHERE core_site_hosts.locale<>excluded.locale OR (excluded.home_uid IS NOT NULL AND core_site_hosts.home_uid IS NOT excluded.home_uid)',
        [$origin,$locale,$home]);
}
function cms_site_section_release_origin(PDO $db,string $origin,string $uid): void {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    cms_query($db,"UPDATE core_site_hosts SET home_uid=NULL,revision=revision+1 WHERE origin=? AND home_uid=?
        AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=? AND route_path='/' AND page_uid=?)",[$origin,$uid,$origin,$uid]);
    $q=cms_query($db,'DELETE FROM core_site_hosts WHERE origin=? AND home_uid IS NULL AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=?)',[$origin,$origin]);
    if ($q->rowCount()) {
        cms_query($db,'DELETE FROM core_user_sessions WHERE origin=?',[$origin]);
        cms_query($db,'DELETE FROM core_account_challenges WHERE origin=?',[$origin]);
    }
}

// The account dashboard lists only enabled, published placements to which
// this authenticated account has the scoped view grant. Anonymous public
// reading is deliberately a separate policy.
function cms_account_structure_catalog(PDO $db,int $actor,string $primary): array {
    $out=[];$now=time();
    // Both scoped and site-wide grants are read in this single statement.
    $sql="WITH masks AS (".cms_content_access_query(null)."), restricted AS (".cms_access_allowed_sql().")
        SELECT s.page_uid,it.type_key,s.host_origin,s.route_path,
            CASE WHEN s.preset='forum' THEN coalesce(nullif(json_extract(ib.config_json,'$.title'),''),p.title) ELSE p.title END AS title,p.access,m.permissions AS mask,
            ib.id AS instance_id,s.block_id AS primary_id
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        CROSS JOIN ".cms_site_section_instances_sql()." JOIN masks m ON m.type_key=it.type_key
        WHERE p.published=1 AND p.access IN (1,2) AND ib.enabled=1 AND it.enabled=1
        AND ".cms_site_section_instance_match_sql()."
        AND (m.permissions&32)<>0 AND (p.access=1 OR EXISTS(SELECT 1 FROM restricted)) ORDER BY p.position,p.uid,ib.position,ib.id";
    foreach(cms_query($db,$sql,[$actor,$now,$actor,$now,'page.restricted']) as $r) {
        $out[]=['title'=>html_entity_decode(strip_tags($r['title']),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'url'=>($r['host_origin']??$primary).$r['route_path'].((int)$r['instance_id']===(int)$r['primary_id']?'':'#block-'.(int)$r['instance_id']),'mask'=>(int)$r['mask']];
    }
    return $out;
}
