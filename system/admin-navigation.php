<?php
// One navigation policy for all admin modules and their technical views.
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/admin-news-tabs.php';
require_once __DIR__.'/site-profile.php';
require_once __DIR__.'/admin-module-list.php';
function sps_admin_module_url(string $id,string $view='index'): string {
    $url='module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.rawurlencode($view));
    return sps_admin_module_context_href($url,sps_admin_module_request_context($id));
}
// Preserve only explicit, validated list context for the current module.
function sps_admin_module_request_context(string $id): array {
    $input=$_GET+$_POST;
    if(($input['module']??null)!==$id||!isset($input['return_group']))return [];
    return sps_admin_module_return_params($input,sps_admin_module_groups(),sps_admin_module_group_for($id,Module::registry()));
}
function sps_admin_view_for_action(string $act): string {
    return match($act) {
        'addcfg'=>'cfg','save_sources'=>'sources','save_filters'=>'filters','save_prompts'=>'prompts','save_bot'=>'bot','saveassistant'=>'assistant','addsettings'=>'settings','adddop'=>'dop',
        'addblock'=>'add_block','add2'=>'add','settings'=>'settings',default=>$act
    };
}
function sps_admin_module_area($id,$act='index'): string {
    if (!is_string($id)) return 'modules';
    $definition=Module::registry()[$id] ?? [];
    $view=sps_admin_view_for_action($act);
    if ($id==='contact-inbox'&&$view==='cfg'&&($_GET['workspace']??'')==='contacts') return 'contacts';
    if(isset($definition['technical'][$view]))return 'modules';
    $area=$definition['workspace'][0]??'modules';
    return in_array($area,['publications','contacts'],true)&&Module::isAdminPage($id)?$area:'modules';
}
function sps_admin_module_tab_url(string $id,string $view): string {
    return Module::registry()[$id]['technical_routes'][$view] ?? sps_admin_module_url($id,$view);
}
function sps_admin_page_choices(array $ids): array {
    if (!$ids) return [];
    return is_callable(['Module','adminPages'])?Module::adminPages($ids):array_combine($ids,array_map([Module::class,'isAdminPage'],$ids));
}
function sps_admin_module_technical_tabs(string $id): array {
    $def=Module::registry()[$id] ?? [];$tabs=[];
    if (!Module::exists($id)) return [];
    $needsAdmin=array_diff_key($def['technical']??[],$def['technical_routes']??[]);
    $admin=$needsAdmin&&Module::isAdminPage($id);
    foreach ($def['technical'] ?? [] as $view=>$label)
        if (isset($def['technical_routes'][$view]) || $admin)
            $tabs[$view]=[$label,sps_admin_module_tab_url($id,$view)];
    return $tabs;
}
function sps_admin_module_settings_url(string $id): ?string {
    $tabs=sps_admin_module_technical_tabs($id);$first=reset($tabs);
    return $first?$first[1]:null;
}
// Resolve the owner of the actual protected settings controller. No arbitrary
// destination or request-supplied module name is used as a URL.
function sps_admin_settings_owner(string $act,$view=null,string $method='GET'): ?array {
    if (!in_array($act,['theme','apply-template'],true)) return null;
    $url='setting.php?act=theme';
    foreach (Module::registry() as $id=>$def) foreach ($def['technical_routes'] ?? [] as $tab=>$route)
        if ($route===$url) return [$id,$tab];
    return null;
}
function sps_admin_module_tabs(?string $id=null,string $act='index',bool $details=false): array {
    // Group tabs exist only at the list level, never inside a module.
    if ($id===null) return sps_admin_module_list_context($_GET['group'] ?? null);
    $tabs=[];$active=null;
    if ($id!==null && isset(Module::registry()[$id])) {
        $tabs['details']=[cms_t('details'),'modules.php?act=info&module='.rawurlencode($id)];
        foreach (sps_admin_module_technical_tabs($id) as $view=>$tab)
            $tabs['technical-'.$view]=$tab;
        $view=sps_admin_view_for_action($act);
        if ($id==='indexnow' && in_array($act,['add','clear'],true)) $view=($_POST['return_view'] ?? '')==='history'?'history':'index';
        $def=Module::registry()[$id];
        $return=$_POST['return_view']??null;
        if (($_SERVER['REQUEST_METHOD']??'')==='POST'&&empty($def['builtin'])&&in_array($act,$def['writes']??[],true)&&
            is_string($return)&&isset($def['technical'][$return])) $view=$return;
        $active=$details?'details':'technical-'.$view;
        if (!isset($tabs[$active])) $active=isset($tabs['technical-index'])?'technical-index':'details';
    }
    $quick=[];
    if ($id!==null && Module::exists($id) && isset(Module::registry()[$id]['work_url']))
        $quick[]=[cms_t('module_workspace'),Module::registry()[$id]['work_url']];
    elseif ($id!==null && !empty(Module::registry()[$id]['workspace']) && Module::isAdminPage($id))
        $quick[]=[cms_t('module_workspace'),sps_admin_module_url($id)];
    $params=sps_admin_module_request_context($id);
    foreach($tabs as &$tab)$tab[1]=sps_admin_module_context_href($tab[1],$params);unset($tab);
    $registry=Module::registry();$back=sps_admin_module_return_url($params,sps_admin_module_groups(),sps_admin_module_group_for($id,$registry));
    return ['title'=>$registry[$id]['title']??cms_t('modules'),'tabs'=>$tabs,'active'=>$active,'subtabs'=>[],'subactive'=>null,'quick'=>$quick,'module_id'=>$id,'back'=>$back];
}
function sps_admin_workspace_tabs(string $area): array {
    $labels=['imports'=>'Импорт материалов',
        'channels'=>'Рассылка','inbox'=>'Входящие'];
    $tabs=$area==='publications'?[
        'content_records'=>[cms_t('content_records'),'core.php?view=content_records'],
        'pages'=>[cms_t('pages'),'pages.php']
    ]:[];
    $candidates=array_filter(Module::registry(),static fn($entry)=>($entry['workspace'][0]??null)===$area);
    $available=sps_admin_page_choices(array_keys($candidates));
    foreach ($candidates as $module=>$entry) {
        $w=$entry['workspace'];
        if (!$available[$module]) continue;
        if (!isset($tabs[$w[1]])) $tabs[$w[1]]=[$labels[$w[1]],sps_admin_module_url($module)];
    }
    return $tabs;
}
function sps_admin_workspace_context(string $id,string $act): array {
    $def=Module::registry()[$id] ?? [];
    $workspace=$def['workspace'] ?? null;
    if ($id==='contact-inbox'&&sps_admin_module_area($id,$act)==='contacts') {
        $tabs=[
            'index'=>[cms_t('incoming_contacts'),sps_admin_module_url($id)],
            'cfg'=>[cms_t('delivery'),sps_admin_module_url($id,'cfg').'&workspace=contacts'],
            'public-contacts'=>[cms_t('contact_public_tab'),sps_admin_module_url($id,'public-contacts')]
        ];
        return ['title'=>cms_t('contacts'),'tabs'=>$tabs,'active'=>sps_admin_view_for_action($act),'quick'=>[]];
    }
    if (!$workspace || sps_admin_module_area($id,$act)==='modules'||isset($def['technical'][sps_admin_view_for_action($act)])) return sps_admin_module_tabs($id,$act);
    [$area,$group]=$workspace;
    $titles=['publications'=>cms_t('publications'),'contacts'=>cms_t('contacts')];
    $tabs=sps_admin_workspace_tabs($area);$subtabs=[];$subactive=null;
    if ($area==='contacts') {
        $group='inbox';
    } elseif ($group==='imports') {
        [$subtabs,$subactive]=sps_admin_news_tabs(Module::isAdminPage('news-digest'),$id,
            sps_admin_view_for_action($act),$_GET['filter'] ?? null);
    } elseif ($group==='channels') {
        $available=sps_admin_page_choices(['telegram','max']);
        foreach (['telegram'=>'Telegram','max'=>'MAX'] as $module=>$label)
            if ($available[$module]) $subtabs[$module]=[$label,sps_admin_module_url($module)];
        $subactive=$id;
    } else {
        $views=$def['views'] ?? [];
        $add=in_array('add_block',$views,true)?'add_block':(in_array('add',$views,true)?'add':null);
        if ($add!==null) {
            $subtabs=['list'=>['Список',sps_admin_module_url($id)],'add'=>['Добавить',sps_admin_module_url($id,$add)]];
            $subactive=sps_admin_view_for_action($act)===$add?'add':'list';
        }
    }
    $quick=[];
    // Workspace cards own the settings action for their selected service.
    return ['title'=>$titles[$area],'tabs'=>$tabs,'active'=>$group,'subtabs'=>$subtabs,'subactive'=>$subactive,'subLabel'=>cms_t('section_actions'),'quick'=>$quick];
}
