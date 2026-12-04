<?php
// Core-owned account API operations. The dispatcher supplies the live actor,
// existing browser POST/CSRF/HTTPS authorization and owned transaction.
function cms_project_api_definitions(): array {
    return [
        'project.groups.mine'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'List current account memberships and invitations.','required'=>[],'fields'=>[],'result'=>['groups'=>'array','can_create'=>'boolean'],'handler'=>'cms_core_api_project_groups_mine'],
        'project.group.admin'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'Read an authorized group administration model.','required'=>['group_id'],'fields'=>['group_id'=>'string'],'result'=>['model'=>'array'],'handler'=>'cms_core_api_project_group_admin'],
        'project.group.create'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Create a project under an explicit site permission.','required'=>['title','visibility'],'fields'=>['title'=>'string','visibility'=>'string'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_group_create'],
        'project.group.metadata'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Update project metadata at its revision.','required'=>['group_id','revision','title','visibility'],'fields'=>['group_id'=>'string','revision'=>'positive','title'=>'string','visibility'=>'string'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_group_metadata'],
        'project.role.save'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Create or update a locally scoped role.','required'=>['group_id','revision','role_id','title','permissions'],'fields'=>['group_id'=>'string','revision'=>'positive','role_id'=>'string','title'=>'string','permissions'=>['$list'=>'string']],'result'=>['group_id'=>'string','revision'=>'positive','role_id'=>'string'],'handler'=>'cms_core_api_project_role_save'],
        'project.role.delete'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Delete a role within the current delegation ceiling.','required'=>['group_id','revision','role_id'],'fields'=>['group_id'=>'string','revision'=>'positive','role_id'=>'string'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_role_delete'],
        'project.member.invite'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Invite an account with locally scoped role assignments.','required'=>['group_id','revision','account_id','roles'],'fields'=>['group_id'=>'string','revision'=>'positive','account_id'=>'positive','roles'=>['$list'=>'string']],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_invite'],
        'project.member.reply'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Accept or decline the current account invitation.','required'=>['group_id','revision','accept'],'fields'=>['group_id'=>'string','revision'=>'positive','accept'=>'boolean'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_reply'],
        'project.member.roles'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Replace local role assignments at the project revision.','required'=>['group_id','revision','account_id','roles'],'fields'=>['group_id'=>'string','revision'=>'positive','account_id'=>'positive','roles'=>['$list'=>'string']],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_roles'],
        'project.member.remove'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Remove an authorized member or leave a project.','required'=>['group_id','revision','account_id'],'fields'=>['group_id'=>'string','revision'=>'positive','account_id'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_remove'],
        'project.owner.offer'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Offer ownership to an active participant.','required'=>['group_id','revision','account_id'],'fields'=>['group_id'=>'string','revision'=>'positive','account_id'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_owner_offer'],
        'project.owner.reply'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Accept or decline an ownership offer.','required'=>['group_id','revision','accept'],'fields'=>['group_id'=>'string','revision'=>'positive','accept'=>'boolean'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_owner_reply'],
        'project.group.archive'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Archive a project without deleting data.','required'=>['group_id','revision'],'fields'=>['group_id'=>'string','revision'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_group_archive'],
        'project.group.restore'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Restore an archived project with its recorded owner.','required'=>['group_id','revision'],'fields'=>['group_id'=>'string','revision'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_group_restore'],
        'project.member.invite_login'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Invite a verified account by exact login without a global directory.','required'=>['group_id','revision','login','roles'],'fields'=>['group_id'=>'string','revision'=>'positive','login'=>'string','roles'=>['$list'=>'string']],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_invite_login'],
        'project.member.leave'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Leave the project as the current account.','required'=>['group_id','revision'],'fields'=>['group_id'=>'string','revision'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_member_leave'],
        'project.owner.cancel'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Cancel the current project ownership offer.','required'=>['group_id','revision'],'fields'=>['group_id'=>'string','revision'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_owner_cancel'],
        'project.group.detach'=>['service'=>'access','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Explicitly release ownership of an archived project.','required'=>['group_id','revision'],'fields'=>['group_id'=>'string','revision'=>'positive'],'result'=>['group_id'=>'string','revision'=>'positive'],'handler'=>'cms_core_api_project_group_detach'],
    ];
}
function cms_project_api_guard(CmsCoreApiContext $context,?PDO $db,?int $actor,bool $write): void {
    if ($db===null||$actor===null||$context->database()!==$db||$context->isBackground()||
        ($GLOBALS['cms_host']['origin']??null)!==$context->origin()||($write&&!$db->inTransaction()))
        throw new DomainException('Project API context denied.');
    require_once __DIR__.'/project-groups.php';
}
function cms_core_api_project_groups_mine(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,false);
    return ['groups'=>cms_project_my_groups($db,$actor),'can_create'=>cms_access_allowed($db,$actor,'project.create')];
}
function cms_core_api_project_group_admin(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,false);
    return ['model'=>cms_project_admin_model($db,$input['group_id'],$actor)];
}
function cms_core_api_project_group_create(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_create_inside($db,$actor,$input['title'],$input['visibility']);
}
function cms_core_api_project_group_metadata(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_metadata_inside($db,$actor,$input['group_id'],$input['revision'],$input['title'],$input['visibility']);
}
function cms_core_api_project_role_save(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_role_save_inside($db,$actor,$input['group_id'],$input['revision'],$input['role_id'],$input['title'],$input['permissions']);
}
function cms_core_api_project_role_delete(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_role_delete_inside($db,$actor,$input['group_id'],$input['revision'],$input['role_id']);
}
function cms_core_api_project_member_invite(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_invite_inside($db,$actor,$input['group_id'],$input['revision'],$input['account_id'],$input['roles']);
}
function cms_core_api_project_member_reply(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_reply_inside($db,$actor,$input['group_id'],$input['revision'],$input['accept']);
}
function cms_core_api_project_member_roles(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_member_roles_inside($db,$actor,$input['group_id'],$input['revision'],$input['account_id'],$input['roles']);
}
function cms_core_api_project_member_remove(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_member_remove_inside($db,$actor,$input['group_id'],$input['revision'],$input['account_id']);
}
function cms_core_api_project_owner_offer(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_owner_offer_inside($db,$actor,$input['group_id'],$input['revision'],$input['account_id']);
}
function cms_core_api_project_owner_reply(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_owner_reply_inside($db,$actor,$input['group_id'],$input['revision'],$input['accept']);
}
function cms_core_api_project_group_archive(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_archive_inside($db,$actor,$input['group_id'],$input['revision']);
}
function cms_core_api_project_group_restore(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_restore_inside($db,$actor,$input['group_id'],$input['revision']);
}
function cms_core_api_project_group_detach(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_archive_detach_inside($db,$actor,$input['group_id'],$input['revision']);
}

function cms_core_api_project_member_invite_login(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_invite_login_inside($db,$actor,$input['group_id'],$input['revision'],$input['login'],$input['roles']);
}
function cms_core_api_project_member_leave(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_leave_inside($db,$actor,$input['group_id'],$input['revision']);
}
function cms_core_api_project_owner_cancel(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_project_api_guard($context,$db,$actor,true);
    return cms_project_owner_cancel_inside($db,$actor,$input['group_id'],$input['revision']);
}
