<?php
require_once __DIR__.'/access.php';
// Only the core administration controller can change grants. A module manifest
// declares permission names, never roles, grants or memberships.
function cms_access_admin_require(): void {
    if (!defined('DR')||realpath($_SERVER['SCRIPT_FILENAME']??'')!==DR.'/vid/core.php'||($GLOBALS['status']??'')!=='admin') throw new DomainException('Access administration is reserved for the core.');
    sps_admin_post();
}
// The same core role writer and revision guard own the guest policy.
function cms_access_public_features_save(array $post): void {
    cms_access_admin_require();
    if(($post['complete']??null)!=='1')throw new InvalidArgumentException('Incomplete permissions form.');
    $rev=cms_access_number($post['revision']??null);
    $grants=cms_access_list($post['permissions']??[],cms_public_feature_catalog());
    cms_transaction(cms_db(),static fn(PDO $db)=>cms_access_named_role_save_inside(
        $db,null,CMS_PUBLIC_FEATURE_ROLE,'Public features',$rev,$grants));
}
function cms_access_role_save(array $post): void {
    cms_access_admin_require();
    $id=cms_access_key($post['role_id']??null);$title=cms_access_title($post['title']??null);
    $rev=cms_access_number($post['revision']??0);
    $grants=cms_access_list($post['permissions']??[],cms_permission_catalog());
    cms_transaction(cms_db(),static function(PDO $db) use($id,$title,$rev,$grants) {
        cms_access_named_role_save_inside($db,null,$id,$title,$rev,$grants);
        cms_session_revoke($db,'role',[$id]);
    });
}
function cms_access_group_save(array $post): void {
    cms_access_admin_require();
    $id=cms_access_key($post['group_id']??null);$title=cms_access_title($post['title']??null);
    $rev=cms_access_number($post['revision']??0);$quota=cms_access_number($post['quota_bytes']??0);
    cms_transaction(cms_db(),static function(PDO $db) use($post,$id,$title,$rev,$quota) {
        $roles=cms_access_list($post['roles']??[],array_fill_keys(array_column(cms_access_role_catalog($db),'role_id'),true));
        if (!$rev) cms_group_record_create_inside($db,'site',$id,$title,$quota);
        else cms_group_record_update_inside($db,'site',$id,['title'=>$title,'quota_bytes'=>$quota],$rev,true);
        cms_access_relation_replace_inside($db,'site.group.roles',[$id],$roles);
        cms_session_revoke($db,'group',[$id]);
    });
}
function cms_access_delete(string $kind,array $post): void {
    cms_access_admin_require();
    if (!in_array($kind,['role','group'],true)) throw new InvalidArgumentException('Invalid kind.');
    $key=$kind.'_id';$id=cms_access_key($post[$key]??null);$rev=cms_access_number($post['revision']??0);
    if (($kind==='role'&&$id==='member')||($kind==='group'&&$id==='members')) throw new DomainException('The default membership cannot be deleted.');
    if ($kind==='role') {
        cms_transaction(cms_db(),static fn(PDO $db)=>cms_access_named_role_delete_inside($db,null,$id,$rev));return;
    }
    cms_transaction(cms_db(),static fn(PDO $db)=>cms_group_record_delete_inside($db,'site',$id,$rev));
}
function cms_access_assign(array $post): void {
    cms_access_admin_require();
    $id=cms_access_number($post['account_id']??null);$rev=cms_access_number($post['revision']??null);
    cms_transaction(cms_db(),static function(PDO $db) use($post,$id,$rev) {
        if (cms_access_owner($db,$id)) throw new DomainException('Owner permissions are managed by the core.');
        $groups=cms_access_list($post['groups']??[],array_fill_keys(array_column(cms_access_group_catalog($db,'site'),'group_id'),true));
        $roles=cms_access_list($post['roles']??[],array_fill_keys(array_column(cms_access_role_catalog($db),'role_id'),true));
        if (cms_query($db,'UPDATE core_accounts SET revision=revision+1 WHERE id=? AND revision=?',[$id,$rev])->rowCount()!==1)
            throw new DomainException('Account changed.');
        cms_access_relation_replace_inside($db,'site.account.groups',[$id],$groups);
        cms_access_relation_replace_inside($db,'site.account.roles',[$id],$roles);
        cms_session_revoke($db,'account',[$id]);
    });
}
function cms_access_model(): array {return cms_access_model_read(cms_db());}
function cms_access_model_read(PDO $db): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_access_model_read($db));
    $roles=cms_access_roles_with_permissions($db);
    $groups=cms_access_group_catalog($db,'site');
    $members=cms_access_relation_map($db,'site.group.roles',[]);
    foreach($groups as &$g) $g['roles']=$members[$g['group_id']]??[];
    unset($g);
    $labels=[];
    foreach(cms_permission_catalog() as $key=>$unused) $labels[$key]=cms_access_permission_label($key);
    $public=cms_public_feature_policy($db);
    $public['options']=array_intersect_key($labels,cms_public_feature_catalog());
    return ['roles'=>$roles,'groups'=>$groups,'permissions'=>$labels,'role_options'=>array_column($roles,'title','role_id'),
        'group_options'=>array_column($groups,'title','group_id'),'public_features'=>$public];
}

// Called only in the core-owned account transaction. The first activation
// snapshots the effective role policy; later role changes do not alter it.
function cms_access_individual_mode_inside(PDO $db,int $id,bool $enabled): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    if (cms_access_owner($db,$id)||cms_query($db,'SELECT 1 FROM core_accounts WHERE id=?',[$id])->fetchColumn()===false)
        throw new DomainException('Unknown or protected account.');
    if (!$enabled) {
        cms_query($db,'DELETE FROM core_account_individual WHERE account_id=?',[$id]);return;
    }
    if (cms_access_individual_enabled($db,$id)) return;
    require_once __DIR__.'/content-access.php';
    $grants=cms_access_role_grants($db,$id);$scopes=[];
    foreach(cms_content_access_effective_all($db,$id) as $key=>$mask) if ($mask&32) $scopes[$key]=$mask;
    cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$id]);
    cms_access_relation_replace_inside($db,'site.account.individual',[$id],$grants);
    foreach($scopes as $key=>$mask) cms_query($db,'INSERT INTO core_account_individual_scopes(account_id,type_key,permissions) VALUES(?,?,?)',[$id,$key,$mask]);
}
function cms_access_individual_admin(array $post): int {
    cms_access_admin_require();
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete permissions form.');
    $id=cms_access_number($post['account_id']??null);$rev=cms_access_number($post['revision']??null);
    require_once __DIR__.'/content-access.php';
    return cms_transaction(cms_db(),static function(PDO $db) use($post,$id,$rev) {
        if (cms_access_owner($db,$id)) throw new DomainException('Owner permissions are managed by the core.');
        if (cms_query($db,'UPDATE core_accounts SET revision=revision+1 WHERE id=? AND revision=?',[$id,$rev])->rowCount()!==1)
            throw new DomainException('Account changed.');
        $action=$post['act']??null;
        if ($action==='individual_mode') {
            if (isset($post['enabled'])&&$post['enabled']!=='1') throw new InvalidArgumentException('Invalid permissions mode.');
            cms_access_individual_mode_inside($db,$id,isset($post['enabled']));
        } else {
            if (!cms_access_individual_enabled($db,$id)) throw new DomainException('Individual permissions are not enabled.');
            if ($action==='individual_global') {
                $grants=cms_access_list($post['permissions']??[],cms_permission_catalog());
                cms_access_relation_replace_inside($db,'site.account.individual',[$id],$grants);
            } elseif ($action==='individual_scope') {
                $key=$post['type_key']??null;
                if (!is_string($key)||cms_query($db,'SELECT 1 FROM core_content_access WHERE type_key=?',[$key])->fetchColumn()===false)
                    throw new InvalidArgumentException('Unknown structure.');
                $mask=cms_content_access_mask($post['permissions']??[]);if (!($mask&32)) $mask=0;
                cms_query($db,'INSERT INTO core_account_individual_scopes(account_id,type_key,permissions) VALUES(?,?,?)
                    ON CONFLICT(account_id,type_key) DO UPDATE SET permissions=excluded.permissions',[$id,$key,$mask]);
            } else throw new InvalidArgumentException('Unknown individual permissions action.');
        }
        cms_session_revoke($db,'account',[$id]);return $id;
    });
}
function cms_access_individual_model(PDO $db,int $id): array {
    if (!cms_access_individual_enabled($db,$id)||cms_access_owner($db,$id)) throw new DomainException('Individual permissions are not enabled.');
    require_once __DIR__.'/content-access.php';
    require_once __DIR__.'/content.php';
    $grants=cms_access_relation_values($db,'site.account.individual',[$id]);
    $masks=array_column(cms_query($db,'SELECT type_key,permissions FROM core_account_individual_scopes WHERE account_id=?',[$id])->fetchAll(),'permissions','type_key');
    $scopes=[];
    foreach(cms_content_types($db) as $key=>$type) $scopes[$key]=['title'=>cms_content_type_title($type),'mask'=>(int)($masks[$key]??0)];
    return ['grants'=>$grants,'scopes'=>$scopes,'bits'=>cms_content_access_permissions()];
}
