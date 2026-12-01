<?php
// The registry remains the source of membership; stable purpose keys are
// independent of the current UI language.
function sps_admin_module_group_key(string $id,string $group): string {
    return match($id) {
        'ai-chat','site-editor'=>'ai','news-digest'=>'publications','contact-inbox'=>'contacts','indexnow'=>'search',
        default=>['Ядро'=>'core','Материалы'=>'materials','Каналы и сервисы'=>'services','Устройство сайта'=>'structure'][$group]??'group-'.substr(hash('sha256',$group),0,16)
    };
}
function sps_admin_module_groups(array $registry): array {
    $labels=['ai'=>'core_ai_group','publications'=>'publications','contacts'=>'contacts','search'=>'search',
        'core'=>'services','materials'=>'groups_materials','services'=>'groups_services','structure'=>'groups_structure'];
    $groups=[];
    foreach($registry as $id=>$def) {
        if(!empty($def['internal'])||!empty($def['core']))continue;
        $key=sps_admin_module_group_key($id,$def['group']);
        $groups[$key]=isset($labels[$key])?cms_t($labels[$key]):$def['group'];
    }
    return array_intersect_key(array_replace(array_fill_keys(array_keys($labels),null),$groups),$groups);
}
function sps_admin_module_list_group($input,array $groups): string {
    return is_string($input)&&($input==='diagnostics'||isset($groups[$input]))?$input:'all';
}
function sps_admin_module_group_url(string $group): string {
    return 'modules.php'.($group==='all'?'':'?group='.rawurlencode($group));
}
function sps_admin_module_group_for(string $id,array $registry): string {
    $def=$registry[$id]??null;
    return $def&&!empty($def['group'])&&empty($def['core'])&&empty($def['internal'])?sps_admin_module_group_key($id,$def['group']):'all';
}
function sps_admin_module_list_context(array $registry,$input=null): array {
    $groups=sps_admin_module_groups($registry);
    $tabs=['all'=>[cms_t('all'),'modules.php']];
    foreach($groups as $key=>$label)$tabs[$key]=[$label,sps_admin_module_group_url($key)];
    $tabs['diagnostics']=[cms_t('settings_check'),sps_admin_module_group_url('diagnostics')];
    return ['title'=>cms_t('modules'),'tabs'=>$tabs,'active'=>sps_admin_module_list_group($input,$groups),'subtabs'=>[],'subactive'=>null,'quick'=>[]];
}
function sps_admin_module_list_rows(array $rows,string $group,string $filter='all',string $query=''): array {
    $fold=static fn(string $text)=>function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);
    $needle=$fold(trim($query));
    return array_filter($rows,static function($row) use($group,$filter,$needle,$fold) {
        if($row['internal']||($group!=='all'&&sps_admin_module_group_key($row['id'],$row['group'])!==$group))return false;
        $match=$filter==='all'||($filter==='problem'?!in_array($row['state'],['ready','off'],true):$row['state']===$filter);
        return $match&&($needle===''||str_contains($fold($row['title'].' '.$row['id']),$needle));
    });
}
// Paginate the combined, grouped list, not the database or module capacity.
function sps_admin_module_list_page(array $rows,array $groups,string $group,string $filter,string $query,int $page): array {
    $items=[];
    if($filter!=='problem')$rows=array_filter($rows,static fn($r)=>$r['installed']??true);
    $byGroup=[];
    foreach(sps_admin_module_list_rows($rows,$group,$filter,$query) as $key=>$row)
        $byGroup[sps_admin_module_group_key($row['id'],$row['group'])][$key]=$row;
    foreach($groups as $id=>$label) $items+=$byGroup[$id]??[];
    $pages=max(1,(int)ceil(count($items)/12));$page=max(1,min($page,$pages));
    return ['items'=>array_slice($items,($page-1)*12,12,true),'page'=>$page,'pages'=>$pages,'total'=>count($items)];
}

// Keep filters and page after a native POST; no request-provided redirect URL.
function sps_admin_module_return_params(array $input,array $groups,string $fallback='all'): array {
    $group=sps_admin_module_list_group($input['return_group']??$fallback,$groups);
    if($group==='diagnostics')$group='all';
    $filter=$input['return_state']??'all';
    if(!in_array($filter,['all','ready','off','problem'],true))$filter='all';
    $query=is_string($input['return_q']??null)?$input['return_q']:'';
    $page=max(1,filter_var($input['return_p']??1,FILTER_VALIDATE_INT)?:1);
    return ['return_group'=>$group,'return_state'=>$filter,'return_q'=>$query,'return_p'=>$page];
}
function sps_admin_module_return_url(array $input,array $groups,string $fallback='all'): string {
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
