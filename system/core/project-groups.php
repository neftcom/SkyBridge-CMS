<?php
// Core-owned project domain service. Schema 48; trusted caller supplies the session actor.
// Only trusted core adapters may supply the actor resolved from a live session.
// No module, HTTP route or AI may invoke these functions by a supplied actor ID.
require_once __DIR__.'/access.php';

function cms_project_actor(PDO $db,int $actor): void {
    if (!cms_access_current($db,$actor)||cms_access_owner($db,$actor))
        throw new DomainException('Project account unavailable.');
}
function cms_project_grants(PDO $db,string $group,int $actor): array {
    return cms_query($db,'SELECT permission FROM core_project_grant_candidates
        WHERE group_id=? AND account_id=? AND banned_until<=? ORDER BY permission',
        [$group,$actor,time()])->fetchAll(PDO::FETCH_COLUMN);
}
function cms_project_role_ids(PDO $db,string $group,int $account): array {
    return cms_query($db,'SELECT role_id FROM core_project_member_roles WHERE group_id=? AND account_id=? ORDER BY role_id',
        [$group,$account])->fetchAll(PDO::FETCH_COLUMN);
}
function cms_project_role_grants(PDO $db,string $group,array $roles): array {
    $out=[];
    foreach($roles as $role) {
        if (!is_string($role)||!cms_query($db,'SELECT 1 FROM core_project_roles WHERE group_id=? AND role_id=?',[$group,$role])->fetchColumn())
            throw new DomainException('Unknown local role.');
        foreach(cms_query($db,'SELECT permission FROM core_project_role_permissions WHERE group_id=? AND role_id=?',[$group,$role])->fetchAll(PDO::FETCH_COLUMN) as $p)
            $out[$p]=true;
    }
    $out=array_keys($out);sort($out,SORT_STRING);return $out;
}
function cms_project_role_selection(PDO $db,string $group,array $roles): array {
    $catalog=array_fill_keys(cms_query($db,'SELECT role_id FROM core_project_roles WHERE group_id=?',[$group])->fetchAll(PDO::FETCH_COLUMN),true);
    $roles=cms_access_list($roles,$catalog);sort($roles,SORT_STRING);return $roles;
}
function cms_project_ceiling(array $ceiling,array ...$sets): void {
    foreach($sets as $set) if (array_diff($set,$ceiling)) throw new DomainException('Project delegation exceeds authority.');
}
function cms_project_member(PDO $db,string $group,int $account): array {
    $row=cms_query($db,'SELECT account_id,state,invited_by,revision FROM core_project_members WHERE group_id=? AND account_id=?',[$group,$account])->fetch();
    if (!$row) throw new DomainException('Project membership unavailable.');
    return $row;
}
// All writes share the aggregate revision. Concurrent changes to roles,
// membership and ownership cannot use an earlier authorized snapshot.
function cms_project_guard(PDO $db,string $group,int $actor,int $revision): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_project_actor($db,$actor);
    $row=cms_query($db,"SELECT group_id,title,owner_account_id,state,visibility,revision FROM core_project_groups
        WHERE group_id=? AND state='active' AND revision=?",[$group,$revision])->fetch();
    if (!$row) throw new DomainException('Project unavailable or changed.');
    return $row;
}
function cms_project_require(array $grants,string $permission): void {
    if (!in_array($permission,$grants,true)) throw new DomainException('Project operation denied.');
}
function cms_project_owner_only(array $group,int $actor): void {
    if ((int)$group['owner_account_id']!==$actor) throw new DomainException('Project owner required.');
}
function cms_project_event(PDO $db,string $group,int $actor,int $revision,string $action,array $detail): void {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_query($db,'INSERT INTO core_project_events(group_id,actor_account_id,group_revision,action,detail_json,created_at)
        VALUES(?,?,?,?,?,?)',[$group,$actor,$revision,$action,json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),time()]);
}
function cms_project_finish(PDO $db,string $group,int $actor,int $revision,string $action,array $detail=[],bool $keepOffer=false): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    if (cms_query($db,'UPDATE core_project_groups SET revision=revision+1 WHERE group_id=? AND revision=?',[$group,$revision])->rowCount()!==1)
        throw new DomainException('Project changed.');
    if (!$keepOffer) cms_query($db,'DELETE FROM core_project_owner_offers WHERE group_id=?',[$group]);
    cms_project_event($db,$group,$actor,$revision+1,$action,$detail);
    return ['group_id'=>$group,'revision'=>$revision+1];
}
function cms_project_create_inside(PDO $db,int $actor,string $title,string $visibility='private'): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_project_actor($db,$actor);
    if (!cms_access_allowed($db,$actor,'project.create'))
        throw new DomainException('Project creation denied.');
    $title=cms_access_title($title);
    if (!in_array($visibility,['private','public'],true)) throw new InvalidArgumentException('Invalid project visibility.');
    $id=bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_project_groups(group_id,title,owner_account_id,visibility,created_at) VALUES(?,?,?,?,?)',[$id,$title,$actor,$visibility,$now]);
    cms_query($db,"INSERT INTO core_project_members(group_id,account_id,state,joined_at) VALUES(?,?,'active',?)",[$id,$actor,$now]);
    cms_project_event($db,$id,$actor,1,'create',['visibility'=>$visibility]);
    return ['group_id'=>$id,'revision'=>1];
}
function cms_project_metadata_inside(PDO $db,int $actor,string $group,int $revision,string $title,string $visibility): array {
    $row=cms_project_guard($db,$group,$actor,$revision);cms_project_owner_only($row,$actor);
    $title=cms_access_title($title);
    if (!in_array($visibility,['private','public'],true)) throw new InvalidArgumentException('Invalid project visibility.');
    cms_query($db,'UPDATE core_project_groups SET title=?,visibility=? WHERE group_id=?',[$title,$visibility,$group]);
    return cms_project_finish($db,$group,$actor,$revision,'metadata',['visibility'=>$visibility]);
}
// A delegated administrator may not alter a role assigned to themselves,
// nor use a weaker role on another member to affect a stronger principal.
function cms_project_role_change_guard(PDO $db,array $row,int $actor,string $role,array $ceiling): void {
    if ((int)$row['owner_account_id']===$actor) return;
    foreach(cms_query($db,'SELECT account_id FROM core_project_member_roles WHERE group_id=? AND role_id=?',
        [$row['group_id'],$role])->fetchAll(PDO::FETCH_COLUMN) as $account) {
        $account=(int)$account;
        if ($account===$actor||$account===(int)$row['owner_account_id']) throw new DomainException('Protected role assignment.');
        cms_project_ceiling($ceiling,cms_project_role_grants($db,$row['group_id'],cms_project_role_ids($db,$row['group_id'],$account)));
    }
}
function cms_project_role_save_inside(PDO $db,int $actor,string $group,int $revision,string $role,string $title,array $permissions): array {
    $row=cms_project_guard($db,$group,$actor,$revision);
    $ceiling=cms_project_grants($db,$group,$actor);cms_project_require($ceiling,'project.roles.manage');
    $title=cms_access_title($title);
    $catalog=array_fill_keys($db->query('SELECT permission FROM core_project_permissions')->fetchAll(PDO::FETCH_COLUMN),true);
    $permissions=cms_access_list($permissions,$catalog);sort($permissions,SORT_STRING);
    if ($role==='') {
        $role='r-'.bin2hex(random_bytes(16));$old=[];
        cms_project_ceiling($ceiling,$permissions);
        cms_query($db,'INSERT INTO core_project_roles(group_id,role_id,title) VALUES(?,?,?)',[$group,$role,$title]);
    } else {
        $old=cms_project_role_grants($db,$group,[$role]);
        cms_project_ceiling($ceiling,$old,$permissions);
        cms_project_role_change_guard($db,$row,$actor,$role,$ceiling);
        cms_query($db,'UPDATE core_project_roles SET title=?,revision=revision+1 WHERE group_id=? AND role_id=?',[$title,$group,$role]);
    }
    cms_query($db,'DELETE FROM core_project_role_permissions WHERE group_id=? AND role_id=?',[$group,$role]);
    cms_insert_batches($db,'INSERT INTO core_project_role_permissions(group_id,role_id,permission) VALUES',
        array_map(static fn(string $p)=>[$group,$role,$p],$permissions));
    return cms_project_finish($db,$group,$actor,$revision,'role.save',['role_id'=>$role,'before'=>$old,'after'=>$permissions])+['role_id'=>$role];
}
function cms_project_role_delete_inside(PDO $db,int $actor,string $group,int $revision,string $role): array {
    $row=cms_project_guard($db,$group,$actor,$revision);
    $ceiling=cms_project_grants($db,$group,$actor);cms_project_require($ceiling,'project.roles.manage');
    $old=cms_project_role_grants($db,$group,[$role]);cms_project_ceiling($ceiling,$old);
    cms_project_role_change_guard($db,$row,$actor,$role,$ceiling);
    cms_query($db,'DELETE FROM core_project_roles WHERE group_id=? AND role_id=?',[$group,$role]);
    return cms_project_finish($db,$group,$actor,$revision,'role.delete',['role_id'=>$role,'before'=>$old]);
}
function cms_project_replace_roles(PDO $db,string $group,int $account,array $roles): void {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_query($db,'DELETE FROM core_project_member_roles WHERE group_id=? AND account_id=?',[$group,$account]);
    cms_insert_batches($db,'INSERT INTO core_project_member_roles(group_id,account_id,role_id) VALUES',
        array_map(static fn(string $r)=>[$group,$account,$r],$roles));
}
function cms_project_invite_inside(PDO $db,int $actor,string $group,int $revision,int $account,array $roles): array {
    cms_project_guard($db,$group,$actor,$revision);
    $ceiling=cms_project_grants($db,$group,$actor);cms_project_require($ceiling,'project.members.invite');
    cms_project_actor($db,$account);
    $roles=cms_project_role_selection($db,$group,$roles);
    if ($roles) cms_project_require($ceiling,'project.members.manage');
    cms_project_ceiling($ceiling,cms_project_role_grants($db,$group,$roles));
    if (cms_query($db,'SELECT 1 FROM core_project_members WHERE group_id=? AND account_id=?',[$group,$account])->fetchColumn())
        throw new DomainException('Account already belongs to project or has an invitation.');
    cms_query($db,"INSERT INTO core_project_members(group_id,account_id,state,invited_by) VALUES(?,?,'invited',?)",[$group,$account,$actor]);
    cms_project_replace_roles($db,$group,$account,$roles);
    return cms_project_finish($db,$group,$actor,$revision,'member.invite',['account_id'=>$account,'roles'=>$roles]);
}
function cms_project_reply_inside(PDO $db,int $actor,string $group,int $revision,bool $accept): array {
    cms_project_guard($db,$group,$actor,$revision);
    $member=cms_project_member($db,$group,$actor);
    if ($member['state']!=='invited') throw new DomainException('Invitation unavailable.');
    if (!$accept) {
        cms_query($db,'DELETE FROM core_project_members WHERE group_id=? AND account_id=?',[$group,$actor]);
        return cms_project_finish($db,$group,$actor,$revision,'member.decline');
    }
    // A revoked inviter or modified role must not create new authority
    // through an old pending invitation. Re-evaluate the current ceiling.
    $inviter=(int)$member['invited_by'];$ceiling=cms_project_grants($db,$group,$inviter);
    cms_project_require($ceiling,'project.members.invite');
    $roles=cms_project_role_ids($db,$group,$actor);
    if ($roles) cms_project_require($ceiling,'project.members.manage');
    cms_project_ceiling($ceiling,cms_project_role_grants($db,$group,$roles));
    cms_query($db,"UPDATE core_project_members SET state='active',joined_at=?,revision=revision+1 WHERE group_id=? AND account_id=?",
        [time(),$group,$actor]);
    return cms_project_finish($db,$group,$actor,$revision,'member.accept',['roles'=>$roles]);
}
function cms_project_member_roles_inside(PDO $db,int $actor,string $group,int $revision,int $account,array $roles): array {
    $row=cms_project_guard($db,$group,$actor,$revision);
    $ceiling=cms_project_grants($db,$group,$actor);cms_project_require($ceiling,'project.members.manage');
    if ($account===$actor||$account===(int)$row['owner_account_id']) throw new DomainException('Protected project member.');
    cms_project_member($db,$group,$account);
    $old=cms_project_role_ids($db,$group,$account);$roles=cms_project_role_selection($db,$group,$roles);
    cms_project_ceiling($ceiling,cms_project_role_grants($db,$group,$old),cms_project_role_grants($db,$group,$roles));
    cms_project_replace_roles($db,$group,$account,$roles);
    cms_query($db,'UPDATE core_project_members SET revision=revision+1 WHERE group_id=? AND account_id=?',[$group,$account]);
    return cms_project_finish($db,$group,$actor,$revision,'member.roles',['account_id'=>$account,'before'=>$old,'after'=>$roles]);
}
function cms_project_member_remove_inside(PDO $db,int $actor,string $group,int $revision,int $account): array {
    if ($account===$actor) return cms_project_leave_inside($db,$actor,$group,$revision);
    $row=cms_project_guard($db,$group,$actor,$revision);
    if ($account===(int)$row['owner_account_id']) throw new DomainException('Resolve project ownership first.');
    cms_project_member($db,$group,$account);
    $ceiling=cms_project_grants($db,$group,$actor);cms_project_require($ceiling,'project.members.manage');
    cms_project_ceiling($ceiling,cms_project_role_grants($db,$group,cms_project_role_ids($db,$group,$account)));
    cms_query($db,'DELETE FROM core_project_members WHERE group_id=? AND account_id=?',[$group,$account]);
    return cms_project_finish($db,$group,$actor,$revision,'member.remove',['account_id'=>$account]);
}
// An archive may not imprison a participant in a group. Leaving never
// deletes the archived project or grants any rights.
function cms_project_leave_inside(PDO $db,int $actor,string $group,int $revision): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_project_actor($db,$actor);
    $row=cms_query($db,'SELECT owner_account_id FROM core_project_groups WHERE group_id=? AND revision=?',[$group,$revision])->fetch();
    if (!$row||(int)$row['owner_account_id']===$actor) throw new DomainException('Project unavailable or resolve ownership first.');
    cms_project_member($db,$group,$actor);
    cms_query($db,'DELETE FROM core_project_members WHERE group_id=? AND account_id=?',[$group,$actor]);
    return cms_project_finish($db,$group,$actor,$revision,'member.leave',['account_id'=>$actor]);
}
function cms_project_owner_offer_inside(PDO $db,int $actor,string $group,int $revision,int $target): array {
    $row=cms_project_guard($db,$group,$actor,$revision);cms_project_owner_only($row,$actor);
    cms_project_actor($db,$target);
    if ($target===$actor||cms_project_member($db,$group,$target)['state']!=='active') throw new DomainException('Active recipient required.');
    cms_query($db,'DELETE FROM core_project_owner_offers WHERE group_id=?',[$group]);
    cms_query($db,'INSERT INTO core_project_owner_offers VALUES(?,?,?,?,?)',[$group,$actor,$target,$revision+1,time()]);
    return cms_project_finish($db,$group,$actor,$revision,'owner.offer',['account_id'=>$target],true);
}
function cms_project_owner_cancel_inside(PDO $db,int $actor,string $group,int $revision): array {
    $row=cms_project_guard($db,$group,$actor,$revision);cms_project_owner_only($row,$actor);
    if (!cms_query($db,'SELECT 1 FROM core_project_owner_offers WHERE group_id=? AND source_account_id=? AND group_revision=?',[$group,$actor,$revision])->fetchColumn())
        throw new DomainException('Ownership offer unavailable.');
    return cms_project_finish($db,$group,$actor,$revision,'owner.cancel');
}
function cms_project_owner_reply_inside(PDO $db,int $actor,string $group,int $revision,bool $accept): array {
    $row=cms_project_guard($db,$group,$actor,$revision);
    $offer=cms_query($db,'SELECT source_account_id,target_account_id FROM core_project_owner_offers WHERE group_id=? AND group_revision=?',[$group,$revision])->fetch();
    if (!$offer||(int)$offer['target_account_id']!==$actor||(int)$offer['source_account_id']!==(int)$row['owner_account_id'])
        throw new DomainException('Ownership offer unavailable.');
    if ($accept) {
        cms_project_actor($db,(int)$offer['source_account_id']);
        if (cms_project_member($db,$group,$actor)['state']!=='active') throw new DomainException('Active recipient required.');
        // The new owner derives authority from ownership, not named roles.
        // Remove prior role assignments so they cannot silently persist after
        // a later ownership transfer. Former owner becomes an ordinary member.
        cms_project_replace_roles($db,$group,$actor,[]);
        cms_project_replace_roles($db,$group,(int)$offer['source_account_id'],[]);
        cms_query($db,'UPDATE core_project_groups SET owner_account_id=? WHERE group_id=?',[$actor,$group]);
    }
    return cms_project_finish($db,$group,$actor,$revision,$accept?'owner.accept':'owner.decline',['previous_owner'=>(int)$offer['source_account_id']]);
}
function cms_project_archive_inside(PDO $db,int $actor,string $group,int $revision): array {
    $row=cms_project_guard($db,$group,$actor,$revision);cms_project_owner_only($row,$actor);
    cms_query($db,"UPDATE core_project_groups SET state='archived' WHERE group_id=?",[$group]);
    return cms_project_finish($db,$group,$actor,$revision,'archive');
}
// The own-profile projection never lists third-party memberships, addresses,
// emails or credentials. Public profile and resource authorization are separate.
// Exact-login invitation deliberately exposes no global account directory.
// Resolve the recipient only after checking the project and invite authority.
function cms_project_invite_login_inside(PDO $db,int $actor,string $group,int $revision,string $login,array $roles): array {
    cms_project_guard($db,$group,$actor,$revision);
    cms_project_require(cms_project_grants($db,$group,$actor),'project.members.invite');
    require_once __DIR__.'/accounts.php';
    $login=cms_account_login(trim($login));
    $id=cms_query($db,'SELECT a.id FROM core_accounts a WHERE a.login=? AND a.email_checked=1 AND a.banned_until<=?
        AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)
        AND NOT EXISTS(SELECT 1 FROM core_project_members m WHERE m.group_id=? AND m.account_id=a.id)',
        [$login,time(),$group])->fetchColumn();
    if ($id===false) throw new DomainException('Invitation recipient unavailable.');
    return cms_project_invite_inside($db,$actor,$group,$revision,(int)$id,$roles);
}
function cms_project_admin_grants(array $grants): bool {
    return (bool)array_intersect($grants,['project.members.manage','project.roles.manage','project.members.invite']);
}
// Own memberships, assignments, grants and offers are loaded in a single
// snapshot with a fixed number of queries, independent of the group count.
function cms_project_my_groups(PDO $db,int $actor): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_project_my_groups($db,$actor));
    cms_project_actor($db,$actor);
    $rows=cms_query($db,'SELECT g.group_id,g.title,g.state,g.visibility,g.revision,m.state AS membership,
        CASE WHEN g.owner_account_id=m.account_id THEN 1 ELSE 0 END AS is_owner,
        o.source_account_id AS offer_source,o.group_revision AS offer_revision
        FROM core_project_members m JOIN core_project_groups g USING(group_id)
        LEFT JOIN core_project_owner_offers o ON o.group_id=g.group_id AND o.target_account_id=m.account_id AND o.group_revision=g.revision
        WHERE m.account_id=? ORDER BY g.title,g.group_id',[$actor])->fetchAll();
    $roles=[];foreach(cms_query($db,'SELECT a.group_id,r.role_id,r.title FROM core_project_member_roles a
        JOIN core_project_roles r USING(group_id,role_id) WHERE a.account_id=? ORDER BY r.title,r.role_id',[$actor]) as $r)
        $roles[$r['group_id']][]=['role_id'=>$r['role_id'],'title'=>$r['title']];
    $grants=[];foreach(cms_query($db,'SELECT group_id,permission FROM core_project_grant_candidates
        WHERE account_id=? AND banned_until<=? ORDER BY group_id,permission',[$actor,time()]) as $r)
        $grants[$r['group_id']][]=$r['permission'];
    foreach($rows as &$row) {
        $id=$row['group_id'];
        $row['owner_offer']=$row['offer_source']===null?null:['source_account_id'=>(int)$row['offer_source'],'group_revision'=>(int)$row['offer_revision']];
        unset($row['offer_source'],$row['offer_revision']);
        $row['roles']=$roles[$id]??[];
        $row['grants']=$grants[$id]??[];
        $row['can_admin']=cms_project_admin_grants($row['grants']);
    }
    unset($row);return $rows;
}
// Effective administration controls are a presentation of the writer's
// delegation ceiling, not a second authority. Mutations still recheck it.
function cms_project_admin_controls(array $row,int $actor,array $grants,array $roles,array $members): array {
    $owner=(int)$row['owner_account_id'];$rolePermissions=[];$memberPermissions=[];$assignments=[];
    foreach($roles as $role) $rolePermissions[$role['role_id']]=$role['permissions'];
    foreach($members as $member) {
        $id=(int)$member['account_id'];$set=[];
        foreach($member['roles'] as $role) {
            $assignments[$role][]=$id;
            foreach($rolePermissions[$role]??[] as $permission) $set[$permission]=true;
        }
        $memberPermissions[$id]=array_keys($set);
    }
    $manageRoles=in_array('project.roles.manage',$grants,true);
    $manageMembers=in_array('project.members.manage',$grants,true);
    foreach($roles as &$role) {
        $within=!array_diff($role['permissions'],$grants);
        $role['assignable']=$manageMembers&&$within;
        $role['editable']=$manageRoles&&$within;
        if ($role['editable']&&$actor!==$owner) foreach($assignments[$role['role_id']]??[] as $id)
            if ($id===$actor||$id===$owner||array_diff($memberPermissions[$id],$grants)) {$role['editable']=false;break;}
    }
    unset($role);
    foreach($members as &$member) {
        $id=(int)$member['account_id'];
        $member['manageable']=$manageMembers&&$id!==$actor&&$id!==$owner&&!array_diff($memberPermissions[$id],$grants);
        $member['can_offer']=$actor===$owner&&$id!==$actor&&$member['state']==='active'&&!empty($member['eligible']);
        unset($member['eligible']);
    }
    unset($member);
    return ['group'=>$row,'roles'=>$roles,'members'=>$members,'grants'=>$grants,'is_owner'=>$actor===$owner,
        'can_invite'=>in_array('project.members.invite',$grants,true),'can_create_role'=>$manageRoles];
}
function cms_project_admin_model(PDO $db,string $group,int $actor): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_project_admin_model($db,$group,$actor));
    cms_project_actor($db,$actor);
    $grants=cms_project_grants($db,$group,$actor);
    if (!cms_project_admin_grants($grants)) throw new DomainException('Project administration denied.');
    $row=cms_query($db,'SELECT group_id,title,visibility,revision,owner_account_id FROM core_project_groups WHERE group_id=?',[$group])->fetch();
    $roles=cms_query($db,'SELECT role_id,title,revision FROM core_project_roles WHERE group_id=? ORDER BY title,role_id',[$group])->fetchAll();
    $perms=[];foreach(cms_query($db,'SELECT role_id,permission FROM core_project_role_permissions WHERE group_id=? ORDER BY permission',[$group]) as $p)
        $perms[$p['role_id']][]=$p['permission'];
    foreach($roles as &$role) $role['permissions']=$perms[$role['role_id']]??[];
    unset($role);
    $members=cms_query($db,'SELECT m.account_id,a.login,m.state,m.revision,
        CASE WHEN a.email_checked=1 AND a.banned_until<=? AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id) THEN 1 ELSE 0 END AS eligible
        FROM core_project_members m JOIN core_accounts a ON a.id=m.account_id WHERE m.group_id=? ORDER BY a.login,a.id',[time(),$group])->fetchAll();
    $assigned=[];foreach(cms_query($db,'SELECT account_id,role_id FROM core_project_member_roles WHERE group_id=? ORDER BY role_id',[$group]) as $a)
        $assigned[(int)$a['account_id']][]=$a['role_id'];
    foreach($members as &$member) $member['roles']=$assigned[(int)$member['account_id']]??[];
    unset($member);
    $model=cms_project_admin_controls($row,$actor,$grants,$roles,$members);
    $model['owner_offer']=$model['is_owner']?(cms_query($db,'SELECT a.login FROM core_project_owner_offers o JOIN core_accounts a ON a.id=o.target_account_id WHERE o.group_id=? AND o.group_revision=?',[$group,$row['revision']])->fetch()?:null):null;
    return $model;
}

// Archived groups retain identities, members, files and audit. Only an
// eligible recorded owner can restore; ownerless recovery is an admin action.
function cms_project_restore_inside(PDO $db,int $actor,string $group,int $revision): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_project_actor($db,$actor);
    if (cms_query($db,"UPDATE core_project_groups SET state='active' WHERE group_id=? AND state='archived' AND owner_account_id=? AND revision=?",
        [$group,$actor,$revision])->rowCount()!==1) throw new DomainException('Archived project unavailable or changed.');
    return cms_project_finish($db,$group,$actor,$revision,'restore');
}
function cms_project_archive_detach_inside(PDO $db,int $actor,string $group,int $revision): array {
    if (!$db->inTransaction()) throw new LogicException('Project transaction required.');
    cms_project_actor($db,$actor);
    if (cms_query($db,"UPDATE core_project_groups SET owner_account_id=NULL WHERE group_id=? AND state='archived' AND owner_account_id=? AND revision=?",
        [$group,$actor,$revision])->rowCount()!==1) throw new DomainException('Archived project unavailable or changed.');
    return cms_project_finish($db,$group,$actor,$revision,'archive.detach');
}
// Trusted administrative account deletion. Refuse ownership loss until
// explicit transfer or archive/detach. Remove ordinary memberships with CAS
// and audit in the same transaction. The site-owner administrative identity
// is distinct from the account being deleted.
function cms_project_account_delete_inside(PDO $db,int $account): bool {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    if (cms_query($db,'SELECT 1 FROM core_project_groups WHERE owner_account_id=?',[$account])->fetchColumn())
        return false;
    $groups=cms_query($db,'SELECT DISTINCT g.group_id,g.revision FROM core_project_groups g
        JOIN core_project_members m USING(group_id) WHERE m.account_id=? OR m.invited_by=? ORDER BY g.group_id',[$account,$account])->fetchAll();
    if (!$groups) return true;
    $admin=cms_owner_id($db);
    if ($admin===null||$admin===$account) return false;
    foreach($groups as $g) {
        cms_query($db,'DELETE FROM core_project_members WHERE group_id=? AND account_id=?',[$g['group_id'],$account]);
        cms_query($db,'UPDATE core_project_members SET invited_by=NULL,revision=revision+1 WHERE group_id=? AND invited_by=?',[$g['group_id'],$account]);
        cms_project_finish($db,$g['group_id'],$admin,(int)$g['revision'],'account.removed',['account_id'=>$account,'source'=>'core.account.delete']);
    }
    return true;
}
