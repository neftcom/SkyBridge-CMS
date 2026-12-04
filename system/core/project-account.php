<?php
require_once __DIR__.'/api-form.php';
require_once __DIR__.'/profile-sections.php';
// Browser form transport is not a new authorization path. Only these core
// operations are reachable; the shared API verifies session/CSRF/HTTPS/CAS.
function cms_project_account_operations(): array {
    return ['project.group.create','project.group.metadata','project.role.save','project.role.delete',
        'project.member.invite_login','project.member.reply','project.member.roles','project.member.remove','project.member.leave',
        'project.owner.offer','project.owner.reply','project.owner.cancel','project.group.archive','project.group.restore','project.group.detach'];
}
function cms_project_account_confirmation(string $op): bool {
    return in_array($op,['project.role.delete','project.member.remove','project.member.leave','project.group.archive','project.group.detach'],true);
}
function cms_project_account_form(array $post): array {
    $contract=cms_api_form_contract($post,'project_action',cms_project_account_operations());
    $op=$contract['operation'];$fields=$contract['fields'];
    cms_api_form_fields($post,$fields,[],cms_project_account_confirmation($op));
    $input=[];
    foreach($fields as $key=>$type) {
        $v=cms_api_form_value($post[$key]??null,$type);
        $input[$key]=$key==='group_id'?cms_api_form_id($v):$v;
    }
    return ['operation'=>$op,'input'=>cms_core_api_input($op,$input)];
}
function cms_project_account_submit(array $post,CmsCoreApiContext $context): array {
    $form=cms_project_account_form($post);
    return cms_core_api_call($form['operation'],$form['input'],$context,1);
}
function cms_project_account_read(array $query,CmsCoreApiContext $context): array {
    $selected='';
    if (isset($query['group'])) $selected=cms_api_form_id($query['group']);
    $requests=['project.groups.mine'=>[[]]];
    if ($selected!=='') $requests['project.group.admin']=[['group_id'=>$selected]];
    $plan=cms_core_api_read_plan($requests,$context);
    if (isset($plan['failed']['project.groups.mine'])) throw $plan['failed']['project.groups.mine'];
    $mine=$plan['results']['project.groups.mine'][0];$group=null;$admin=null;
    foreach($mine['groups'] as $row) if ($row['group_id']===$selected) {$group=$row;break;}
    if ($group===null&&$selected!=='') throw new DomainException('Project unavailable.');
    if ($group!==null&&$group['can_admin']) {
        if (isset($plan['failed']['project.group.admin'])) throw $plan['failed']['project.group.admin'];
        $admin=$plan['results']['project.group.admin'][0]['model'];
    }
    return $mine+['selected'=>$group,'admin'=>$admin];
}
function cms_project_permission_label(string $permission): string {
    return cms_t(str_replace('.','_',$permission));
}
