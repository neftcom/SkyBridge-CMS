<?php
require_once __DIR__.'/ui-surface-contract.php';
// The established profile shorthand uses the same declaration validator,
// item policy, placement store and read planner as every other surface.
function cms_profile_section_result_spec(): array {return cms_ui_surface_result_spec();}
function cms_profile_module_sections_validate(array $package,$sections): array {
    if (!is_array($sections)||!$sections||array_is_list($sections)) throw new InvalidArgumentException('Invalid private profile section provider.');
    $seen=[];
    foreach($sections as $id=>$section) {
        if (!is_array($section)||count($section)!==3||array_diff(array_keys($section),['title','operation','version']))
            throw new InvalidArgumentException('Invalid private profile section declaration.');
        cms_ui_surface_validate_spec($package,$id,$section+['context'=>'profile','zones'=>['section']]);
        if (isset($seen[$section['operation']])) throw new InvalidArgumentException('Duplicate profile operation.');
        $seen[$section['operation']]=true;
    }
    return $sections;
}
function cms_profile_section_href(string $href): bool {return cms_ui_surface_href($href);}
function cms_profile_section_items(array $items): array {return cms_ui_surface_items($items);}
function cms_profile_project_status(array $group): string {
    if ($group['state']==='archived') return cms_t('project_archived');
    if ($group['membership']==='invited') return cms_t('project_invited');
    if ($group['is_owner']) return cms_t('project_owner');
    return cms_t('project_active');
}
function cms_profile_project_items(array $groups): array {
    $out=[];
    foreach($groups as $g) {
        $parts=[cms_profile_project_status($g),...array_column($g['roles'],'title')];
        $out[]=['label'=>$g['title'],'value'=>implode(' · ',$parts),
            'href'=>cms_local_path('/account.php?'.http_build_query(['tab'=>'projects','group'=>$g['group_id']]))];
    }
    return $out;
}
function cms_profile_surface_model(CmsCoreApiContext $context): array {
    require_once __DIR__.'/ui-surfaces.php';
    $db=$context->database()??throw new DomainException('Account context required.');
    $plan=cms_ui_surface_read($db,$context,['profile'=>['input'=>[],'public'=>false]],null,
        ['core_projects'=>['read'=>['operation'=>'project.groups.mine','input'=>[]]]]);
    if (isset($plan['failed']['core_projects'])) throw $plan['failed']['core_projects'];
    $groups=$plan['results']['core_projects']['read']['groups'];
    $sections=$plan['zones']['profile']??[];
    $sections['section']=[['id'=>'core.projects','title'=>cms_t('project_groups'),'items'=>cms_profile_project_items($groups)],...($sections['section']??[])];
    return $sections;
}
function cms_profile_sections_read(CmsCoreApiContext $context): array {return cms_profile_surface_model($context)['section'];}
