<?php
require_once __DIR__.'/api.php';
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
function cms_project_account_id($id): string {
    if (!is_string($id)||!preg_match('/^[0-9a-f]{32}$/D',$id)) throw new InvalidArgumentException('Invalid project identity.');
    return $id;
}
function cms_project_account_form(array $post): array {
    $op=$post['operation']??null;
    if (($post['act']??null)!=='project_action'||($post['complete']??null)!=='1'||!is_string($op)||
        !in_array($op,cms_project_account_operations(),true))
        throw new InvalidArgumentException('Invalid or incomplete project form.');
    $fields=cms_project_api_definitions()[$op]['fields'];
    $allowed=array_fill_keys(['act','operation','csrf','complete'],true)+$fields;
    if (cms_project_account_confirmation($op)) {
        $allowed['confirm']=true;
        if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Project confirmation required.');
    }
    if (array_diff_key($post,$allowed)) throw new InvalidArgumentException('Unknown project form field.');
    $input=[];
    foreach($fields as $key=>$type) {
        $v=$post[$key]??null;
        if ($type==='positive') {
            if (!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v)||
                ($v=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)
                throw new InvalidArgumentException('Invalid project revision or account.');
        } elseif ($type==='boolean') {
            if (!in_array($v,['0','1'],true)) throw new InvalidArgumentException('Invalid project response.');
            $v=$v==='1';
        } elseif (is_array($type)) {
            // An empty checkbox set is valid only when the end-of-form marker
            // was received. Truncated forms are rejected, not partly applied.
            $v??=[];
        } elseif (!is_string($v)) throw new InvalidArgumentException('Missing project text field.');
        $input[$key]=$key==='group_id'?cms_project_account_id($v):$v;
    }
    return ['operation'=>$op,'input'=>cms_core_api_input($op,$input)];
}
function cms_project_account_submit(array $post,CmsCoreApiContext $context): array {
    $form=cms_project_account_form($post);
    return cms_core_api_call($form['operation'],$form['input'],$context,1);
}
function cms_project_account_read(array $query,CmsCoreApiContext $context): array {
    $selected='';
    if (isset($query['group'])) $selected=cms_project_account_id($query['group']);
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
