<?php
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content.php';
require_once __DIR__.'/access-admin.php';

// The owner editor uses one scope contract. A local policy may only narrow
// the existing material rights; a delegated settings grant is not ACL admin.
function cms_access_editor_target(PDO $db,array $input): array {
    if (isset($input['placement_id'])&&$input['placement_id']!=='') {
        if (isset($input['ctype'])&&$input['ctype']!=='') throw new InvalidArgumentException('Choose one access scope.');
        $id=cms_content_revision($input['placement_id'],1);
        if (!cms_query($db,"SELECT 1 FROM core_page_blocks WHERE id=? AND module_id='@content'",[$id])->fetchColumn())
            throw new DomainException('Placement unavailable.');
        return ['placement',$id];
    }
    return ['type',cms_content_key($input['ctype']??null)];
}
function cms_content_access_admin_save(array $post): array {
    cms_access_admin_require();
    return cms_transaction(cms_db(),static fn(PDO $db)=>cms_access_editor_write_inside($db,$post));
}
function cms_access_editor_write_inside(PDO $db,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('ACL transaction required.');
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete access form.');
    [$kind,$id]=cms_access_editor_target($db,$post);[$prefix,$key]=cms_scoped_access_storage($kind);
    $local=$kind==='placement';$rev=cms_content_revision($post['revision']??null,$local?0:1);$op=$post['act']??null;
    if ($op==='save_default') {
        $role=$post['default_role']??null;
        if (!in_array($role,['reader','member','blocked'],true)) throw new InvalidArgumentException('Invalid default role.');
        $visibility=cms_content_access_visibility($post['visibility']??null);
        $mode=$local?($post['policy_mode']??null):'local';
        if (!in_array($mode,['local','inherit'],true)||(!$local&&isset($post['policy_mode']))) throw new InvalidArgumentException('Invalid policy mode.');
        if ($local&&$rev===0) {
            if (cms_query($db,"INSERT INTO core_placement_access(block_id,mode,visibility,default_role) VALUES(?,?,?,?) ON CONFLICT(block_id) DO NOTHING",[$id,$mode,$visibility,$role])->rowCount()!==1)
                throw new DomainException('Access policy changed. Reload the form.');
        } else {
            $set=$local?'mode=?,visibility=?,default_role=?':'visibility=?,default_role=?';
            $args=$local?[$mode,$visibility,$role,$id,$rev]:[$visibility,$role,$id,$rev];
            if (cms_query($db,"UPDATE {$prefix}_access SET $set,revision=revision+1 WHERE $key=? AND revision=?",$args)->rowCount()!==1)
                throw new DomainException('Access policy changed. Reload the form.');
        }
    } else {
        if (cms_query($db,"UPDATE {$prefix}_access SET revision=revision+1 WHERE $key=? AND revision=?".($local?" AND mode='local'":''),[$id,$rev])->rowCount()!==1)
            throw new DomainException('Access policy changed. Reload the form.');
        if ($op==='save_scope_role') {
            $role=cms_access_key($post['role_key']??null);
            $title=cms_plain_text($post['title']??null,4096);$mask=cms_content_access_mask($post['permissions']??[]);
            if (($role==='blocked'&&$mask!==0)||(in_array($role,['member','reader'],true)&&($mask&28)!==0))
                throw new InvalidArgumentException('Default roles cannot confer administrative rights.');
            cms_query($db,"INSERT INTO {$prefix}_roles($key,role_key,title,permissions) VALUES(?,?,?,?)
                ON CONFLICT($key,role_key) DO UPDATE SET title=excluded.title,permissions=excluded.permissions",[$id,$role,$title,$mask]);
        } elseif ($op==='assign_account'||$op==='assign_group') {
            $role=$post['role_key']??null;
            if (!is_string($role)) throw new InvalidArgumentException('Invalid role.');
            if ($role!==''&&!cms_query($db,"SELECT 1 FROM {$prefix}_roles WHERE $key=? AND role_key=?",[$id,$role])->fetchColumn())
                throw new InvalidArgumentException('Unknown role in this scope.');
            $account=$op==='assign_account';
            if ($account) {
                $login=cms_account_login($post['login']??null);
                $target=cms_query($db,'SELECT id FROM core_accounts WHERE login=?',[$login])->fetchColumn();
                if ($target===false||cms_access_owner($db,(int)$target)) throw new DomainException('Unknown or protected account.');
                $target=(int)$target;
            } else {
                $target=cms_access_key($post['group_id']??null);
                if (!cms_query($db,'SELECT 1 FROM core_groups WHERE group_id=?',[$target])->fetchColumn()) throw new DomainException('Unknown group.');
            }
            $table=$prefix.($account?'_account_roles':'_group_roles');$column=$account?'account_id':'group_id';
            cms_query($db,"DELETE FROM $table WHERE $key=? AND $column=?",[$id,$target]);
            if ($role!=='') cms_query($db,"INSERT INTO $table($key,$column,role_key) VALUES(?,?,?)",[$id,$target,$role]);
        } else throw new InvalidArgumentException('Unknown access action.');
    }
    return [$local?'placement_id':'ctype'=>$id];
}
function cms_content_access_admin_model(PDO $db,array $query): array {
    $types=cms_content_types($db);$placements=[];
    foreach($db->query("SELECT b.id,b.config_json,p.title FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id='@content' ORDER BY p.position,b.position,b.id") as $row) {
        $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $placements[(int)$row['id']]=html_entity_decode(strip_tags($row['title']),ENT_QUOTES|ENT_HTML5,'UTF-8').' · '.($c['title']??'').' #'.$row['id'];
    }
    $local=isset($query['placement_id'])&&$query['placement_id']!=='';
    if ($local) {[$kind,$id]=cms_access_editor_target($db,$query);}
    else {$kind='type';$id=$query['ctype']??'';$id=is_string($id)&&isset($types[$id])?$id:(array_key_first($types)??'');}
    $key=$local?'':$id;$placement=$local?$id:0;
    $out=compact('types','key','placements','placement','local');
    if ($id==='') return $out;
    [$prefix,$column]=cms_scoped_access_storage($kind);
    $policy=cms_query($db,"SELECT * FROM {$prefix}_access WHERE $column=?",[$id])->fetch();
    if (!$policy&&!$local) throw new DomainException('Unknown material type.');
    $policy=$policy?:['mode'=>'inherit','visibility'=>'assigned','default_role'=>'blocked','revision'=>0];
    $roles=cms_query($db,"SELECT * FROM {$prefix}_roles WHERE $column=? ORDER BY role_key",[$id])->fetchAll();
    if (!$roles&&$local) $roles=$db->query('SELECT * FROM core_content_role_templates ORDER BY role_key')->fetchAll();
    foreach($roles as &$r) {
        $r['label']=cms_content_access_label($r);
        $r['grants']=array_keys(array_filter(cms_content_access_permissions(),static fn($bit)=>((int)$r['permissions']&$bit)!==0));
    }
    unset($r);
    $labels=[];foreach(cms_content_access_permissions() as $p=>$bit) $labels[$p]=cms_t('scope_permission_'.$p);
    $groups=$db->query('SELECT group_id,title FROM core_groups ORDER BY group_id')->fetchAll();
    $assignments=cms_query($db,"SELECT ar.account_id,a.login,ar.role_key FROM {$prefix}_account_roles ar JOIN core_accounts a ON a.id=ar.account_id WHERE ar.$column=? ORDER BY a.login",[$id])->fetchAll();
    $groupAssignments=array_column(cms_query($db,"SELECT group_id,role_key FROM {$prefix}_group_roles WHERE $column=?",[$id])->fetchAll(),'role_key','group_id');
    return $out+compact('policy','roles','labels','groups','assignments','groupAssignments')+['options'=>array_column($roles,'label','role_key')];
}
