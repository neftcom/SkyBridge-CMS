<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-groups.php';
require_once __DIR__.'/presentation-functions.php';
function cms_site_section_host_key(): string {
    $host=$GLOBALS['cms_host']??null;
    return $host&&!($host['primary']??false)?(string)$host['origin']:'';
}
// A route owns the address; explicit membership owns the placement identity.
// A normal projection is never promoted by its type, catalog or appearance.
function cms_site_section_instances_sql(?PDO $db=null): string {
    $type=cms_database_json_text_sql($db,'ib.config_json','type');
    return "core_site_instances ir JOIN core_page_blocks ib ON ib.id=ir.block_id
        JOIN core_content_types it ON it.type_key=$type
        JOIN core_content_access ia ON ia.type_key=it.type_key";
}
function cms_site_section_instance_match_sql(): string {
    return "ir.page_uid=s.page_uid AND ib.page_uid=ir.page_uid AND ib.module_id='@content'";
}
function cms_site_section_register_instance_inside(PDO $db,int $block): void {
    if (!$db->inTransaction()) throw new LogicException('Structure transaction required.');
    if (cms_query($db,'INSERT INTO core_site_instances(block_id,page_uid) SELECT id,page_uid FROM core_page_blocks WHERE id=?',[$block])->rowCount()!==1)
        throw new DomainException('Placement unavailable.');
}
// The normalized relation uses the existing block ID, not a copied type
// identity, to identify an instance. A caller may restrict it to one route.
function cms_site_section_instance_relation_sql(bool $singlePage=false,?PDO $db=null): string {
    $set=cms_database_json_text_sql($db,'ib.config_json','set');
    return "SELECT s.page_uid,s.preset,s.block_id AS primary_id,ib.id AS block_id,ib.revision,
        ib.config_json,ib.position,ib.enabled,it.type_key,it.enabled AS type_enabled,
        CASE WHEN ia.visibility='public' AND NOT (".cms_placement_access_read_predicate('ib.id')[0].") THEN 'assigned' ELSE ia.visibility END AS visibility,
        $set AS set_key
        FROM core_site_sections s CROSS JOIN ".cms_site_section_instances_sql($db).' WHERE '.cms_site_section_instance_match_sql().
        ($singlePage?' AND s.page_uid=?':'');
}
// All blocks are classified by the same relation as route access. Compute
// the shared public route flags once, not separately for each list row.
function cms_site_section_block_catalog_sql(bool $supplementary=false,?PDO $db=null): string {
    $relation=cms_site_section_instance_relation_sql(false,$db);
    $type=cms_database_json_text_sql($db,'b.config_json','type');
    return "WITH instances AS MATERIALIZED ($relation), route_flags AS (
        SELECT page_uid,max(CASE WHEN enabled=1 AND type_enabled=1 AND visibility='public' THEN 1 ELSE 0 END) AS route_public
        FROM instances GROUP BY page_uid)
        SELECT b.*,p.slug,p.title AS page_title,p.published,p.access,s.host_origin,s.route_path,
            i.preset AS instance_profile,i.primary_id,t.enabled AS type_enabled,CASE WHEN NOT (".cms_placement_access_read_predicate('b.id')[0].") THEN 'assigned' ELSE a.visibility END AS visibility,
            CASE WHEN s.page_uid IS NOT NULL THEN coalesce(f.route_public,0)
            ELSE CASE WHEN ".cms_content_page_active_sql('p',$db)." AND ".cms_content_page_scope_public_sql('p',$db)." THEN 1 ELSE 0 END END AS public_route
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        LEFT JOIN route_flags f ON f.page_uid=p.uid LEFT JOIN instances i ON i.block_id=b.id
        LEFT JOIN core_content_types t ON b.module_id='@content' AND t.type_key=$type
        LEFT JOIN core_content_access a ON a.type_key=t.type_key
        WHERE ".($supplementary?'i.block_id<>i.primary_id AND i.preset=?':'i.block_id IS NULL').'
        ORDER BY p.position,b.position,b.id';
}
function cms_site_section_has_instance_sql(bool $public=false,?PDO $db=null): string {
    return 'EXISTS(SELECT 1 FROM '.cms_site_section_instances_sql($db).' WHERE '.cms_site_section_instance_match_sql().
        ' AND ib.enabled=1 AND it.enabled=1'.($public?" AND ia.visibility='public' AND ".cms_placement_access_read_predicate('ib.id')[0]:'').')';
}
function cms_site_section_shared_route_sql(?PDO $db=null): string {
    return 'EXISTS(SELECT 1 FROM '.cms_site_section_instances_sql($db).' WHERE '.cms_site_section_instance_match_sql().' AND ib.id<>s.block_id)';
}
function cms_site_section_route(PDO $db,string $uid): ?array {
    return cms_query($db,'SELECT s.host_origin,s.route_path,p.slug,p.access,p.published,b.enabled,t.enabled AS type_enabled,s.type_key,a.visibility,'.cms_site_section_has_instance_sql(false,$db).' AS route_active,'.cms_site_section_has_instance_sql(true,$db).' AS route_public,'.cms_site_section_shared_route_sql($db).' AS shared_route FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id JOIN core_content_types t ON t.type_key=s.type_key JOIN core_content_access a ON a.type_key=s.type_key WHERE s.page_uid=?',[$uid])->fetch()?:null;
}
function cms_site_section_page_allowed(PDO $db,string $uid,?string $host=null): bool {
    return (bool)cms_query($db,'SELECT 1 FROM core_pages p WHERE p.uid=? AND '.cms_site_section_visible_sql(false,$db),
        [$uid,$host??cms_site_section_host_key()])->fetchColumn();
}
function cms_site_section_public_link(array $row,string $primary): ?string {
    if ((int)$row['access']!==1||!(int)$row['published']||!(int)($row['route_public']??((int)$row['enabled']&&(int)$row['type_enabled']&&$row['visibility']==='public'))) return null;
    return ($row['host_origin']??$primary).$row['route_path'];
}
// Trusted page alias only. Bind host as a value before executing the query.
function cms_content_page_active_sql(string $alias='p',?PDO $db=null): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id
        JOIN core_content_types t ON t.type_key=e.type_key WHERE cp.page_uid=$alias.uid AND (t.enabled=0 OR e.state<>'published' OR e.publish_at>".cms_database_epoch_sql($db)." OR NOT ".cms_content_group_gate_sql()."))";
}
// The same live scope predicate is used by route checks and by a bound
// placement selection. Anonymous policy keeps its indexed fast path.
function cms_content_page_scope_predicate(string $alias='p',?int $actor=null,?PDO $db=null): array {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    if ($actor===null) return [cms_content_page_scope_public_sql($alias,$db),[]];
    [$read,$args]=cms_content_access_read_predicate('e.type_key',$actor);
    [$local,$localArgs]=cms_placement_access_read_predicate('e.block_id',$actor);
    $sql="(WITH sources(type_key,kind,block_id) AS (
        SELECT it.type_key,1,ib.id FROM core_site_sections s CROSS JOIN ".cms_site_section_instances_sql($db)." WHERE s.page_uid=$alias.uid AND ".cms_site_section_instance_match_sql()."
            AND ib.enabled=1 AND it.enabled=1
        UNION ALL SELECT e.type_key,0,NULL FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id WHERE cp.page_uid=$alias.uid),
        readable(kind,allowed) AS (SELECT kind,(($read) AND (kind=0 OR ($local))) FROM sources e)
        SELECT NOT EXISTS(SELECT 1 FROM readable WHERE kind=0 AND NOT allowed)
            AND (NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=$alias.uid) OR EXISTS(SELECT 1 FROM readable WHERE kind=1 AND allowed)))";
    return [$sql,[...$args,...$localArgs]];
}
function cms_content_page_scope_allowed(PDO $db,string $uid,?int $actor=null,?string $host=null): bool {
    [$scope,$args]=cms_content_page_scope_predicate('p',$actor,$db);
    $sql="SELECT ($scope) FROM core_pages p WHERE p.uid=?";$bind=[...$args,$uid];
    if ($host!==null) {
        $sql.=" AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.page_uid=p.uid AND coalesce(s.host_origin,'')<>?) AND ".cms_content_page_active_sql('p',$db);
        $bind[]=$host;
    }
    return (bool)cms_query($db,$sql,$bind)->fetchColumn();
}
function cms_content_page_scope_public_sql(string $alias='p',?PDO $db=null): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=$alias.uid AND NOT ".cms_site_section_has_instance_sql(true,$db).")
        AND NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_content_entries e ON e.entry_id=cp.entry_id
        LEFT JOIN core_content_access a ON a.type_key=e.type_key WHERE cp.page_uid=$alias.uid AND (a.visibility IS NULL OR a.visibility<>'public'))";
}
function cms_site_section_visible_sql(bool $publicOnly=true,?PDO $db=null): string {
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=p.uid AND (NOT ".cms_site_section_has_instance_sql(false,$db)." OR coalesce(s.host_origin,'')<>?)) AND ".cms_content_page_active_sql('p',$db).($publicOnly?' AND '.cms_content_page_scope_public_sql('p',$db):'');
}
function cms_site_section_active_sql(string $alias='p',bool $publicOnly=true,?PDO $db=null): string {
    if (!in_array($alias,['p','v'],true)) throw new LogicException('Invalid page alias.');
    return "NOT EXISTS(SELECT 1 FROM core_site_sections s
        WHERE s.page_uid=$alias.uid AND NOT ".cms_site_section_has_instance_sql(false,$db).") AND ".cms_content_page_active_sql($alias,$db).($publicOnly?' AND '.cms_content_page_scope_public_sql($alias,$db):'');
}

// Exact public lookup; internal page keys must never become alternate public URLs.
function cms_site_section_resolve(PDO $db,string $path,?string $host=null): ?array {
    return cms_query($db,"SELECT p.slug,s.page_uid,s.route_path,s.host_origin FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        WHERE coalesce(s.host_origin,'')=? AND s.route_path=?",[$host??cms_site_section_host_key(),$path])->fetch()?:null;
}
// Home shows the public placements of this host, with labels in the requested language.
function cms_site_home_sections(PDO $db,string $homeUid): array {
    $rows=cms_query($db,"SELECT s.route_path,coalesce(nullif(l.title,''),p.name) AS label,
        coalesce(l.summary,p.description) AS description
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        LEFT JOIN core_content_translations l ON l.subject=p.uid AND l.locale=?
        WHERE p.published=1 AND p.access=1 AND ".cms_site_section_has_instance_sql(true,$db)."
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
        WHERE core_site_hosts.locale<>excluded.locale OR (excluded.home_uid IS NOT NULL AND core_site_hosts.home_uid IS DISTINCT FROM excluded.home_uid)',
        [$origin,$locale,$home]);
}
function cms_site_section_release_origin(PDO $db,string $origin,string $uid): void {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    cms_query($db,"UPDATE core_site_hosts SET home_uid=NULL,revision=revision+1 WHERE origin=? AND home_uid=?
        AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=? AND route_path='/' AND page_uid=?)",[$origin,$uid,$origin,$uid]);
    $q=cms_query($db,'DELETE FROM core_site_hosts WHERE origin=? AND home_uid IS NULL AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=?)',[$origin,$origin]);
    if ($q->rowCount()) {
        cms_session_revoke($db,'origin',[$origin]);
        require_once __DIR__.'/account-challenges.php';
        cms_account_challenge_revoke_inside($db,'origin',$origin);
    }
}

// The account dashboard lists only enabled, published placements to which
// this authenticated account has the scoped view grant. Anonymous public
// reading is deliberately a separate policy.
function cms_account_structure_catalog(PDO $db,int $actor,string $primary): array {
    $out=[];$now=time();$title=cms_database_json_text_sql($db,'ib.config_json','title');
    // Both scoped and site-wide grants are read in this single statement.
    $sql="WITH masks AS (".cms_content_access_query(null)."), local_masks AS (".cms_placement_access_query(null)."), restricted AS (".cms_access_allowed_sql().")
        SELECT s.page_uid,it.type_key,s.host_origin,s.route_path,
            CASE WHEN s.preset IN (".cms_presentation_sql_keys(cms_presentation_capability_keys('section_instances',true)).") THEN coalesce(nullif($title,''),p.title) ELSE p.title END AS title,p.access,(m.permissions & coalesce(l.permissions,63)) AS mask,
            ib.id AS instance_id,s.block_id AS primary_id
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        CROSS JOIN ".cms_site_section_instances_sql($db)." JOIN masks m ON m.type_key=it.type_key LEFT JOIN local_masks l ON l.block_id=ib.id
        WHERE p.published=1 AND p.access IN (1,2) AND ib.enabled=1 AND it.enabled=1
        AND ".cms_site_section_instance_match_sql()."
        AND (m.permissions & coalesce(l.permissions,63) & 32)<>0 AND (p.access=1 OR EXISTS(SELECT 1 FROM restricted)) ORDER BY p.position,p.uid,ib.position,ib.id";
    foreach(cms_query($db,$sql,[$actor,$now,$actor,$now,$actor,$now,'page.restricted']) as $r) {
        $out[]=['title'=>html_entity_decode(strip_tags($r['title']),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'url'=>($r['host_origin']??$primary).$r['route_path'].((int)$r['instance_id']===(int)$r['primary_id']?'':'#block-'.(int)$r['instance_id']),'mask'=>(int)$r['mask']];
    }
    return $out;
}
