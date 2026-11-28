<?php
require_once __DIR__.'/access.php';
// Only the core administration controller can change grants. A module manifest
// declares permission names, never roles, grants or memberships.
function cms_access_admin_require(): void {
    if (!defined('DR')||realpath($_SERVER['SCRIPT_FILENAME']??'')!==DR.'/vid/core.php'||($GLOBALS['status']??'')!=='admin') throw new DomainException('Access administration is reserved for the core.');
    sps_admin_post();
}
function cms_access_role_save(array $post): void {
    cms_access_admin_require();
    $id=cms_access_key($post['role_id']??null);$title=cms_access_title($post['title']??null);
    $rev=cms_access_number($post['revision']??0);
    $grants=cms_access_list($post['permissions']??[],cms_permission_catalog());
    cms_transaction(cms_db(),static function(PDO $db) use($id,$title,$rev,$grants) {
        if (!$rev) cms_query($db,'INSERT INTO core_roles(role_id,title) VALUES(?,?)',[$id,$title]);
        elseif (cms_query($db,'UPDATE core_roles SET title=?,revision=revision+1 WHERE role_id=? AND revision=?',[$title,$id,$rev])->rowCount()!==1) throw new DomainException('Role changed.');
        cms_query($db,'DELETE FROM core_role_permissions WHERE role_id=?',[$id]);
        foreach($grants as $p) cms_query($db,'INSERT INTO core_role_permissions(role_id,permission) VALUES(?,?)',[$id,$p]);
        cms_query($db,'DELETE FROM core_user_sessions WHERE account_id IN (SELECT account_id FROM core_account_roles WHERE role_id=? UNION SELECT ag.account_id FROM core_account_groups ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE gr.role_id=?)',[$id,$id]);
    });
}
function cms_access_group_save(array $post): void {
    cms_access_admin_require();
    $id=cms_access_key($post['group_id']??null);$title=cms_access_title($post['title']??null);
    $rev=cms_access_number($post['revision']??0);$quota=cms_access_number($post['quota_bytes']??0);
    cms_transaction(cms_db(),static function(PDO $db) use($post,$id,$title,$rev,$quota) {
        $roles=cms_access_list($post['roles']??[],array_fill_keys($db->query('SELECT role_id FROM core_roles')->fetchAll(PDO::FETCH_COLUMN),true));
        if (!$rev) cms_query($db,'INSERT INTO core_groups(group_id,title,quota_bytes) VALUES(?,?,?)',[$id,$title,$quota]);
        elseif (cms_query($db,'UPDATE core_groups SET title=?,quota_bytes=?,revision=revision+1 WHERE group_id=? AND revision=?',[$title,$quota,$id,$rev])->rowCount()!==1) throw new DomainException('Group changed.');
        cms_query($db,'DELETE FROM core_group_roles WHERE group_id=?',[$id]);
        foreach($roles as $role) cms_query($db,'INSERT INTO core_group_roles(group_id,role_id) VALUES(?,?)',[$id,$role]);
        cms_query($db,'DELETE FROM core_user_sessions WHERE account_id IN (SELECT account_id FROM core_account_groups WHERE group_id=?)',[$id]);
    });
}
function cms_access_delete(string $kind,array $post): void {
    cms_access_admin_require();
    if (!in_array($kind,['role','group'],true)) throw new InvalidArgumentException('Invalid kind.');
    $key=$kind.'_id';$id=cms_access_key($post[$key]??null);$rev=cms_access_number($post['revision']??0);
    if (($kind==='role'&&$id==='member')||($kind==='group'&&$id==='members')) throw new DomainException('The default membership cannot be deleted.');
    $table=$kind==='role'?'core_roles':'core_groups';
    if (cms_query(cms_db(),'DELETE FROM '.$table.' WHERE '.$key.'=? AND revision=?',[$id,$rev])->rowCount()!==1)
        throw new DomainException('Access settings changed.');
}
function cms_access_assign(array $post): void {
    cms_access_admin_require();
    $id=cms_access_number($post['account_id']??null);$rev=cms_access_number($post['revision']??null);
    cms_transaction(cms_db(),static function(PDO $db) use($post,$id,$rev) {
        if (cms_access_owner($db,$id)) throw new DomainException('Owner permissions are managed by the core.');
        $groups=cms_access_list($post['groups']??[],array_fill_keys($db->query('SELECT group_id FROM core_groups')->fetchAll(PDO::FETCH_COLUMN),true));
        $roles=cms_access_list($post['roles']??[],array_fill_keys($db->query('SELECT role_id FROM core_roles')->fetchAll(PDO::FETCH_COLUMN),true));
        if (cms_query($db,'UPDATE core_accounts SET revision=revision+1 WHERE id=? AND revision=?',[$id,$rev])->rowCount()!==1)
            throw new DomainException('Account changed.');
        cms_query($db,'DELETE FROM core_account_groups WHERE account_id=?',[$id]);
        cms_query($db,'DELETE FROM core_account_roles WHERE account_id=?',[$id]);
        foreach($groups as $g) cms_query($db,'INSERT INTO core_account_groups(account_id,group_id) VALUES(?,?)',[$id,$g]);
        foreach($roles as $r) cms_query($db,'INSERT INTO core_account_roles(account_id,role_id) VALUES(?,?)',[$id,$r]);
        cms_query($db,'DELETE FROM core_user_sessions WHERE account_id=?',[$id]);
    });
}
function cms_access_model(): array {
    $db=cms_db();
    $roles=$db->query('SELECT * FROM core_roles ORDER BY role_id')->fetchAll();
    foreach($roles as &$r) $r['permissions']=cms_query($db,'SELECT permission FROM core_role_permissions WHERE role_id=? ORDER BY permission',[$r['role_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($r);
    $groups=$db->query('SELECT * FROM core_groups ORDER BY group_id')->fetchAll();
    foreach($groups as &$g) $g['roles']=cms_query($db,'SELECT role_id FROM core_group_roles WHERE group_id=? ORDER BY role_id',[$g['group_id']])->fetchAll(PDO::FETCH_COLUMN);
    unset($g);
    $labels=[];
    foreach(cms_permission_catalog() as $key=>$unused) $labels[$key]=cms_access_permission_label($key);
    return ['roles'=>$roles,'groups'=>$groups,'permissions'=>$labels,'role_options'=>array_column($roles,'title','role_id'),'group_options'=>array_column($groups,'title','group_id')];
}
