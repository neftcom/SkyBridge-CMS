<?php
// One navigation policy for all admin modules and their technical views.
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/admin-news-tabs.php';
require_once __DIR__.'/site-profile.php';
require_once __DIR__.'/admin-module-list.php';
function sps_admin_module_url(string $id,string $view='index'): string {
    return 'module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.rawurlencode($view));
}
function sps_admin_view_for_action(string $act): string {
    return match($act) {
        'addcfg'=>'cfg','save_showcase'=>'cfg','save_feeds'=>'feeds','save_sources'=>'sources','save_filters'=>'filters','save_prompts'=>'prompts','save_bot'=>'bot','saveassistant'=>'assistant','addsettings'=>'settings','adddop'=>'dop','save_requisites'=>'requisites',
        'addblock'=>'add_block','add2'=>'add','settings'=>'settings','save_catalog','delete_catalog'=>'catalogs',
        'save_category','delete_category','save_material_field','delete_material_field'=>'classification','save_metadata'=>'metadata',default=>$act
    };
}
function sps_admin_module_area($id,$act='index'): string {
    if (!is_string($id)) return 'modules';
    $definition=Module::registry()[$id] ?? [];
    if ($id==='sps-expert' && $act==='settings') return 'modules';
    $view=sps_admin_view_for_action($act);
    if (isset($definition['technical'][$view])) return 'modules';
    return $definition['workspace'][0] ?? 'modules';
}
function sps_admin_module_tab_url(string $id,string $view): string {
    return Module::registry()[$id]['technical_routes'][$view] ?? sps_admin_module_url($id,$view);
}
function sps_admin_module_technical_tabs(string $id): array {
    $def=Module::registry()[$id] ?? [];$tabs=[];
    if (!Module::exists($id)) return [];
    foreach ($def['technical'] ?? [] as $view=>$label)
        if (!(sps_site_is_generic() && $id==='sps-expert' && $view!=='theme') && (isset($def['technical_routes'][$view]) || Module::isAdminPage($id)))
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
    if ($act==='storage') {
        if ($view===null) $view=$method==='POST'?'upload':'overview';
        if (!in_array($view,['overview','upload'],true)) return null;
        $url='setting.php?act=storage'.($view==='upload'?'&view=upload':'');
    } elseif ($act==='ai') {
        if ($view!==null && !in_array($view,['connections','prompts'],true)) return null;
        $prompts=$view==='prompts' || ($method==='POST' && in_array($_POST['action'] ?? '',['prompt-save','prompt-reset','language-save'],true));
        $url='setting.php?act=ai'.($prompts?'&view=prompts':'');
    } elseif (in_array($act,['text-files','backups','theme','apply-template'],true)) {
        $url='setting.php?act='.($act==='apply-template'?'theme':$act);
    } else return null;
    foreach (Module::registry() as $id=>$def) foreach ($def['technical_routes'] ?? [] as $tab=>$route)
        if ($route===$url) return [$id,$tab];
    return null;
}
function sps_admin_module_tabs(?string $id=null,string $act='index',bool $details=false): array {
    // Group tabs exist only at the list level, never inside a module.
    if ($id===null) return sps_admin_module_list_context(Module::registry(),$_GET['group'] ?? null);
    $tabs=[];$active=null;
    if ($id!==null && isset(Module::registry()[$id])) {
        $tabs['details']=['Сведения','modules.php?act=info&module='.rawurlencode($id)];
        foreach (sps_admin_module_technical_tabs($id) as $view=>$tab)
            $tabs['technical-'.$view]=$tab;
        $view=$id==='sps-expert' && $act==='settings'?'index':sps_admin_view_for_action($act);
        if ($id==='indexnow' && in_array($act,['add','clear'],true)) $view=($_POST['return_view'] ?? '')==='history'?'history':'index';
        $active=$details?'details':'technical-'.$view;
        if (!isset($tabs[$active])) $active=isset($tabs['technical-index'])?'technical-index':'details';
    }
    $quick=[];
    if ($id!==null && Module::exists($id) && isset(Module::registry()[$id]['work_url']))
        $quick[]=['К рабочему разделу',Module::registry()[$id]['work_url']];
    elseif ($id!==null && !empty(Module::registry()[$id]['workspace']) && Module::isAdminPage($id))
        $quick[]=['К материалам раздела',sps_admin_module_url($id)];
    return ['title'=>$id!==null && isset(Module::registry()[$id])?Module::registry()[$id]['title']:'Модули','tabs'=>$tabs,'active'=>$active,'subtabs'=>[],'subactive'=>null,'quick'=>$quick];
}
function sps_admin_workspace_context(string $id,string $act): array {
    $def=Module::registry()[$id] ?? [];
    $workspace=$def['workspace'] ?? null;
    if (!$workspace || sps_admin_module_area($id,$act)==='modules') return sps_admin_module_tabs($id,$act);
    [$area,$group]=$workspace;
    $titles=['publications'=>'Публикации','materials'=>'Материалы сайта','contacts'=>'Обращения'];
    $labels=['news'=>'Новости','jobs'=>'Проекты','scientific'=>'Исследования','events'=>'Анонсы',
        'showcase'=>'Витрина','channels'=>'Рассылка','documents'=>'Документы','experts'=>'Профили',
        'advantages'=>'Компетенции','gratitude'=>'Отзывы','snippets'=>'Текстовые фрагменты','inbox'=>'Входящие'];
    $tabs=[];$subtabs=[];$subactive=null;
    foreach (Module::registry() as $module=>$entry) {
        $w=$entry['workspace'] ?? [];
        if (($w[0] ?? null)!==$area || !Module::isAdminPage($module)) continue;
        if (!isset($tabs[$w[1]])) $tabs[$w[1]]=[$labels[$w[1]],sps_admin_module_url($module)];
    }
    if ($area==='contacts') {
        $tabs['requisites']=['Реквизиты',sps_admin_module_url($id,'requisites')];
        $group=sps_admin_view_for_action($act)==='requisites'?'requisites':'inbox';
    } elseif ($group==='news') {
        [$subtabs,$subactive]=sps_admin_news_tabs(Module::isAdminPage('news-digest'),$id,
            sps_admin_view_for_action($act),$_GET['filter'] ?? null);
    } elseif ($group==='channels') {
        foreach (['telegram'=>'Telegram','max'=>'MAX'] as $module=>$label)
            if (Module::isAdminPage($module)) $subtabs[$module]=[$label,sps_admin_module_url($module)];
        $subactive=$id;
    } else {
        $views=$def['views'] ?? [];
        $add=in_array('add_block',$views,true)?'add_block':(in_array('add',$views,true)?'add':null);
        if ($add!==null) {
            $subtabs=['list'=>['Список',sps_admin_module_url($id)],'add'=>['Добавить',sps_admin_module_url($id,$add)]];
            $subactive=sps_admin_view_for_action($act)===$add?'add':'list';
        }
    }
    if (isset($def['capabilities']['catalogs'])) {
        $subtabs['catalogs']=[cms_t('catalogs'),sps_admin_module_url($id,'catalogs')];
        $subtabs['classification']=[cms_t('material_classification'),sps_admin_module_url($id,'classification')];
        $view=sps_admin_view_for_action($act);
        if (in_array($view,['catalogs','classification','metadata'],true)) $subactive=$view==='classification'?'classification':'catalogs';
    }
    $quick=[];
    if ($settings=sps_admin_module_settings_url($id)) $quick[]=['Настройки раздела',$settings];
    return ['title'=>$titles[$area],'tabs'=>$tabs,'active'=>$group,'subtabs'=>$subtabs,'subactive'=>$subactive,'subLabel'=>'Действия рабочего раздела','quick'=>$quick];
}
// Accept pre-upgrade forms without relocating a work action into the settings view.
function sps_admin_legacy_module_action($id,string $act,array $post): string {
    if ($act==='requisites' && $id==='contact-inbox' && isset($post['requisites'])) return 'save_requisites';
    if ($act!=='index') return $act;
    if ($id==='news-digest' && ($post['action'] ?? '')==='settings') return 'addcfg';
    if (in_array($id,['telegram','max'],true) && (isset($post['connect']) || isset($post['disconnect']))) return 'addcfg';
    if ($id==='contact-inbox') {
        if (isset($post['settings'])) return 'addcfg';
        if (isset($post['requisites'])) return 'save_requisites';
    }
    return $act;
}
