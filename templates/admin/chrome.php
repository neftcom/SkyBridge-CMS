<?php
if (!defined('DR')) {http_response_code(404);exit;}
function sps_panel_h($value) {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sps_panel_links() {
    return [
        'index'=>['Обзор','index.php','home'],
        'newstape'=>['Новости','module.php?module=newstape','pages'],
        'pages'=>['Страницы','pages.php','pages'],
        'files'=>['Файлы','files.php','files'],
        'bloks'=>['Меню сайта','bloks.php','bloks'],
        'modules'=>['Модули','modules.php','extension'],
        'setting'=>['Настройки','setting.php','setting'],
    ];
}
function sps_panel_active($page,$module,$kind) {
    if ($page==='history') return $kind==='page'?'pages':($kind==='newstape'?'newstape':'modules');
    if ($page==='module') return in_array($module,['newstape','news-digest'],true)?'newstape':'modules';
    return ['editor'=>'pages','notifications'=>'index'][$page] ?? $page;
}
// Storage is a subsection of Settings. Legacy routes retain their meaning.
function sps_panel_storage_view($act,$view=null,$method='GET'): ?string {
    if ($act==='text-files' || $act==='backups') return $act;
    if ($act!=='storage') return null;
    if ($view===null) return $method==='POST'?'upload':'overview';
    return is_string($view) && in_array($view,['overview','upload'],true)?$view:null;
}
function sps_panel_storage_tabs(): array {
    return [
        'overview'=>['Состояние','setting.php?act=storage'],
        'upload'=>['Загрузка файлов','setting.php?act=storage&view=upload'],
        'text-files'=>['Служебные файлы','setting.php?act=text-files'],
        'backups'=>['Резервные копии','setting.php?act=backups'],
    ];
}
// The same navigation definition is used on every view of a section.
function sps_panel_context($page,$act,$module=null,$kind=null): array {
    $tabs=[];$active='index';$title='';$subtabs=[];$subactive=null;
    $moduleUrl=static fn($id,$view='index')=>'module.php?module='.rawurlencode($id).($view==='index'?'':'&act='.$view);
    if ($page==='setting') {
        $title='Настройки';
        foreach (['index'=>'Основные','storage'=>'Хранилище','factor'=>'Защита входа','ai'=>'Подключение ИИ','pass'=>'Пароль'] as $view=>$label)
            $tabs[$view]=[$label,'setting.php'.($view==='index'?'':'?act='.$view)];
        $active=match($act) {'addsetting'=>'index','addpass'=>'pass','text-files','backups'=>'storage',default=>$act};
        if ($active==='storage') {
            $subtabs=sps_panel_storage_tabs();
            $subactive=sps_panel_storage_view($act,$_GET['view'] ?? null,$_SERVER['REQUEST_METHOD'] ?? 'GET');
        }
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
    } elseif ($page==='module' || ($page==='history' && is_string($kind) && $kind!=='page')) {
        if ($page==='history') {$module=$kind;$act='editor';}
        if (!is_string($module) || !isset(Module::registry()[$module])) return [];
        $original=$module;
        $module=$module==='news-digest'?'newstape':$module;
        $definition=Module::registry()[$module];
        $views=$definition['views'] ?? [];
        $title=$definition['title'];
        if ($module==='sps-expert') {
            $tabs=['index'=>['Общие настройки',$moduleUrl($module)],'dop'=>['Дополнительные',$moduleUrl($module,'dop')]];
            $active=in_array($act,['dop','adddop'],true)?'dop':'index';
        } else {
            $tabs['index']=[in_array('add_block',$views,true)||$module==='snippets'?'Список':'Обзор',$moduleUrl($module)];
            if (in_array('add_block',$views,true)) $tabs['add_block']=['Добавить',$moduleUrl($module,'add_block')];
            elseif (in_array('add',$views,true)) $tabs['add']=['Добавить',$moduleUrl($module,'add')];
            if ($module==='newstape' && Module::isAdminPage('news-digest')) $tabs['digest']=['Подбор и согласование',$moduleUrl('news-digest')];
            foreach (['cfg'=>'Настройки','settings'=>'Настройки','info'=>'RSS и JSON','sorting'=>'Порядок ссылок'] as $view=>$label)
                if (in_array($view,$views,true)) $tabs[$view]=[$label,$moduleUrl($module,$view)];
            $active=$original==='news-digest'?'digest':match($act) {'addblock'=>'add_block','add2'=>'add','addcfg'=>'cfg','addsettings'=>'settings','addsorting'=>'sorting',default=>$act};
        }
        if (count($tabs)<2) return [];
    }
    if (!$tabs) return [];
    return ['title'=>$title,'tabs'=>$tabs,'active'=>isset($tabs[$active])?$active:'index','subtabs'=>$subtabs,'subactive'=>$subactive];
}
function sps_panel_context_html(array $context): string {
    if (!$context) return '';
    $html='<div class="panel-context"><h1 class="panel-context-title">'.sps_panel_h($context['title']).'</h1>'
        .'<nav class="panel-tabs" aria-label="Вкладки раздела">';
    foreach ($context['tabs'] as $id=>[$label,$url])
        $html.='<a href="'.sps_panel_h($url).'"'.($id===$context['active']?' aria-current="page"':'').'>'.sps_panel_h($label).'</a>';
    $html.='</nav>';
    if (!empty($context['subtabs'])) {
        $html.='<nav class="panel-subtabs panel-storage-tabs" aria-label="Вкладки хранилища">';
        foreach ($context['subtabs'] as $id=>[$label,$url])
            $html.='<a href="'.sps_panel_h($url).'"'.($id===$context['subactive']?' aria-current="page"':'').'>'.sps_panel_h($label).'</a>';
        $html.='</nav>';
    }
    return $html.'</div>';
}
function sps_panel_login($notice='') { ?>
<main class="login-screen"><form class="login-card" action="in.php" method="post">
<img src="/templates/sps-expert/assets/images/favicon.svg" width="38" height="38" alt=""><p class="site-name">СПС-Экспертиза</p><h1>Вход в панель</h1>
<?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<label>Пароль администратора<input type="password" name="password_form" autocomplete="current-password" autofocus required></label>
<?php if (str_starts_with(sps_factor_marker(),'on-')): ?><label>Код приложения или резервный код<input name="factor_code" autocomplete="one-time-code" required></label><?php endif;?>
<button type="submit">Войти</button><a href="/">На сайт</a></form></main>
<?php }
