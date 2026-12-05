<?php
// Internal core projections. A membership or an existing identity is not a
// permission: callers must check actor eligibility and the resource policy.
function cms_access_memberships_sql(string $kind,string $actor): string {
    if (!in_array($actor,['?','a.id','(SELECT id FROM eligible)'],true)) throw new LogicException('Invalid membership actor expression.');
    return match($kind) {
        'site'=>"SELECT group_id,account_id FROM core_account_groups WHERE account_id=$actor",
        'project'=>"SELECT m.group_id,m.account_id FROM core_project_members m JOIN core_project_groups g USING(group_id)
            WHERE m.account_id=$actor AND m.state='active' AND g.state='active'",
        default=>throw new LogicException('Invalid membership scope.')
    };
}
// Grant row alias a is fixed. Three bound actor parameters; no caller SQL.
// A project role matches only an active member with that actual assignment.
function cms_access_principal_match_sql(): string {
    return "((a.principal='account' AND a.account_id=?)
        OR (a.principal='site_group' AND a.site_group_id IN (SELECT group_id FROM (".cms_access_memberships_sql('site','?').")))
        OR (a.principal IN ('project_group','project_role') AND EXISTS(
            SELECT 1 FROM (".cms_access_memberships_sql('project','?').") m WHERE m.group_id=a.project_group_id
            AND (a.principal='project_group' OR EXISTS(SELECT 1 FROM core_project_member_roles r
                WHERE r.group_id=m.group_id AND r.account_id=m.account_id AND r.role_id=a.role_id)))))";
}
function cms_access_principal_identity(array $grant): array {
    $kind=$grant['principal']??null;$a=$grant['account_id']??null;$s=$grant['site_group_id']??null;
    $p=$grant['project_group_id']??null;$r=$grant['role_id']??null;
    if (!is_string($kind)||!is_int($a)||!is_string($s)||!is_string($p)||!is_string($r))
        throw new InvalidArgumentException('Invalid principal identity.');
    $valid=match($kind) {
        'account'=>$a>0&&$s===''&&$p===''&&$r==='',
        'site_group'=>$a===0&&$s!==''&&$p===''&&$r==='',
        'project_group'=>$a===0&&$s===''&&$p!==''&&$r==='',
        'project_role'=>$a===0&&$s===''&&$p!==''&&$r!=='',
        default=>false
    };
    if (!$valid) throw new DomainException('Grant principal unavailable.');
    return [$kind,$a,$s,$p,$r];
}
function cms_access_principal_key(array $grant): string {
    return json_encode(cms_access_principal_identity($grant),JSON_THROW_ON_ERROR);
}
// Existing grants may refer to a banned account or archived group. Resolve
// their labels without making them effective. The site owner is never a grant target.
function cms_access_principal_labels(PDO $db,array $grants): array {
    $rows=[];foreach(array_values($grants) as $i=>$grant) $rows[]=[$i,...cms_access_principal_identity($grant)];
    $out=array_fill(0,count($rows),null);
    if (!$rows) return $out;
    $read=static function(PDO $db) use($rows,$out): array {
        foreach(array_chunk($rows,128) as $batch) {
            $values=implode(',',array_fill(0,count($batch),'(?,?,?,?,?,?)'));
            $sql="WITH wanted(seq,principal,account_id,site_group_id,project_group_id,role_id) AS (VALUES $values)
                SELECT w.seq,CASE w.principal
                    WHEN 'account' THEN a.login WHEN 'site_group' THEN s.title
                    WHEN 'project_group' THEN p.title WHEN 'project_role' THEN p.title||' / '||r.title END AS label
                FROM wanted w LEFT JOIN core_accounts a ON w.principal='account' AND a.id=w.account_id
                    AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)
                LEFT JOIN core_groups s ON w.principal='site_group' AND s.group_id=w.site_group_id
                LEFT JOIN core_project_groups p ON w.principal IN ('project_group','project_role') AND p.group_id=w.project_group_id
                LEFT JOIN core_project_roles r ON w.principal='project_role' AND r.group_id=p.group_id AND r.role_id=w.role_id";
            foreach(cms_query($db,$sql,array_merge(...$batch)) as $row)
                $out[(int)$row['seq']]=$row['label']===null?null:(string)$row['label'];
        }
        return $out;
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_access_principal_label(PDO $db,array $grant): ?string {
    return cms_access_principal_labels($db,[$grant])[0];
}
// Administrative catalog and actor-local catalog share the membership
// projection. The latter is not a directory of other users or projects.
function cms_access_group_catalog(PDO $db,string $kind,?int $actor=null): array {
    if ($kind==='site'&&$actor===null) return $db->query('SELECT * FROM core_groups ORDER BY group_id')->fetchAll();
    if ($actor===null) throw new LogicException('Actor-local group catalog required.');
    $table=match($kind) {'site'=>'core_groups','project'=>'core_project_groups',default=>throw new LogicException('Invalid group scope.')};
    return cms_query($db,"SELECT g.group_id,g.title FROM $table g JOIN (".cms_access_memberships_sql($kind,'?').") m USING(group_id)
        ORDER BY g.title,g.group_id",[$actor])->fetchAll();
}
function cms_access_role_catalog(PDO $db,?string $project=null): array {
    if ($project===null) return $db->query('SELECT * FROM core_roles ORDER BY role_id')->fetchAll();
    return cms_query($db,'SELECT role_id,title,revision FROM core_project_roles WHERE group_id=? ORDER BY title,role_id',[$project])->fetchAll();
}
// Shared role metadata/permission reader. Empty roles remain present and
// permissions are local to the selected scope, not effective actor grants.
function cms_access_roles_with_permissions(PDO $db,?string $project=null,?array $selected=null): array {
    $batches=[null];
    if ($selected!==null) {
        foreach($selected as $role) if (!is_string($role)) throw new DomainException('Unknown local role.');
        if (!$selected) return [];
        $selected=array_values(array_unique($selected,SORT_STRING));$batches=array_chunk($selected,400);
    }
    $read=static function(PDO $db) use($project,$selected,$batches): array {
        $out=[];
        foreach($batches as $batch) {
            $where=[];$args=[];
            if ($project===null) $sql='SELECT r.role_id,r.title,r.revision,p.permission FROM core_roles r LEFT JOIN core_role_permissions p USING(role_id)';
            else {
                $sql='SELECT r.role_id,r.title,r.revision,p.permission FROM core_project_roles r LEFT JOIN core_project_role_permissions p USING(group_id,role_id)';
                $where[]='r.group_id=?';$args[]=$project;
            }
            if ($batch!==null) {$where[]='r.role_id IN ('.implode(',',array_fill(0,count($batch),'?')).')';array_push($args,...$batch);}
            $sql.=($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.($project===null?'r.role_id':'r.title,r.role_id').',p.permission';
            foreach(cms_query($db,$sql,$args) as $row) {
                $id=$row['role_id'];$permission=$row['permission'];unset($row['permission']);
                $out[$id]??=$row+['permissions'=>[]];
                if ($permission!==null) $out[$id]['permissions'][]=$permission;
            }
        }
        if ($selected!==null&&count($out)!==count($selected)) throw new DomainException('Unknown local role.');
        return array_values($out);
    };
    return count($batches)>1&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
}
// The complete raw role footprint of all assigned accounts, including invited
// and banned members. Effective grants would incorrectly erase protected roles.
function cms_access_project_role_impact(PDO $db,string $group,string $role): array {
    $out=[];
    foreach(cms_query($db,'SELECT DISTINCT t.account_id,p.permission FROM core_project_member_roles t
        JOIN core_project_member_roles r ON r.group_id=t.group_id AND r.account_id=t.account_id
        LEFT JOIN core_project_role_permissions p ON p.group_id=r.group_id AND p.role_id=r.role_id
        WHERE t.group_id=? AND t.role_id=? ORDER BY t.account_id,p.permission',[$group,$role]) as $row) {
        $id=(int)$row['account_id'];$out[$id]??=[];
        if ($row['permission']!==null) $out[$id][]=$row['permission'];
    }
    return $out;
}
function cms_access_project_role_catalog(PDO $db,int $actor): array {
    return cms_query($db,"SELECT r.group_id,r.role_id,g.title||' / '||r.title AS title FROM core_project_roles r JOIN core_project_groups g USING(group_id)
        JOIN (".cms_access_memberships_sql('project','?').") m USING(group_id) ORDER BY g.title,r.title,r.role_id",[$actor])->fetchAll();
}
// All effective local capability ceilings for one actor, or one group only.
// The projection is live and operation-local, never reused across writes.
function cms_access_project_grant_map(PDO $db,int $actor,?string $group=null): array {
    $sql='SELECT group_id,permission FROM core_project_grant_candidates WHERE account_id=? AND banned_until<=?';$args=[$actor,time()];
    if ($group!==null) {$sql.=' AND group_id=?';$args[]=$group;}
    $out=[];foreach(cms_query($db,$sql.' ORDER BY group_id,permission',$args) as $row) $out[$row['group_id']][]=$row['permission'];
    return $out;
}
