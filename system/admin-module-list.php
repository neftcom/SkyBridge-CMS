<?php
require_once __DIR__.'/core/module-catalog.php';
require_once __DIR__.'/core/query-page.php';

function sps_admin_module_groups(): array {
    $groups=[];
    foreach (cms_module_group_ids() as $group) $groups[$group]=cms_module_group_label($group);
    return $groups;
}
function sps_admin_module_list_group($input,array $groups): string {
    return is_string($input)&&($input==='diagnostics'||isset($groups[$input]))?$input:cms_module_default_group();
}
function sps_admin_module_group_url(string $group): string {
    return 'modules.php?group='.rawurlencode($group);
}
function sps_admin_module_group_for(string $id,array $registry): string {
    $def=$registry[$id]??null;
    return in_array($def['group']??null,cms_module_group_ids(),true)?$def['group']:'other';
}
function sps_admin_module_list_context($input=null): array {
    $groups=sps_admin_module_groups();
    $tabs=[];
    foreach($groups as $key=>$label)$tabs[$key]=[$label,sps_admin_module_group_url($key)];
    $tabs['diagnostics']=[cms_t('module_zip_review'),sps_admin_module_group_url('diagnostics')];
    return ['title'=>cms_t('modules'),'tabs'=>$tabs,'active'=>sps_admin_module_list_group($input,$groups),'subtabs'=>[],'subactive'=>null,'quick'=>[]];
}
function sps_admin_module_list_rows(array $rows,string $group,string $filter='all',string $query=''): array {
    $fold=static fn(string $text)=>function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);
    $needle=$fold(trim($query));
    return array_filter($rows,static function($row) use($group,$filter,$needle,$fold) {
        if($row['internal']||($row['group']??null)!==$group)return false;
        $match=$filter==='all'||($filter==='problem'?!in_array($row['state'],['ready','off'],true):$row['state']===$filter);
        return $match&&($needle===''||str_contains($fold($row['title'].' '.$row['id']),$needle));
    });
}
// Pagination is local to the selected functional group.
function sps_admin_module_list_page(array $rows,string $group,string $filter,string $query,int $page): array {
    if($filter!=='problem')$rows=array_filter($rows,static fn($r)=>$r['installed']??true);
    $items=sps_admin_module_list_rows($rows,$group,$filter,$query);
    $result=cms_array_page($items,$page,12,true);
    return ['items'=>$result['items'],'page'=>$result['number'],'pages'=>$result['pages'],'total'=>$result['total']];
}

// Keep filters and page after a native POST; no request-provided redirect URL.
function sps_admin_module_return_params(array $input,array $groups,?string $fallback=null): array {
    $fallback=is_string($fallback)&&isset($groups[$fallback])?$fallback:cms_module_default_group();
    $selected=$input['return_group']??$fallback;
    $group=is_string($selected)&&isset($groups[$selected])?$selected:$fallback;
    $filter=$input['return_state']??'all';
    if(!in_array($filter,['all','ready','off','problem'],true))$filter='all';
    $query=is_string($input['return_q']??null)?$input['return_q']:'';
    $page=max(1,filter_var($input['return_p']??1,FILTER_VALIDATE_INT)?:1);
    return ['return_group'=>$group,'return_state'=>$filter,'return_q'=>$query,'return_p'=>$page];
}
function sps_admin_module_return_url(array $input,array $groups,?string $fallback=null): string {
    $p=sps_admin_module_return_params($input,$groups,$fallback);
    return 'modules.php?'.http_build_query(['group'=>$p['return_group'],'state'=>$p['return_state'],'q'=>$p['return_q'],'p'=>$p['return_p']]);
}
// Only callers supplying deployment-owned controller URLs may use this helper.
function sps_admin_module_context_href(string $url,array $params): string {
    if(!$params)return $url;
    // Avoid duplicating return keys already carried by a generated URL.
    $parts=explode('?',$url,2);parse_str($parts[1]??'',$query);
    return $parts[0].'?'.http_build_query(array_replace($query,$params),'','&',PHP_QUERY_RFC3986);
}
