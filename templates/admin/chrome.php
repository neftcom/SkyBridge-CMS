<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/system/admin-navigation.php';
require_once DR.'/system/site-profile.php';
require_once DR.'/system/core/locale.php';
function sps_panel_site_name(): string {
    global $Config;
    return trim(html_entity_decode(strip_tags((string)($Config->header ?? '')),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?: 'Сайт';
}
function sps_panel_h($value) {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sps_panel_links() {
    return [
        'index'=>[cms_t('overview'),'index.php','home'],
        'core'=>[cms_t('core'),'core.php?view=blocks','setting'],
        'publications'=>[cms_t('publications'),'module.php?module=newstape','public'],
        'materials'=>[cms_t('materials'),'module.php?module=documents','pages'],
        'contacts'=>[cms_t('contacts'),'module.php?module=contact-inbox','users'],
        'pages'=>[cms_t('pages'),'pages.php','pages'],
        'files'=>[cms_t('files'),'files.php','files'],
        'bloks'=>[cms_t('navigation'),'bloks.php','bloks'],
        'modules'=>[cms_t('modules'),'modules.php','extension'],
        'setting'=>[cms_t('settings'),'setting.php','setting'],
    ];
}
function sps_panel_active($page,$module,$kind,$act='index') {
    if ($page==='history') return $kind==='page'?'pages':sps_admin_module_area($kind,'editor');
    if ($page==='module') return sps_admin_module_area($module,$act);
    if ($page==='setting' && sps_admin_settings_owner($act,$_GET['view'] ?? null,$_SERVER['REQUEST_METHOD'] ?? 'GET')) return 'modules';
    return ['editor'=>'pages','notifications'=>'index'][$page] ?? $page;
}
// Protected storage routes retain their meanings; tabs belong to File Manager.
function sps_panel_storage_view($act,$view=null,$method='GET'): ?string {
    if ($act==='text-files' || $act==='backups') return $act;
    if ($act!=='storage') return null;
    if ($view===null) return $method==='POST'?'upload':'overview';
    return is_string($view) && in_array($view,['overview','upload'],true)?$view:null;
}
// The same navigation definition is used on every view of a section.
function sps_panel_context($page,$act,$module=null,$kind=null): array {
    $tabs=[];$active='index';$title='';$subtabs=[];$subactive=null;
    $moduleUrl=static fn($id,$view='index')=>'module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.$view);
    if ($page==='setting') {
        $owner=sps_admin_settings_owner($act,$_GET['view'] ?? null,$_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($owner) return sps_admin_module_tabs($owner[0],$owner[1]);
        $title='Настройки';
        foreach (['index'=>'Основные','factor'=>'Защита входа','pass'=>'Пароль'] as $view=>$label)
            $tabs[$view]=[$label,'setting.php'.($view==='index'?'':'?act='.$view)];
        $active=match($act) {'addsetting'=>'index','addpass'=>'pass',default=>$act};
    } elseif ($page==='files') {
        $title='Файлы сайта';$tabs=['index'=>['Файлы','files.php'],'audit'=>['Связи и дубли','files.php?act=audit'],'trash'=>['Корзина','files.php?act=trash']];
        $active=in_array($act,['audit','trash'],true)?$act:'index';
        return ['title'=>$title,'tabs'=>$tabs,'active'=>$active,'subtabs'=>[],'subactive'=>null,'quick'=>[['Настройки файлового менеджера',sps_admin_module_tab_url('file_manager','storage')]]];
    } elseif ($page==='pages' || $page==='editor' || ($page==='history' && $kind==='page')) {
        $title='Страницы';
        $tabs=['index'=>['Список страниц','pages.php'],'add'=>['Создать страницу','editor.php?new_page=on']];
        $active=$page==='editor' && ($_GET['new_page'] ?? $_POST['new_page'] ?? '')==='on'?'add':'index';
    } elseif ($page==='bloks') {
        global $Config;
        $info=Module::info($Config->template);
        $title='Меню сайта';
        $tabs=['index'=>['Список ссылок','bloks.php']];
        if (!empty($info['gorizont_menu'])) $tabs['new_link']=['Добавить ссылку','bloks.php?act=new_link&link_file=gorizont'];
        if (!empty($info['left_menu'])) $tabs['left']=['Добавить левый блок','bloks.php?act=new_blok&l_o_r=left'];
        if (!empty($info['right_menu'])) $tabs['right']=['Добавить правый блок','bloks.php?act=new_blok&l_o_r=right'];
        $active=match($act) {
            'new_link','new_link2'=>($_GET['link_file'] ?? $_POST['link_file'] ?? '')==='gorizont'?'new_link':'index',
            'new_blok','new_blok2'=>($_GET['l_o_r'] ?? $_POST['l_o_r'] ?? '')==='right'?'right':'left',
            default=>'index'
        };
        if (count($tabs)<2) return [];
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
function sps_panel_login($notice='') { ?>
<main class="login-screen"><form class="login-card" action="in.php" method="post">
<?php if (!sps_site_is_generic()): ?><img src="/templates/sps-expert/assets/images/favicon.svg?v=779dc9f" width="38" height="38" alt=""><?php endif; ?><p class="site-name"><?=sps_panel_h(sps_panel_site_name())?></p><h1>Вход в панель</h1>
<?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<label>Пароль администратора<input type="password" name="password_form" autocomplete="current-password" autofocus required></label>
<?php if (str_starts_with(sps_factor_marker(),'on-')): ?><label>Код приложения или резервный код<input name="factor_code" autocomplete="one-time-code" required></label><?php endif;?>
<button type="submit">Войти</button><a href="newpassword.php">Забыли пароль?</a><a href="/">На сайт</a></form></main>
<?php }
