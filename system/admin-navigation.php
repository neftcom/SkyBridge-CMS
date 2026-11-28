<?php
// One navigation policy for all admin modules and their technical views.
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/admin-news-tabs.php';
function sps_admin_module_url(string $id,string $view='index'): string {
    return 'module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.rawurlencode($view));
}
function sps_admin_view_for_action(string $act): string {
    return match($act) {
        'addcfg'=>'cfg','save_showcase'=>'cfg','save_feeds'=>'feeds','save_sources'=>'sources','save_filters'=>'filters','save_prompts'=>'prompts','save_bot'=>'bot','saveassistant'=>'assistant','addsettings'=>'settings','adddop'=>'dop','save_requisites'=>'requisites',
        'addblock'=>'add_block','add2'=>'add','settings'=>'settings',default=>$act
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
function sps_admin_module_settings_url(string $id): ?string {
    if (!Module::isAdminPage($id)) return null;
    $views=Module::registry()[$id]['technical'] ?? [];
    $first=array_key_first($views);
    return $first===null?null:sps_admin_module_url($id,$first);
}
function sps_admin_module_tabs(?string $id=null,string $act='index',bool $details=false): array {
    // The sidebar owns navigation to the installed modules list.
    $tabs=[];$active=null;
    if ($id!==null && Module::exists($id)) {
        $tabs['details']=['Сведения','modules.php?act=info&module='.rawurlencode($id)];
        if (Module::isAdminPage($id)) foreach (Module::registry()[$id]['technical'] ?? [] as $view=>$label)
            $tabs['technical-'.$view]=[$label,sps_admin_module_url($id,$view)];
        $view=$id==='sps-expert' && $act==='settings'?'index':sps_admin_view_for_action($act);
        if ($id==='indexnow' && in_array($act,['add','clear'],true)) $view=($_POST['return_view'] ?? '')==='history'?'history':'index';
        $active=$details?'details':'technical-'.$view;
        if (!isset($tabs[$active])) $active=isset($tabs['technical-index'])?'technical-index':'details';
    }
    $quick=[];
    if ($id!==null && !empty(Module::registry()[$id]['workspace']) && Module::isAdminPage($id))
        $quick[]=['К материалам раздела',sps_admin_module_url($id)];
    return ['title'=>$id!==null && Module::exists($id)?Module::registry()[$id]['title']:'Модули','tabs'=>$tabs,'active'=>$active,'subtabs'=>[],'subactive'=>null,'quick'=>$quick];
}
function sps_admin_workspace_context(string $id,string $act): array {
    $def=Module::registry()[$id] ?? [];
    $workspace=$def['workspace'] ?? null;
    if (!$workspace || sps_admin_module_area($id,$act)==='modules') return sps_admin_module_tabs($id,$act);
    [$area,$group]=$workspace;
    $titles=['publications'=>'Публикации','materials'=>'Материалы сайта','contacts'=>'Обращения'];
    $labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы',
        'showcase'=>'Витрина','channels'=>'Рассылка','documents'=>'Документы','experts'=>'Специалисты',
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
