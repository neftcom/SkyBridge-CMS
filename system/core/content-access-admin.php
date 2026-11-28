<?php
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content.php';
require_once __DIR__.'/access-admin.php';

function cms_content_access_policy(PDO $db,string $key): array {
    $row=cms_query($db,'SELECT * FROM core_content_access WHERE type_key=?',[cms_content_key($key)])->fetch();
    if (!$row) throw new DomainException('Unknown structure.');
    return $row;
}
function cms_content_access_policy_token(PDO $db,string $type): int {
    return (int)cms_content_access_policy($db,$type)['revision'];
}
// Only the owner controller can change roles or assignments. The local
// administrator's settings right never includes access administration.
function cms_content_access_admin_save(array $post): string {
    cms_access_admin_require();
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete access form.');
    $key=cms_content_key($post['ctype']??null);$rev=cms_content_revision($post['revision']??null,1);
    $op=$post['act']??null;
    return cms_transaction(cms_db(),static function(PDO $db) use($key,$rev,$op,$post) {
        if (cms_query($db,'UPDATE core_content_access SET revision=revision+1 WHERE type_key=? AND revision=?',[$key,$rev])->rowCount()!==1)
            throw new DomainException('Access policy changed. Reload the form.');
        if ($op==='save_default') {
            $role=$post['default_role']??null;
            if (!in_array($role,['reader','member','blocked'],true)) throw new InvalidArgumentException('Invalid default role.');
            $visibility=cms_content_access_visibility($post['visibility']??null);
            cms_query($db,'UPDATE core_content_access SET default_role=?,visibility=? WHERE type_key=?',[$role,$visibility,$key]);
        } elseif ($op==='save_scope_role') {
            $role=cms_access_key($post['role_key']??null);
            $title=cms_plain_text($post['title']??null,4096);$mask=cms_content_access_mask($post['permissions']??[]);
            if (($role==='blocked'&&$mask!==0)||(in_array($role,['member','reader'],true)&&($mask&28)!==0))
                throw new InvalidArgumentException('Default roles cannot confer administrative rights.');
            cms_query($db,'INSERT INTO core_content_roles(type_key,role_key,title,permissions) VALUES(?,?,?,?)
                ON CONFLICT(type_key,role_key) DO UPDATE SET title=excluded.title,permissions=excluded.permissions',[$key,$role,$title,$mask]);
        } elseif ($op==='assign_account'||$op==='assign_group') {
            $role=$post['role_key']??null;
            if (!is_string($role)) throw new InvalidArgumentException('Invalid role.');
            if ($role!==''&&!cms_query($db,'SELECT 1 FROM core_content_roles WHERE type_key=? AND role_key=?',[$key,$role])->fetchColumn())
                throw new InvalidArgumentException('Unknown role in this structure.');
            $account=$op==='assign_account';
            if ($account) {
                $login=cms_account_login($post['login']??null);
                $id=cms_query($db,'SELECT id FROM core_accounts WHERE login=?',[$login])->fetchColumn();
                if ($id===false||cms_access_owner($db,(int)$id)) throw new DomainException('Unknown or protected account.');
                $id=(int)$id;
            } else {
                $id=cms_access_key($post['group_id']??null);
                if (!cms_query($db,'SELECT 1 FROM core_groups WHERE group_id=?',[$id])->fetchColumn()) throw new DomainException('Unknown group.');
            }
            $table=$account?'core_content_account_roles':'core_content_group_roles';
            $column=$account?'account_id':'group_id';
            cms_query($db,'DELETE FROM '.$table.' WHERE type_key=? AND '.$column.'=?',[$key,$id]);
            if ($role!=='') cms_query($db,'INSERT INTO '.$table.'(type_key,'.$column.',role_key) VALUES(?,?,?)',[$key,$id,$role]);
        } else throw new InvalidArgumentException('Unknown access action.');
        return $key;
    });
}
function cms_content_access_admin_model(PDO $db,array $query): array {
    $types=cms_content_types($db);
    $key=$query['ctype']??'';$key=is_string($key)&&isset($types[$key])?$key:(array_key_first($types)??'');
    if ($key==='') return ['types'=>$types,'key'=>''];
    $policy=cms_content_access_policy($db,$key);
    $roles=cms_query($db,'SELECT * FROM core_content_roles WHERE type_key=? ORDER BY role_key',[$key])->fetchAll();
    foreach($roles as &$r) {
        $r['label']=cms_content_access_label($r);
        $r['grants']=array_keys(array_filter(cms_content_access_permissions(),static fn($bit)=>((int)$r['permissions']&$bit)!==0));
    }
    unset($r);
    $labels=[];
    foreach(cms_content_access_permissions() as $p=>$bit) $labels[$p]=cms_t('scope_permission_'.$p);
    $groups=$db->query('SELECT group_id,title FROM core_groups ORDER BY group_id')->fetchAll();
    $assignments=cms_query($db,'SELECT ar.account_id,a.login,ar.role_key FROM core_content_account_roles ar
        JOIN core_accounts a ON a.id=ar.account_id WHERE ar.type_key=? ORDER BY a.login',[$key])->fetchAll();
    $groupAssignments=array_column(cms_query($db,'SELECT group_id,role_key FROM core_content_group_roles WHERE type_key=?',[$key])->fetchAll(),'role_key','group_id');
    return compact('types','key','policy','roles','labels','groups','assignments','groupAssignments')+['options'=>array_column($roles,'label','role_key')];
}
