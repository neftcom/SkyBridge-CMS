<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/system/admin-navigation.php';
require_once DR.'/system/site-profile.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/admin-views.php';
function sps_panel_site_name(): string {
    global $Config;
    return trim(html_entity_decode(strip_tags((string)($Config->header ?? '')),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?: 'Сайт';
}
function sps_panel_h($value) {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
// Every entry is a canonical, existing controller. Disabled optional
// workspaces are reached through the modules list rather than dead links.
function sps_panel_links(): array {
    $links=[
        'index'=>[cms_t('overview'),'index.php','home'],
        'core'=>[cms_t('core_site_group'),'core.php?view=site_builder','pages'],
        'materials'=>[cms_t('core_content_group'),'core.php?view=content_records','public'],
        'accounts'=>[cms_t('core_access_group'),'core.php?view=accounts','users'],
        'files'=>[cms_t('core_storage_group'),'files.php','files'],
        'ai'=>[cms_t('core_ai_group'),'core.php?view=ai_connections','extension']
    ];
    foreach(Module::registry() as $id=>$def) {
        $area=$def['workspace'][0]??null;
        if (in_array($area,['publications','contacts'],true)&&!isset($links[$area])&&Module::isAdminPage($id))
            $links[$area]=[cms_t($area),sps_admin_module_url($id),'web'];
    }
    return $links+['modules'=>[cms_t('modules'),'modules.php','extension'],'setting'=>[cms_t('settings'),'setting.php','setting']];
}
function sps_panel_area_tabs(string $area): array {
    $core=static fn(array $views)=>array_combine($views,array_map(static fn($v)=>[cms_t($v),'core.php?view='.$v],$views));
    $g=cms_core_admin_groups();
    return match($area) {
        'core'=>$core($g['core_site_group'])+['pages'=>[cms_t('pages'),'pages.php'],'navigation'=>[cms_t('navigation'),'bloks.php'],'theme'=>[cms_t('theme'),'setting.php?act=theme']],
        'materials'=>$core($g['core_content_group']),
        'accounts'=>$core($g['core_access_group'])+['login_settings'=>[cms_t('admin_login_settings'),'setting.php?act=access'],'factor'=>[cms_t('admin_factor'),'setting.php?act=factor'],'pass'=>[cms_t('password'),'setting.php?act=pass']],
        'files'=>['index'=>[cms_t('files'),'files.php'],'audit'=>[cms_t('media_audit'),'files.php?act=audit'],'trash'=>[cms_t('trash'),'files.php?act=trash']]+$core($g['core_storage_group']),
        'ai'=>$core($g['core_ai_group']),
        'setting'=>['index'=>[cms_t('settings'),'setting.php']]+$core([...$g['core_editor_group'],...$g['core_index_group'],...$g['services']]),
        default=>[]
    };
}
function sps_panel_group_context(string $area,string $active,array $subtabs=[],?string $subactive=null): array {
    $links=sps_panel_links();$tabs=sps_panel_area_tabs($area);
    return ['title'=>$links[$area][0],'tabs'=>$tabs,'active'=>isset($tabs[$active])?$active:array_key_first($tabs),
        'subtabs'=>$subtabs,'subactive'=>$subactive,'quick'=>[]];
}
function sps_panel_active($page,$module,$kind,$act='index') {
    if ($page==='core') {
        $view=$_GET['view']??'blocks';
        if(!is_string($view)||!in_array($view,cms_core_admin_views(),true)) return 'core';
        return $view==='content_records'&&($_GET['create_page']??'')==='1'?'core':cms_core_admin_area($view);
    }
    if ($page==='setting') return match($act) {
        'theme','apply-template'=>'core','access','addaccess','pass','addpass','factor'=>'accounts',default=>'setting'
    };
    if (in_array($page,['pages','editor','bloks'],true)||($page==='history'&&$kind==='page')) return 'core';
    if ($page==='history') return sps_admin_module_area($kind,'editor');
    if ($page==='module') return sps_admin_module_area($module,$act);
    return $page==='notifications'?'index':$page;
}
// The same navigation definition is used on every view of a section.
function sps_panel_context($page,$act,$module=null,$kind=null): array {
    $tabs=[];$active='index';$title='';$subtabs=[];$subactive=null;
    $moduleUrl=static fn($id,$view='index')=>'module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.$view);
    if ($page==='setting') {
        $area=sps_panel_active($page,$module,$kind,$act);
        $active=match($act) {'addsetting'=>'index','apply-template'=>'theme','access','addaccess'=>'login_settings','addpass'=>'pass',default=>$act};
        return sps_panel_group_context($area,$active);
    } elseif ($page==='files') {
        return sps_panel_group_context('files',in_array($act,['audit','trash'],true)?$act:'index');
    } elseif ($page==='pages'||$page==='editor'||($page==='core'&&($_GET['view']??'')==='content_records'&&($_GET['create_page']??'')==='1')||($page==='history'&&$kind==='page')) {
        $subtabs=['index'=>[cms_t('pages'),'pages.php'],'add'=>[cms_t('content_page_new'),'core.php?view=content_records&ctype=page&create_page=1'],'layout'=>[cms_t('content_page_layout_editor'),'editor.php?new_page=on']];
        $subactive=$page==='core'?'add':($page==='editor'&&($_GET['new_page']??$_POST['new_page']??'')==='on'?'layout':'index');
        return sps_panel_group_context('core','pages',$subtabs,$subactive);
    } elseif ($page==='bloks') {
        return sps_panel_group_context('core','navigation');
    } elseif ($page==='core') {
        $view=$_GET['view']??'blocks';
        if (!is_string($view)||!in_array($view,cms_core_admin_views(),true)) return [];
        return sps_panel_group_context(cms_core_admin_area($view),$view);
    } elseif ($page==='index' || $page==='notifications') {
        $title='Панель управления';
        $tabs=['index'=>['Обзор','index.php'],'notifications'=>['Журнал событий','notifications.php']];
        $active=$page==='notifications'?'notifications':'index';
    } elseif ($page==='modules') {
        $id=$act==='info' && is_string($_GET['module'] ?? null)?$_GET['module']:null;
        return sps_admin_module_tabs($id,'index',$id!==null);
    } elseif ($page==='module' || ($page==='history' && is_string($kind) && $kind!=='page')) {
        if ($page==='history') {$module=$kind;$act='editor';}
        if (!is_string($module) || !isset(Module::registry()[$module])) return [];
        return sps_admin_workspace_context($module,$act);
    }
    if (!$tabs) return [];
    return ['title'=>$title,'tabs'=>$tabs,'active'=>isset($tabs[$active])?$active:'index','subtabs'=>$subtabs,'subactive'=>$subactive,'subLabel'=>'Вкладки хранилища'];
}
function sps_panel_context_html(array $context): string {
    if (!$context) return '';
    $html='<div class="panel-context"><div class="panel-context-heading"><h1 class="panel-context-title">'.sps_panel_h($context['title']).'</h1>';
    if (!empty($context['quick'])) {
        $html.='<div class="panel-context-quick">';
        foreach ($context['quick'] as [$label,$url]) $html.='<a href="'.sps_panel_h($url).'">'.sps_panel_h($label).'</a>';
        $html.='</div>';
    }
    $html.='</div>';
    if (!empty($context['tabs'])) {
        $html.='<nav class="panel-tabs" aria-label="Вкладки раздела">';
        foreach ($context['tabs'] as $id=>[$label,$url])
            $html.='<a href="'.sps_panel_h($url).'"'.($id===$context['active']?' aria-current="page"':'').'>'.sps_panel_h($label).'</a>';
        $html.='</nav>';
    }
    if (!empty($context['subtabs'])) {
        $html.='<nav class="panel-subtabs panel-context-subtabs" aria-label="'.sps_panel_h($context['subLabel'] ?? 'Действия рабочего раздела').'">';
        foreach ($context['subtabs'] as $id=>[$label,$url])
            $html.='<a href="'.sps_panel_h($url).'"'.($id===$context['subactive']?' aria-current="page"':'').'>'.sps_panel_h($label).'</a>';
        $html.='</nav>';
    }
    return $html.'</div>';
}
function sps_panel_login($notice='',string $entry='/vid/in.php',string $recovery='/vid/newpassword.php') { $loginToken=sps_admin_login_token(); ?>
<main class="login-screen"><form class="login-card" action="<?=cms_h($entry)?>" method="post">
<p>SkyBridge CMS</p><p class="site-name"><?=sps_panel_h(sps_panel_site_name())?></p><h1>Вход в панель</h1>
<?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<?php if(cms_owner_row()===null): ?><p><a href="/vid/setup.php"><?=cms_h(cms_t('setup'))?></a></p><?php else: ?>
<input type="hidden" name="login_csrf" value="<?=cms_h($loginToken)?>"><label><?=cms_h(cms_t('username'))?><input name="login" value="owner" autocomplete="username" required></label><label><?=cms_h(cms_t('password'))?><input type="password" name="password_form" autocomplete="current-password" autofocus required></label>
<?php if (str_starts_with(sps_factor_marker(),'on-')): ?><label>Код приложения или резервный код<input name="factor_code" autocomplete="one-time-code" required></label><?php endif;?>
<button type="submit">Войти</button><a href="<?=cms_h($recovery)?>" rel="noreferrer"><?=cms_h(cms_t('login_recovery'))?></a><?php endif; ?><a href="/">На сайт</a></form></main>
<?php }
