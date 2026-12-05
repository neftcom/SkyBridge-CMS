<?php
// The theme renders only the authorized account model; it does not query the
// database, discover accounts or grant permissions.
$projects=$vm['projects'];
if ($projects===null): ?>
<p><?=cms_h(cms_t('unavailable'))?></p>
<?php else:
$open=static function(string $operation,array $fields=[]) use($vm): void {
    $query=['tab'=>'projects'];if (isset($fields['group_id'])) $query['group']=$fields['group_id'];
    echo '<form class="base-form base-account-form" method="post" action="'.cms_h(cms_local_path('/account.php?'.http_build_query($query))).'">';
    echo cms_field_hidden(['act'=>'project_action','operation'=>$operation,'csrf'=>$vm['csrf']]+$fields);
};
$close=static function(): void {echo cms_field_hidden(['complete'=>'1']).'</form>';};
$button=static function(string $label): void {echo '<button type="submit">'.cms_h(cms_t($label)).'</button>';};
$confirm=static function(): void {
    echo '<label><input type="checkbox" name="confirm" value="1" required> '.cms_h(cms_t('project_confirm')).'</label>';
};
$visibility=static function(string $value): void {
    echo '<label>'.cms_h(cms_t('project_visibility')).'<select name="visibility">';
    foreach(['private'=>'project_private','public'=>'project_public'] as $v=>$label)
        echo '<option value="'.$v.'"'.($v===$value?' selected':'').'>'.cms_h(cms_t($label)).'</option>';
    echo '</select></label>';
};
$checks=static function(string $name,array $options,array $selected): void {
    foreach($options as $value=>$label) echo '<label><input type="checkbox" name="'.cms_h($name).'[]" value="'.cms_h($value).'"'.
        (in_array($value,$selected,true)?' checked':'').'> '.cms_h($label).'</label>';
};
$reply=static function(string $operation,array $fields) use($open,$close): void {
    $open($operation,$fields);
    echo '<div class="base-account-actions"><button name="accept" value="1" type="submit">'.cms_h(cms_t('project_accept')).'</button>';
    echo '<button name="accept" value="0" type="submit">'.cms_h(cms_t('project_decline')).'</button></div>';
    $close();
};
$selected=$projects['selected'];$admin=$projects['admin'];
?>
<section class="base-account-card" aria-label="<?=cms_h(cms_t('project_groups'))?>">
<h2><?=cms_h(cms_t('project_groups'))?></h2>
<?php if(!$projects['groups']): ?><p><?=cms_h(cms_t('project_empty'))?></p><?php else: ?>
<ul class="base-account-links">
<?php foreach($projects['groups'] as $g): ?>
<li><a href="<?=cms_h(cms_local_path('/account.php?'.http_build_query(['tab'=>'projects','group'=>$g['group_id']])))?>"<?=($selected['group_id']??null)===$g['group_id']?' aria-current="true"':''?>><?=cms_h($g['title'])?></a>
<span class="base-account-note"> · <?=cms_h(cms_profile_project_status($g))?><?php if($g['roles']): ?> · <?=cms_h(implode(', ',array_column($g['roles'],'title')))?><?php endif; ?></span></li>
<?php endforeach; ?>
</ul><?php endif; ?>
<?php if ($projects['can_create']): ?>
<details><summary><?=cms_h(cms_t('project_create'))?></summary>
<?php $open('project.group.create'); ?>
<label><?=cms_h(cms_t('name'))?><input name="title" placeholder="<?=cms_h(cms_t('project_name_example'))?>" required></label>
<?php $visibility('private'); ?><p class="base-account-note"><?=cms_h(cms_t('project_visibility_help'))?></p>
<?php $button('project_create');$close(); ?>
</details><?php endif; ?>
</section>
<?php if ($selected!==null):
$ref=['group_id'=>$selected['group_id'],'revision'=>(int)$selected['revision']];
?>
<section class="base-account-card">
<h2><?=cms_h($selected['title'])?></h2>
<?php if ($selected['state']==='active'&&$selected['membership']==='active'): ?><p><a href="<?=cms_h(cms_local_path('/account.php?tab=files'))?>"><?=cms_h(cms_t('workspace_title'))?></a></p><?php endif; ?>
<p><?=cms_h(cms_profile_project_status($selected))?> · <?=cms_h(cms_t($selected['visibility']==='public'?'project_public':'project_private'))?></p>
<?php if ($selected['roles']): ?><p><?=cms_h(cms_t('roles'))?>: <?=cms_h(implode(', ',array_column($selected['roles'],'title')))?></p><?php endif; ?>
<?php if(!empty($projects['ui_surfaces'])) {require_once dirname(__DIR__).'/common/surfaces.php';base_minimal_object_surfaces($projects['ui_surfaces'],'project-'.$selected['group_id']);} ?>
<?php if ($selected['state']==='archived'): ?>
    <?php if ($selected['is_owner']):
        $open('project.group.restore',$ref);$button('project_restore');$close();
        $open('project.group.detach',$ref); ?>
        <p><?=cms_h(cms_t('project_detach_help'))?></p>
        <?php $confirm();$button('project_detach');$close();
    else:
        $open('project.member.leave',$ref);$confirm();$button('project_leave');$close();
    endif; ?>
<?php elseif ($selected['membership']==='invited'): ?>
<p><?=cms_h(cms_t('project_invitation_help'))?></p>
<?php $reply('project.member.reply',$ref); ?>
<?php else: ?>
    <?php if ($selected['owner_offer']!==null): ?>
    <p><?=cms_h(cms_t('project_owner_offer_help'))?></p>
    <?php $reply('project.owner.reply',$ref); ?>
    <?php endif; ?>
    <?php if (!$selected['is_owner']):
        $open('project.member.leave',$ref);$confirm();$button('project_leave');$close();
    endif; ?>
<?php endif; ?>
</section>
<?php if ($admin!==null):
$roleOptions=[];$roleTitles=[];
foreach($admin['roles'] as $role) {
    $roleTitles[$role['role_id']]=$role['title'];
    if ($role['assignable']) $roleOptions[$role['role_id']]=$role['title'];
}
$permissions=[];foreach($admin['grants'] as $p) $permissions[$p]=cms_project_permission_label($p);
?>
<?php if ($admin['is_owner']): ?>
<section class="base-account-card">
<h2><?=cms_h(cms_t('project_settings'))?></h2>
<?php if ($admin['owner_offer']!==null): ?>
<p><?=cms_h(cms_t('project_owner_offer_pending'))?>: <?=cms_h($admin['owner_offer']['login'])?></p>
<?php $open('project.owner.cancel',$ref);$button('project_owner_cancel');$close();endif; ?>
<?php $open('project.group.metadata',$ref); ?>
<label><?=cms_h(cms_t('name'))?><input name="title" value="<?=cms_h($selected['title'])?>" required></label>
<?php $visibility($selected['visibility']); ?>
<p class="base-account-note"><?=cms_h(cms_t('project_visibility_help'))?></p>
<?php $button('save');$close();$open('project.group.archive',$ref); ?>
<p><?=cms_h(cms_t('project_archive_help'))?></p><?php $confirm();$button('project_archive');$close(); ?>
</section>
<?php endif; ?>
<section class="base-account-card">
<h2><?=cms_h(cms_t('roles'))?></h2>
<p class="base-account-note"><?=cms_h(cms_t('project_roles_help'))?></p>
<p class="base-account-note"><?=cms_h(cms_t('project_resource_rights_help'))?></p>
<?php foreach($admin['roles'] as $role): ?>
<details><summary><?=cms_h($role['title'])?></summary>
<?php if ($role['editable']):
    $roleRef=$ref+['role_id'=>$role['role_id']];$open('project.role.save',$roleRef); ?>
<label><?=cms_h(cms_t('name'))?><input name="title" value="<?=cms_h($role['title'])?>" required></label>
<fieldset><legend><?=cms_h(cms_t('project_permissions'))?></legend><?php $checks('permissions',$permissions,$role['permissions']); ?></fieldset>
<?php $button('save');$close();$open('project.role.delete',$roleRef);$confirm();$button('project_role_delete');$close(); ?>
<?php else: ?>
<p><?=cms_h($role['permissions']?implode(', ',array_map('cms_project_permission_label',$role['permissions'])):cms_t('project_no_permissions'))?></p>
<?php endif; ?>
</details>
<?php endforeach; ?>
<?php if ($admin['can_create_role']): ?>
<details><summary><?=cms_h(cms_t('project_role_create'))?></summary>
<?php $open('project.role.save',$ref+['role_id'=>'']); ?>
<label><?=cms_h(cms_t('name'))?><input name="title" placeholder="<?=cms_h(cms_t('project_role_example'))?>" required></label>
<fieldset><legend><?=cms_h(cms_t('project_permissions'))?></legend><?php $checks('permissions',$permissions,[]); ?></fieldset>
<?php $button('project_role_create');$close(); ?>
</details><?php endif; ?>
</section>
<section class="base-account-card">
<h2><?=cms_h(cms_t('project_members'))?></h2>
<?php foreach($admin['members'] as $member):
    $account=(int)$member['account_id'];$memberRef=$ref+['account_id'=>$account];
    $isOwner=$account===(int)$admin['group']['owner_account_id']; ?>
<details><summary><?=cms_h($member['login'])?> · <?=cms_h(cms_t($isOwner?'project_owner':($member['state']==='invited'?'project_invited':'project_active')))?></summary>
<p><?=cms_h(cms_t('roles'))?>: <?=cms_h(implode(', ',array_map(static fn(string $id)=>$roleTitles[$id],$member['roles']))?:cms_t('project_no_roles'))?></p>
<?php if ($member['manageable']):
    $open('project.member.roles',$memberRef); ?>
<fieldset><legend><?=cms_h(cms_t('roles'))?></legend><?php $checks('roles',$roleOptions,$member['roles']); ?></fieldset>
<?php $button('save');$close();$open('project.member.remove',$memberRef);$confirm();$button('project_remove_member');$close(); ?>
<?php endif; ?>
<?php if ($member['can_offer']): $open('project.owner.offer',$memberRef); ?>
<p><?=cms_h(cms_t('project_transfer_help'))?></p><?php $button('project_transfer');$close();endif; ?>
</details>
<?php endforeach; ?>
<?php if ($admin['can_invite']): ?>
<details><summary><?=cms_h(cms_t('project_invite'))?></summary>
<?php $open('project.member.invite_login',$ref); ?>
<label><?=cms_h(cms_t('username'))?><input name="login" placeholder="<?=cms_h(cms_t('project_login_example'))?>" autocomplete="off" required></label>
<?php if ($roleOptions): ?><fieldset><legend><?=cms_h(cms_t('roles'))?></legend><?php $checks('roles',$roleOptions,[]); ?></fieldset><?php endif; ?>
<?php $button('project_invite');$close(); ?>
</details>
<?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
