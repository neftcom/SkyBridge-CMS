<?php
// Declarative, private profile sections. Modules export only typed account
// reads; neither a manifest nor a result may name a renderer or supply HTML.
function cms_profile_section_result_spec(): array {
    return ['items'=>['$list'=>['label'=>'string','value'=>'string','href'=>'string']]];
}
function cms_profile_module_sections_validate(array $package,$sections): array {
    if (cms_core_package($package['id'])||!in_array('users',$package['uses'],true)||
        !in_array('modules',$package['uses'],true)||!is_array($sections)||!$sections||array_is_list($sections))
        throw new InvalidArgumentException('Invalid private profile section provider.');
    $seen=[];
    foreach($sections as $id=>$section) {
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$id)||!is_array($section)||
            array_diff(array_keys($section),['title','operation','version'])||count($section)!==3||
            !is_string($section['title']??null)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$section['title'])||
            !is_string($section['operation']??null)||!is_int($section['version']??null))
            throw new InvalidArgumentException('Invalid private profile section declaration.');
        $op=$section['operation'];$spec=$package['provides_operations'][$op]??null;
        if (isset($seen[$op])||!$spec||$spec['version']!==$section['version']||
            $spec['effect']!=='read'||$spec['access']!=='account'||$spec['fields']!==[]||$spec['required']!==[]||
            $spec['result']!=cms_profile_section_result_spec())
            throw new InvalidArgumentException('Profile section requires a parameterless typed account read.');
        $seen[$op]=true;
    }
    return $sections;
}
function cms_profile_section_href(string $href): bool {
    if ($href==='') return true;
    if (!preg_match('//u',$href)||preg_match('/[\x00-\x20\x7f\\\\]/',$href)) return false;
    // Local links are same-origin absolute paths, never protocol-relative.
    if ($href[0]==='/') return !str_starts_with($href,'//');
    if (!str_starts_with($href,'https://')||filter_var($href,FILTER_VALIDATE_URL)===false) return false;
    $parts=parse_url($href);
    return is_array($parts)&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass']);
}
function cms_profile_section_items(array $items): array {
    if (!array_is_list($items)) throw new InvalidArgumentException('Invalid profile items.');
    foreach($items as $item) {
        if (!is_array($item)||!cms_core_api_type($item,['label'=>'string','value'=>'string','href'=>'string'])||
            trim($item['label'])===''||!preg_match('//u',$item['label'])||!preg_match('//u',$item['value'])||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$item['label'].$item['value'])||
            !cms_profile_section_href($item['href']))
            throw new InvalidArgumentException('Invalid profile section item.');
    }
    return $items;
}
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
// Read all sections through one existing API graph, one live session and one
// SQLite read snapshot. Optional failed providers cannot hide the core section.
// No public-profile projection is registered here.
function cms_profile_sections_read(CmsCoreApiContext $context): array {
    $requests=['project.groups.mine'=>[[]]];$providers=[];
    foreach(cms_module_discovery()['packages'] as $id=>$package) foreach($package['profile_sections']??[] as $name=>$spec) {
        $op='module.'.$id.'.'.$spec['operation'];
        $requests[$op]=[[]];$providers[$op]=[$id,$name,$spec['title']];
    }
    $plan=cms_core_api_read_plan($requests,$context);
    if (isset($plan['failed']['project.groups.mine'])) throw $plan['failed']['project.groups.mine'];
    $groups=$plan['results']['project.groups.mine'][0]['groups'];
    $sections=[['id'=>'core.projects','title'=>cms_t('project_groups'),'items'=>cms_profile_project_items($groups)]];
    foreach($providers as $op=>[$id,$name,$title]) {
        if (!isset($plan['results'][$op])) continue; // disabled, denied or unavailable
        try {
            $items=cms_profile_section_items($plan['results'][$op][0]['items']);
            if ($items) $sections[]=['id'=>'module.'.$id.'.'.$name,'title'=>cms_mt($id,$title,$id),'items'=>$items];
        } catch(InvalidArgumentException $e) {continue;} // fail closed; no raw provider error
    }
    return $sections;
}
