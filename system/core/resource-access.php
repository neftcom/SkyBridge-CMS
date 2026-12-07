<?php
// The single effective resource-policy resolver. SQL projections are
// selected by trusted callers, never by HTTP/module-supplied SQL. A live
// actor can have different rights in each typed context. In particular,
// a project ceiling is not a site grant, and chat membership is not
// a principal for content or file sharing. No effective result is cached.

function cms_access_live_actor_cte(string $columns='id'): string {
    if (!in_array($columns,['id','account_id'],true)) throw new LogicException('Invalid actor projection.');
    return 'eligible('.$columns.') AS (SELECT a.id FROM core_accounts a JOIN params x ON x.actor=a.id WHERE '.cms_access_public_actor_predicate('x.now').')';
}
// Shared live public principal predicate. SQL fragments are core-owned.
function cms_access_public_actor_predicate(string $clock): string {
    if (!in_array($clock,['?','x.now'],true)) throw new LogicException('Invalid principal clock.');
    return 'a.email_checked=1 AND a.banned_until<='.$clock.' AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)';
}
function cms_access_public_actor(PDO $db,int $id): bool {
    return cms_query($db,'SELECT 1 FROM core_accounts a WHERE a.id=? AND '.cms_access_public_actor_predicate('?'),[$id,time()])->fetchColumn()!==false;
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
    return "WITH params(actor,now,permission) AS (VALUES(CAST(? AS BIGINT),CAST(? AS BIGINT),CAST(? AS TEXT)))
        SELECT $projection FROM core_accounts a JOIN params x ON x.actor=a.id WHERE ".$predicate;
}
// Internal resource queries can join the live eligible account projection
// rather than authorizing in a separate statement. The permission catalog
// remains the authority even if a stale grant is present in the database.
function cms_access_resource_scope(string $permission,?int $actor=null): array {
    if (!isset(cms_permission_catalog()[$permission]))
        return ['WITH eligible(account_id) AS (SELECT CAST(NULL AS BIGINT) WHERE 1=0)',[]];
    $sql='WITH params(now,permission) AS (VALUES(CAST(? AS BIGINT),CAST(? AS TEXT))), eligible(account_id) AS (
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
function cms_access_allowed(PDO $db,int $id,string $permission): bool {
    if (!isset(cms_permission_catalog()[$permission])) return false;
    return cms_query($db,cms_access_allowed_sql(),[$id,time(),$permission])->fetchColumn()!==false;
}
// Explicit personal role replaces group/default roles (including blocked).
// Otherwise group grants combine; a blocked group denies. With no group
// assignment use the structure's default registered-user role.
// Both scalar/correlated and set-wide reads share the same precedence and
// eligibility rules. The only selectable scope expressions are core-owned.
function cms_scoped_access_storage(string $kind): array {
    return match($kind) {'type'=>['core_content','type_key'],'placement'=>['core_placement','block_id'],default=>throw new LogicException('Invalid access scope.')};
}
function cms_scoped_access_query(string $kind,?string $expr): string {
    // Table names and SQL expressions are chosen only by core callers.
    $local=$kind==='placement';[$prefix,$key]=cms_scoped_access_storage($kind);
    $allowed=$local?['?','place.id','ib.id','b.id','e.block_id']:['?','e.type_key','ca.type_key','target.type_key'];
    if ($expr!==null&&!in_array($expr,$allowed,true)) throw new LogicException('Invalid scope expression.');
    $scopeExpr=$expr==='?'?($local?'CAST(? AS BIGINT)':'CAST(? AS TEXT)'):$expr;
    $scopes=$expr===null?"SELECT $key FROM {$prefix}_access".($local?" WHERE mode='local'":''):"VALUES($scopeExpr)";
    $columns=$expr===null?"scope.$key,":'';
    $individual=$local?'':"WHEN EXISTS(SELECT 1 FROM core_account_individual WHERE account_id IN (SELECT id FROM eligible))
            THEN coalesce((SELECT permissions FROM core_account_individual_scopes WHERE account_id IN (SELECT id FROM eligible) AND type_key=scope.type_key),0)";
    return "WITH params(actor,now) AS (VALUES(CAST(? AS BIGINT),CAST(? AS BIGINT))), scopes($key) AS ($scopes), ".cms_access_live_actor_cte().", personal AS (
        SELECT ar.$key,r.permissions FROM {$prefix}_account_roles ar JOIN {$prefix}_roles r USING($key,role_key)
        JOIN scopes sc ON sc.$key=ar.$key WHERE ar.account_id IN (SELECT id FROM eligible)
    ), inherited AS (
        SELECT gr.$key,max(CASE WHEN r.role_key='blocked' THEN 1 ELSE 0 END) AS blocked,
            max(r.permissions&1)|max(r.permissions&2)|max(r.permissions&4)|max(r.permissions&8)|max(r.permissions&16)|max(r.permissions&32) AS permissions
        FROM (".cms_access_memberships_sql('site','(SELECT id FROM eligible)').") ag JOIN {$prefix}_group_roles gr ON gr.group_id=ag.group_id
        JOIN {$prefix}_roles r ON r.$key=gr.$key AND r.role_key=gr.role_key
        JOIN scopes sc ON sc.$key=gr.$key GROUP BY gr.$key
    )
    SELECT $columns CASE WHEN NOT EXISTS(SELECT 1 FROM eligible) THEN 0
        $individual
        WHEN personal.permissions IS NOT NULL THEN personal.permissions
        WHEN inherited.blocked=1 THEN 0
        WHEN inherited.permissions IS NOT NULL THEN inherited.permissions
        ELSE coalesce((SELECT r.permissions FROM {$prefix}_access c JOIN {$prefix}_roles r
            ON r.$key=c.$key AND r.role_key=c.default_role WHERE c.$key=scope.$key AND c.visibility<>'assigned'),0) END AS permissions
        FROM scopes scope LEFT JOIN personal ON personal.$key=scope.$key
        LEFT JOIN inherited ON inherited.$key=scope.$key".($expr===null?" ORDER BY scope.$key":'');
}
function cms_content_selection_mask(PDO $db,int $actor,array $selection,?string $entryId=null): int {
    require_once __DIR__.'/content-query.php';
    $type=$selection['type']??'';
    if (!is_string($type)) return 0;
    $place=cms_content_selection_placement($selection);
    [$gate,$gateArgs]=$place===null?['1=1',[]]:$place->predicate($actor,$db);
    $local=$place===null?'SELECT 63':'SELECT ('.cms_placement_access_mask_sql('b.id').') FROM core_page_blocks b WHERE b.id=?';
    $localArgs=$place===null?[]:[$actor,time(),$place->id()];
    if ($entryId===null) {
        if ($type==='') return 0;
        return (int)cms_query($db,'SELECT ('.cms_content_access_sql().') & ('.$local.') WHERE '.$gate,
            [$actor,time(),cms_material_field_key($type),...$localArgs,...$gateArgs])->fetchColumn();
    }
    // Resolve the target and current type/placement policy together. The
    // action still uses the shared content predicate to verify membership,
    // conditions, publication and the actual selection of this placement.
    $sql="SELECT (".cms_content_access_query('target.type_key').") & (".$local.") FROM core_content_entries target
        WHERE target.entry_id=? AND target.thread_id IS NULL AND (?='' OR target.type_key=?) AND ".$gate;
    return (int)cms_query($db,$sql,[$actor,time(),...$localArgs,cms_content_id($entryId),$type,$type,...$gateArgs])->fetchColumn();
}
// All contexts belong to one actor in the same live transaction. A candidate
// namespace is never an authorization; apply exactly the scalar policy.
function cms_workspace_masks_many(PDO $db,array $contexts,?string $scope=null): array {
    if (!$db->inTransaction()) throw new LogicException('Workspace snapshot required.');
    if (!$contexts) return [];
    $first=reset($contexts);$actor=$first['actor'];$valid=$first['valid'];$private=$first['private'];
    $out=[];$ceilings=null;$bits=[];
    foreach($contexts as $id=>$ctx) {
        if ($ctx['workspace_id']!==$id||$ctx['actor']!==$actor||$ctx['valid']!==$valid||$ctx['private']!==$private)
            throw new LogicException('Mixed workspace actor contexts.');
        $out[$id]=[];
    }
    foreach(array_chunk(array_keys($contexts),400) as $ids) {
        $args=$ids;$where='workspace_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
        if ($scope!==null) {$where.=' AND scope_id=?';$args[]=cms_file_id128($scope);}
        $public=[];
        foreach(cms_query($db,'SELECT workspace_id,scope_id,public_mask,registered_mask FROM core_workspace_policies WHERE '.$where,$args) as $p) {
            $w=$p['workspace_id'];$id=$p['scope_id'];
            $public[$w][$id]=$actor===null||$valid?(int)$p['public_mask']:0;
            $out[$w][$id]=$private?((int)$p['registered_mask']|($contexts[$w]['owner']?CMS_WS_ALL:0)):0;
        }
        if ($private) {
            $sql='SELECT workspace_id,scope_id,project_group_id,mask FROM core_workspace_grants a WHERE '.$where.' AND '.cms_access_principal_match_sql();
            foreach(cms_query($db,$sql,[...$args,$actor,$actor,$actor]) as $grant) {
                $mask=(int)$grant['mask'];
                if ($grant['project_group_id']!==null) {
                    $g=$grant['project_group_id'];
                    $ceilings??=cms_access_project_grant_map($db,$actor);
                    $bits[$g]??=cms_workspace_bits($ceilings[$g]??[]);
                    $mask&=$bits[$g];
                }
                $out[$grant['workspace_id']][$grant['scope_id']]|=$mask;
            }
        }
        // Public access is independent; group ceilings narrow only their grants.
        foreach($public as $w=>$scopes) foreach($scopes as $id=>$mask) $out[$w][$id]|=$mask;
    }
    return $out;
}

// Resolve the active file namespace and its actor in one live statement.
// Invalid authenticated users do not become anonymous.
function cms_resource_workspace_subject(PDO $db,string $workspace,?int $actor): ?array {
    if (!$db->inTransaction()) throw new LogicException('File snapshot required.');
    $known=isset(cms_permission_catalog()['files.private']);
    $sql="WITH params(actor,now,permission) AS (VALUES(CAST(? AS BIGINT),CAST(? AS BIGINT),CAST(? AS TEXT))), eligible AS (
        SELECT a.id,CASE WHEN ".cms_access_permission_predicate()." THEN 1 ELSE 0 END AS allowed
        FROM core_accounts a JOIN params x ON x.actor=a.id WHERE ".cms_access_public_actor_predicate('x.now')."
    ) SELECT w.workspace_id,w.owner_account_id,w.revision,
        CASE WHEN e.id IS NOT NULL THEN 1 ELSE 0 END AS actor_valid,coalesce(e.allowed,0) AS actor_allowed
        FROM core_workspaces w LEFT JOIN eligible e ON 1=1
        WHERE w.workspace_id=? AND w.state='active'";
    $row=cms_query($db,$sql,[$actor,time(),$known?'files.private':null,$workspace])->fetch();
    return $row?:null;
}
// Resolve project identity, actor and exact local capability ceiling in
// one snapshot. An invited/nonmember actor may still have an empty ceiling:
// acceptance and ownership commands apply their own domain guards.
function cms_resource_project_subject(PDO $db,string $group,int $actor,int $revision): ?array {
    if (!$db->inTransaction()) throw new LogicException('Project snapshot required.');
    $sql="WITH params(actor,now) AS (VALUES(CAST(? AS BIGINT),CAST(? AS BIGINT))), ".cms_access_live_actor_cte()."
        SELECT g.group_id,g.title,g.owner_account_id,g.state,g.visibility,g.revision,p.permission AS grant_permission
        FROM core_project_groups g CROSS JOIN eligible e CROSS JOIN params x
        LEFT JOIN core_project_grant_candidates p ON p.group_id=g.group_id AND p.account_id=e.id AND p.banned_until<=x.now
        WHERE g.group_id=? AND g.state='active' AND g.revision=?";
    // The LEFT JOIN preserves a live nonmember with an empty ceiling. Fold
    // typed rows in PHP, not database-specific JSON aggregation. One statement
    // still checks actor, resource revision and permissions in one snapshot.
    $q=cms_query($db,$sql,[$actor,time(),$group,$revision]);
    $row=null;$grants=[];
    try {
        while(($next=$q->fetch())!==false) {
            $permission=$next['grant_permission'];unset($next['grant_permission']);
            $row??=$next;
            if($permission!==null) $grants[$permission]=true;
        }
    } finally {$q->closeCursor();}
    if($row===null) return null;
    $keys=array_keys($grants);sort($keys,SORT_STRING);
    return $row+['grants'=>$keys];
}
