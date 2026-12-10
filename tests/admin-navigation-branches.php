<?php
if(PHP_SAPI!=='cli')exit;
define('DR',dirname(__DIR__));
class Module {
    public static function registry(): array {return [
        'news-digest'=>['title'=>'Import','group'=>'materials','workspace'=>['publications','imports'],'technical'=>['cfg'=>'Settings','sources'=>'Sources'],'hooks'=>['admin']],
        'telegram'=>['title'=>'Telegram','group'=>'services','workspace'=>['publications','channels'],'technical'=>['cfg'=>'Settings'],'hooks'=>['admin']],
        'sitemap'=>['title'=>'Sitemap and indexing','group'=>'indexing','technical'=>['index'=>'Settings'],'hooks'=>['admin']]
    ];}
    public static function exists($id): bool {return isset(self::registry()[$id]);}
    public static function isAdminPage($id): bool {return self::exists($id);}
}
require DR.'/templates/admin/chrome.php';
$n=0;function ck($ok,$msg): void {global $n;if(!$ok)throw new LogicException($msg);++$n;}
$status='admin';$render=function($area,$ctx) use($status) {$panelActive=$area;$panelLayout=sps_panel_layout($area,$ctx);ob_start();require DR.'/templates/admin/components/panel-navigation.php';return ob_get_clean();};
$out=[];
foreach(['content_types','content_groups','accounts','access','section_access'] as $view) {
    $_GET=['view'=>$view,'lang'=>'en'];$area=cms_core_admin_area($view);$ctx=sps_panel_context('core','index');$layout=sps_panel_layout($area,$ctx);
    ck($layout['context']['tabs']===[]&&isset($layout['routes'][$view])&&$layout['routeActive']===$view,'local tab route '.$view);
    ck(count($layout['routes'])>=2&&$layout['current']!==null,'sibling routes remain available '.$view);
    $html=$render($area,$ctx);ck(str_contains($html,'panel-nav-route-group')&&str_contains($html,'core.php?view='.$view),'active nested branch '.$view);
    if($view==='content_types')$out['materials']=$html;
}
ck(sps_panel_links()['theme_editor'][1]==='core.php?view=theme_editor','editor entry opens template files');
ck(array_keys(sps_panel_area_tabs('theme_editor'))===['theme_editor','theme_manifest','branding','theme'],'editor contains only theme tools');
ck(sps_panel_links()['core'][1]==='core.php?view=site_builder'&&isset(sps_panel_area_tabs('core')['content_types']),'constructor owns structure types');
ck(isset(sps_panel_area_tabs('publications')['imports'])&&isset(sps_panel_area_tabs('publications')['content_records']),'publication modules and core authoring share a workspace');
ck(sps_panel_area_tabs('publications')['document_import'][1]==='core.php?view=document_import','document import follows core publication catalog');
ck(sps_panel_area_tabs('publications')['document_vision'][1]==='core.php?view=document_vision','page recognition follows core publication catalog');
ck(sps_panel_area_tabs('publications')['document_prepare'][1]==='core.php?view=document_prepare','local PDF job monitor follows core publication catalog');
foreach(['index','access','pass'] as $act) {
    $_GET=['act'=>$act];$area=sps_panel_active('setting',null,null,$act);$ctx=sps_panel_context('setting',$act);$layout=sps_panel_layout($area,$ctx);
    if($act==='index') ck(array_keys($layout['context']['tabs'])===['index','runtime','services','network_connections','messaging_connections','diagnostics','backups']&&$layout['routes']===[],'settings tabs above content');
    else ck($layout['context']['tabs']===[]&&$layout['routes']&&$layout['routeActive']===$ctx['active'],'setting route '.$act);
    if($act==='index')$out['settings']=$render($area,$ctx);
}
foreach(['widgets'=>'display','visualizer'=>'display','editors'=>'applications'] as $view=>$expected) {
    $_GET=['view'=>$view];$ctx=sps_panel_context('core','index');$layout=sps_panel_layout($expected,$ctx);
    ck(sps_panel_active('core',null,null)===$expected&&$layout['context']['active']===$view&&$layout['routes']===[],'independent workspace '.$view);
}
ck(!in_array('content_moderation',cms_core_admin_views(),true),'moderation is available on the public object');
$_GET=['module'=>'telegram','return_group'=>'services','return_state'=>'off','return_q'=>'a & b','return_p'=>'2'];$_POST=[];
$ctx=sps_admin_module_tabs('telegram','cfg');$layout=sps_panel_layout('modules',$ctx);
ck($layout['moduleContext']['title']==='Telegram'&&$layout['context']['quick']===[],'selected module in lower sidebar');
parse_str(parse_url($layout['moduleContext']['back'],PHP_URL_QUERY),$p);ck($p===['group'=>'services','state'=>'off','q'=>'a & b','p'=>'2'],'back preserves list');
foreach($ctx['tabs'] as [$label,$url]){parse_str(parse_url($url,PHP_URL_QUERY),$p);ck($p['return_group']==='services'&&$p['return_q']==='a & b'&&$p['module']==='telegram','same module tab carries context');}
parse_str(parse_url(sps_admin_module_url('telegram','cfg'),PHP_URL_QUERY),$p);ck($p['return_p']==='2','generated native form action carries context');
ck(sps_admin_module_url('news-digest','cfg')==='module.php?module=news-digest&act=cfg','no context leaks to another module');
$out['module']=$render('modules',$ctx);
$_GET=['module'=>'telegram','return_group'=>'https://bad.test','return_state'=>[],'return_p'=>'-1','return_q'=>[]];$ctx=sps_admin_module_tabs('telegram','cfg');parse_str(parse_url($ctx['back'],PHP_URL_QUERY),$p);ck($p===['group'=>'services','state'=>'all','q'=>'','p'=>'1'],'invalid context normalized');
$_GET=[];$ctx=sps_admin_module_tabs('telegram','cfg');parse_str(parse_url($ctx['back'],PHP_URL_QUERY),$p);ck($p['group']==='services','direct entry returns to module category');
$_GET=['view'=>'site_builder','structure'=>'forum'];$row=['id'=>str_repeat('a',32),'preset'=>'forum','type_key'=>'forum','title'=>'Forum','records_url'=>'core.php?view=content_records&ctype=forum','type_url'=>'core.php?view=content_types&ctype=forum','access_url'=>'core.php?view=section_access&ctype=forum'];
$l=sps_panel_layout('core',sps_panel_context('core','index'),['tab'=>'forum','tabs'=>['forum'=>'Forum'],'selected'=>$row]);ck($l['selected']['title']==='Forum'&&$l['routes']===[]&&$l['children']===[],'selected structure retains its own branch');
if(($argv[1]??'')==='render')echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);else echo "PASS: $n administration branch and module context checks.\n";
