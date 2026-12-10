<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/system/admin-navigation.php';
require_once DR.'/system/admin-update-routes.php';
require_once DR.'/system/site-profile.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/admin-views.php';
require_once __DIR__.'/components/icons.php';
function sps_panel_site_name(): string {
    global $Config;
    return trim(html_entity_decode(strip_tags((string)($Config->header ?? '')),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?: cms_t('site');
}
function sps_panel_h($value) {return cms_h($value);}
// Every entry is a canonical, existing controller. Disabled optional
// workspaces are reached through the modules list rather than dead links.
function sps_panel_links(): array {
    $links=[
        'index'=>[cms_t('overview'),'index.php','home'],
        'update'=>[cms_t('mt_update'),sps_admin_update_routes()['centre'][1],'refresh'],
        'core'=>[cms_t('work_builder'),'core.php?view=site_builder','pages'],
        'display'=>[cms_t('admin_display'),'core.php?view=site_builder&structure=%40blocks','extension'],
        'theme_editor'=>[cms_t('work_editor'),'core.php?view=theme_editor','edit'],
        'accounts'=>[cms_t('core_access_group'),'core.php?view=accounts','users'],
        'files'=>[cms_t('core_storage_group'),'files.php','files'],
        'ai'=>[cms_t('core_ai_group'),'core.php?view=ai_connections','ai'],
        'discovery'=>[cms_t('admin_discovery'),'core.php?view=search','search'],
        'publications'=>[cms_t('publications'),'core.php?view=content_records','public']
    ];
    foreach(Module::registry() as $id=>$def) {
        $area=$def['workspace'][0]??null;
        if ($area==='contacts'&&!isset($links[$area])&&Module::isAdminPage($id))
            $links[$area]=[cms_t($area),sps_admin_module_url($id),'web'];
    }
    return $links+['modules'=>[cms_t('modules'),'modules.php','extension'],'applications'=>[cms_t('applications'),'core.php?view=editors','extension'],'setting'=>[cms_t('settings'),'setting.php','setting']];
}
function sps_panel_area_tabs(string $area): array {
    $core=static fn(array $views)=>array_combine($views,array_map(static fn($v)=>[cms_t($v),'core.php?view='.$v],$views));
    $g=cms_core_admin_groups();
    return match($area) {
        'update'=>sps_admin_update_tabs(),
        'index'=>['index'=>[cms_t('overview'),'index.php'],
            'backup_files'=>[cms_t('backups'),'core.php?view=backup_files'],'notifications'=>[cms_t('event_log'),'notifications.php']],
        'core'=>$core(array_values(array_diff($g['core_site_group'],['blocks','widgets','visualizer'])))+['navigation'=>[cms_t('navigation'),'bloks.php']],
        'display'=>['@blocks'=>[cms_t('admin_placements'),'core.php?view=site_builder&structure=%40blocks'],
            'blocks'=>[cms_t('admin_by_page'),'core.php?view=blocks'],'widgets'=>[cms_t('admin_widgets'),'core.php?view=widgets'],
            'visualizer'=>[cms_t('visualizer'),'core.php?view=visualizer']],
        'theme_editor'=>$core($g['core_editor_group'])+['theme'=>[cms_t('theme'),'setting.php?act=theme']],
        'publications'=>sps_admin_workspace_tabs('publications'),
        'accounts'=>$core($g['core_access_group'])+['login_settings'=>[cms_t('admin_login_settings'),'setting.php?act=access'],'factor'=>[cms_t('admin_factor'),'setting.php?act=factor'],'pass'=>[cms_t('password'),'setting.php?act=pass']],
        'files'=>['index'=>[cms_t('files'),'files.php'],'audit'=>[cms_t('media_audit'),'files.php?act=audit'],'trash'=>[cms_t('trash'),'files.php?act=trash']]+$core(array_values(array_diff($g['core_storage_group'],['backups','backup_files']))),
        'ai'=>$core($g['core_ai_group']),
        'discovery'=>['search'=>[cms_t('search'),'core.php?view=search'],'public_addresses'=>[cms_t('public_addresses'),'core.php?view=public_addresses'],
            'feed_catalog'=>[cms_t('content_feed_both'),'core.php?view=feed_catalog']],
        'applications'=>['editors'=>[cms_t('applications'),'core.php?view=editors']],
        'setting'=>['index'=>[cms_t('admin_general_short'),'setting.php'],'runtime'=>[cms_t('admin_runtime_short'),'core.php?view=runtime'],
            'services'=>[cms_t('admin_services_short'),'core.php?view=services'],'network_connections'=>[cms_t('network_connections'),'core.php?view=network_connections'],'messaging_connections'=>[cms_t('messaging_connections'),'core.php?view=messaging_connections'],'diagnostics'=>[cms_t('admin_diagnostics_short'),'core.php?view=diagnostics'],
            'backups'=>[cms_t('admin_database'),'core.php?view=backups']],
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
        if ($view==='site_builder'&&($_GET['structure']??null)==='@blocks') return 'display';
        return cms_core_admin_area($view);
    }
    if (sps_admin_update_context_kind($page,$act,$_GET)!==null) return 'update';
    if ($page==='setting') return match($act) {
        'theme','apply-template'=>'theme_editor','access','addaccess','pass','addpass','factor'=>'accounts',default=>'setting'
    };
    if ($page==='bloks') return 'core';
    if (in_array($page,['pages','editor'],true)||($page==='history'&&$kind==='page')) return 'publications';
    if ($page==='history') return sps_admin_module_area($kind,'editor');
    if ($page==='module') return sps_admin_module_area($module,$act);
    return $page==='notifications'?'index':$page;
}
// The same navigation definition is used on every view of a section.
function sps_panel_context($page,$act,$module=null,$kind=null): array {
    $tabs=[];$active='index';$title='';$subtabs=[];$subactive=null;
    $updateKind=sps_admin_update_context_kind($page,$act,$_GET);
    if ($updateKind!==null) return sps_panel_group_context('update',$updateKind);
    if ($page==='setting') {
        $area=sps_panel_active($page,$module,$kind,$act);
        $active=match($act) {'addsetting'=>'index','apply-template'=>'theme','access','addaccess'=>'login_settings','addpass'=>'pass',default=>$act};
        return sps_panel_group_context($area,$active);
    } elseif ($page==='files') {
        return sps_panel_group_context('files',in_array($act,['audit','trash'],true)?$act:'index');
    } elseif ($page==='pages'||$page==='editor'||($page==='core'&&($_GET['view']??'')==='content_records'&&($_GET['create_page']??'')==='1')||($page==='history'&&$kind==='page')) {
        $subtabs=['index'=>[cms_t('pages'),'pages.php'],'add'=>[cms_t('content_page_new'),'core.php?view=content_records&ctype=page&create_page=1'],'layout'=>[cms_t('content_page_layout_editor'),'editor.php?new_page=on']];
        $subactive=$page==='core'?'add':($page==='editor'&&($_GET['new_page']??$_POST['new_page']??'')==='on'?'layout':'index');
        return sps_panel_group_context('publications','pages',$subtabs,$subactive);
    } elseif ($page==='bloks') {
        return sps_panel_group_context('core','navigation');
    } elseif ($page==='core') {
        $view=$_GET['view']??'blocks';
        if (!is_string($view)||!in_array($view,cms_core_admin_views(),true)) return [];
        if ($view==='site_builder'&&($_GET['structure']??null)==='@blocks') return sps_panel_group_context('display','@blocks');
        return sps_panel_group_context(cms_core_admin_area($view),$view);
    } elseif ($page==='index' || $page==='notifications') {
        return sps_panel_group_context('index',$page==='notifications'?'notifications':'index');
    } elseif ($page==='modules') {
        $id=$act==='info' && is_string($_GET['module'] ?? null)?$_GET['module']:null;
        return sps_admin_module_tabs($id,'index',$id!==null);
    } elseif ($page==='module' || ($page==='history' && is_string($kind) && $kind!=='page')) {
        if ($page==='history') {$module=$kind;$act='editor';}
        if (!is_string($module) || !isset(Module::registry()[$module])) return [];
        return sps_admin_workspace_context($module,$act);
    }
    if (!$tabs) return [];
    return ['title'=>$title,'tabs'=>$tabs,'active'=>isset($tabs[$active])?$active:'index','subtabs'=>$subtabs,'subactive'=>$subactive,'subLabel'=>cms_t('storage_tabs')];
}
// Render a single expanded navigation branch. Canonical controllers remain unchanged.
function sps_panel_layout(string $area,array $context,?array $structures=null,?array $section=null,?string $view=null): array {
    $children=[];$current=null;$selected=null;$routes=[];$routeActive=null;
    $groups=match($area) {
        'core'=>['site_builder'=>['site_builder'],'components'=>['components'],'content_types'=>['content_types','content_groups'],'navigation'=>['navigation'],'hosts'=>['hosts','translations']],
        'accounts'=>['accounts'=>['accounts','access','section_access'],'admin_login_settings'=>['login_settings','factor','pass']],
        'files'=>['files'=>['index','audit','trash'],'storage'=>['file_settings','file_upload','text_files']],
        default=>[]
    };
    $all=$context['tabs']??[];$active=$context['active']??null;
    foreach($groups as $label=>$members) {
        $tabs=array_intersect_key($all,array_fill_keys($members,true));
        if (!$tabs) continue;
        $first=reset($tabs);$children[$label]=[cms_t($label),$first[1]];
        if (isset($tabs[$active])) {$current=$label;$context['tabs']=$tabs;$context['title']=cms_t($label);}
    }
    if ($structures!==null&&$structures['tab']==='@blocks') {
        $context=sps_panel_group_context('display','@blocks');$children=[];$current=null;
    } elseif ($structures!==null) {
        $tab=$structures['tab'];$row=$structures['selected']??null;
        $tabUrls=[];foreach($structures['tabs'] as $id=>$label) if($id!=='@blocks') $tabUrls[$id]=[$id==='forum'?cms_t('admin_forums'):$label,'core.php?'.http_build_query(['view'=>'site_builder','structure'=>$id])];
        $context['tabs']=$tabUrls;$context['active']=$tab;$context['subtabs']=[];
        $context['title']=cms_t('site_builder');
        if ($row!==null) {
            $section=$row+['preset'=>$tab];$view=$tab==='@functions'?'functions':'site_builder';
        }
    } elseif ($area!=='index'&&!empty($context['subtabs'])) {
        // Child navigation stays in the tree; only the selected branch's tabs stay above the workspace.
        foreach($context['subtabs'] as $id=>$item) $children['sub-'.$id]=$item;
        $current='sub-'.($context['subactive']??'');$context['subtabs']=[];
    }
    if($section!==null) {
        $links=cms_admin_structure_links($section);
        if ($view==='blocks'&&isset($_GET['block_id'])&&is_string($_GET['block_id'])&&ctype_digit($_GET['block_id'])&&isset($links['block:'.$_GET['block_id']]))
            $view='block:'.$_GET['block_id'];
        $selected=['title'=>$section['title'],'back'=>[cms_t('structure_back_home'),'index.php'],'links'=>$links,'active'=>$view];
        $context['title']=$section['title'];$context['tabs']=[];$context['subtabs']=[];$context['quick']=[];
        $children=[];$current=null;
    }
    // These screens contain their own workspace tabs. Keep the route choices
    // in the expanded sidebar branch instead of a second row over the forms.
    if($section===null&&$structures===null&&in_array($current,['content_records','content_types','accounts','admin_login_settings','settings'],true)&&count($context['tabs']??[])>1) {
        $routes=$context['tabs'];$routeActive=$context['active'];
        $context['title']=$routes[$routeActive][0];$context['tabs']=[];
    }
    if (in_array($area,['index','setting','discovery','applications','display'],true)) $context['always_compact_title']=true;
    $moduleContext=null;
    if($area==='modules'&&isset($context['module_id'],$context['back'])) {
        $moduleContext=['title'=>$context['title'],'back'=>$context['back'],'links'=>$context['quick']??[]];
        $context['quick']=[];
    }
    return compact('children','current','selected','context','routes','routeActive','moduleContext');
}
function sps_panel_context_html(array $context): string {
    if (!$context) return '';
    $hidden=!empty($context['always_compact_title']);
    $html='<div class="panel-context"><div class="panel-context-heading"><h1 class="panel-context-title'.($hidden||!empty($context['compact_title'])?' panel-sr-only':'').($hidden?' panel-title-redundant':'').'">'.cms_h($context['title']).'</h1>';
    if (!empty($context['quick'])) {
        $html.='<div class="panel-context-quick">';
        foreach ($context['quick'] as [$label,$url]) $html.='<a href="'.cms_h($url).'">'.cms_h($label).'</a>';
        $html.='</div>';
    }
    $html.='</div>';
    if (!empty($context['tabs'])) {
        $html.='<nav class="panel-tabs" aria-label="'.cms_h(cms_t('section_tabs')).'">';
        foreach ($context['tabs'] as $id=>[$label,$url])
            $html.='<a href="'.cms_h($url).'"'.($id===$context['active']?' aria-current="page"':'').'>'.cms_h($label).'</a>';
        $html.='</nav>';
    }
    if (!empty($context['subtabs'])) {
        $html.='<nav class="panel-subtabs panel-context-subtabs" aria-label="'.cms_h($context['subLabel'] ?? cms_t('section_actions')).'">';
        foreach ($context['subtabs'] as $id=>[$label,$url])
            $html.='<a href="'.cms_h($url).'"'.($id===$context['subactive']?' aria-current="page"':'').'>'.cms_h($label).'</a>';
        $html.='</nav>';
    }
    return $html.'</div>';
}
function sps_panel_login($notice='',string $entry='/vid/in.php',string $recovery='/vid/newpassword.php') { $loginToken=sps_admin_login_token(); ?>
<main class="login-screen"><form class="login-card" action="<?=cms_h($entry)?>" method="post">
<p>SkyBridge CMS</p><p class="site-name"><?=cms_h(sps_panel_site_name())?></p><h1> <?=cms_h(cms_t('panel_login'))?></h1>
<?php if ($notice): ?><p role="alert"><?=cms_h($notice)?></p><?php endif;?>
<?php if(cms_owner_row()===null): ?><p><a href="/vid/setup.php"><?=cms_h(cms_t('setup'))?></a></p><?php else: ?>
<input type="hidden" name="login_csrf" value="<?=cms_h($loginToken)?>"><label><?=cms_h(cms_t('username'))?><input name="login" value="owner" autocomplete="username" required></label><label><?=cms_h(cms_t('password'))?><input type="password" name="password_form" autocomplete="current-password" autofocus required></label>
<?php if (str_starts_with(sps_factor_marker(),'on-')): ?><label> <?=cms_h(cms_t('factor_code'))?><input name="factor_code" autocomplete="one-time-code" required></label><?php endif;?>
<button type="submit"> <?=cms_h(cms_t('login'))?></button><a href="<?=cms_h($recovery)?>" rel="noreferrer"><?=cms_h(cms_t('login_recovery'))?></a><?php endif; ?><a href="/"> <?=cms_h(cms_t('site_link'))?></a></form></main>
<?php }
