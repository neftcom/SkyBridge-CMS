<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
class Module {
    public static array $disabled=[];
    public static function registry(): array {static $r; return $r ??= require DR.'/system/module-registry.php';}
    public static function exists($id): bool {return isset(self::registry()[$id]);}
    public static function isAdminPage($id): bool {return self::exists($id) && !in_array($id,self::$disabled,true) && in_array('admin',self::registry()[$id]['hooks'] ?? [],true);}
}
require DR.'/templates/admin/chrome.php';
$n=0;
function module_tabs_check($ok,$msg): void {global $n; if (!$ok) throw new LogicException($msg); ++$n;}
$all=sps_admin_module_tabs();
module_tabs_check(array_keys($all['tabs'])===array_keys(sps_admin_module_groups()) && $all['active']==='indexing','module overview and registry groups');
module_tabs_check(substr_count(sps_panel_context_html($all),'aria-current="page"')===1,'overview active');
foreach (array_keys(sps_admin_module_groups()) as $group) {
    $_GET=['group'=>$group];
    $ctx=sps_panel_context('modules','index');
    module_tabs_check($ctx['active']===$group && $ctx['tabs']===$all['tabs'],'group navigation '.$group);
}
$_GET=[];
module_tabs_check(sps_panel_links()['modules'][1]==='modules.php','sidebar owns list');
foreach (Module::registry() as $id=>$def) {
    if (!empty($def['core'])) continue;
    $details=sps_admin_module_tabs($id,'index',true);
    $expected=['details'=>['Сведения','modules.php?act=info&module='.rawurlencode($id)]];
    foreach ($def['technical'] ?? [] as $view=>$label)
        if (isset($def['technical_routes'][$view]) || Module::isAdminPage($id))
            $expected['technical-'.$view]=[$label,$def['technical_routes'][$view] ?? sps_admin_module_url($id,$view)];
    module_tabs_check($details['tabs']===$expected && $details['active']==='details',$id.' details');
    $html=sps_panel_context_html($details);
    module_tabs_check(!str_contains($html,'Установленные модули') && substr_count($html,'aria-current="page"')===1,$id.' no duplicate list tab');
    foreach ($def['technical'] ?? [] as $view=>$label) {
        if (isset($def['technical_routes'][$view])) {
            parse_str(parse_url($def['technical_routes'][$view],PHP_URL_QUERY),$_GET);
            $owner=sps_admin_settings_owner($_GET['act'],$_GET['view'] ?? null,'GET');
            module_tabs_check($owner===[$id,$view],$id.' canonical settings owner');
            $context=sps_panel_context('setting',$_GET['act']);
            module_tabs_check(sps_panel_active('setting',null,null,$_GET['act'])==='modules',$id.' module sidebar');
            $_GET=[];
        } elseif (Module::isAdminPage($id)) $context=sps_admin_workspace_context($id,$view);
        else continue;
        module_tabs_check($context['tabs']===$expected && $context['active']==='technical-'.$view,$id.' '.$view);
        module_tabs_check(substr_count(sps_panel_context_html($context),'aria-current="page"')===1,$id.' active tab');
    }
}
Module::$disabled=['telegram'];
$disabled=sps_admin_module_tabs('telegram','index',true);
module_tabs_check(array_keys($disabled['tabs'])===['details'],'disabled module details only');
$overview=sps_panel_area_tabs('index');
module_tabs_check(array_keys($overview)===['index','backup_files','notifications'],'overview no longer owns updates');
module_tabs_check(sps_panel_active('update',null,null)==='update'&&sps_panel_context('update','index')['active']==='core','independent update workspace');
module_tabs_check(!isset(sps_panel_area_tabs('files')['backup_files'])&&!isset(sps_panel_area_tabs('index')['diagnostics'])&&!isset(sps_panel_area_tabs('setting')['mt_update']),'maintenance does not duplicate other workspaces');
$updateTabs=sps_panel_area_tabs('update');
module_tabs_check(array_keys($updateTabs)===['centre','core','blocks','modules','templates','vendor'],'update centre and five package categories');
foreach(['centre','blocks','templates','vendor'] as $kind) {
    $_GET=['kind'=>$kind];module_tabs_check(sps_panel_context('update','index')['active']===$kind,'update kind '.$kind);
}
$_GET=['group'=>'diagnostics'];module_tabs_check(sps_panel_active('modules',null,null)==='update'&&sps_panel_context('modules','index')['active']==='modules','module ZIP single navigation owner');
$_GET=[];$aiTabs=sps_panel_area_tabs('ai');
module_tabs_check(array_keys($aiTabs)===['ai_connections','ai_permissions','ai_prompts','ai_research'],'permissions have a separate AI tab');
$settings=sps_panel_context('setting','index');
module_tabs_check(!isset(sps_panel_area_tabs('core')['blocks'])&&!isset(sps_panel_area_tabs('core')['widgets'])&&!isset(sps_panel_area_tabs('core')['visualizer']),'display settings excluded from constructor');
module_tabs_check(array_keys(sps_panel_area_tabs('display'))===['@blocks','blocks','widgets','visualizer'],'display workspace');
$_GET=['view'=>'site_builder','structure'=>'@blocks'];
$ctx=sps_panel_context('core','index');
module_tabs_check(sps_panel_active('core',null,null)==='display'&&$ctx['active']==='@blocks','placement catalog owner');
$display=sps_panel_layout('display',$ctx,['tab'=>'@blocks','tabs'=>['@blocks'=>'Page blocks'],'selected'=>null]);
module_tabs_check($display['context']['tabs']===sps_panel_area_tabs('display')&&$display['children']===[],'display catalog keeps its own tabs');
$_GET=[];
module_tabs_check(array_keys(sps_panel_area_tabs('discovery'))===['search','public_addresses','feed_catalog'],'combined discovery tabs');
module_tabs_check(array_keys(sps_panel_area_tabs('applications'))===['editors'],'applications owns vendor adapters');
module_tabs_check(array_keys($settings['tabs'])===['index','runtime','services','network_connections','messaging_connections','diagnostics','backups'],'general settings, no access or theme duplicates');
module_tabs_check(sps_panel_context('setting','theme')['active']==='theme'&&sps_admin_settings_owner('theme')===null,'theme independent of removed module');
module_tabs_check(sps_panel_context('files','trash')['active']==='trash','file workspace uses shared navigation');
foreach(cms_core_admin_views() as $view) {
    $_GET=['view'=>$view];
    $area=cms_core_admin_area($view);$ctx=sps_panel_context('core','index');
    module_tabs_check(sps_panel_active('core',null,null)===$area&&isset(sps_panel_links()[$area]),'sidebar owner '.$view);
    module_tabs_check($ctx['active']===$view&&$ctx['tabs'][$view][1]==='core.php?view='.$view,'canonical view '.$view);
    module_tabs_check(substr_count(sps_panel_context_html($ctx),'aria-current="page"')===1,'unique current tab '.$view);
}
$_GET=[];
foreach(['theme'=>'theme_editor','access'=>'accounts','pass'=>'accounts','factor'=>'accounts'] as $action=>$area)
    module_tabs_check(sps_panel_active('setting',null,null,$action)===$area,'settings owner '.$action);
module_tabs_check(sps_panel_context('setting','access')['active']==='login_settings','sign-in settings');
module_tabs_check(sps_panel_active('pages',null,null)==='publications'&&sps_panel_active('bloks',null,null)==='core','site navigation grouping');
module_tabs_check(sps_panel_active('module','news-digest',null,'cfg')==='modules','technical settings stay in module branch');
module_tabs_check(isset(sps_panel_links()['publications'],sps_panel_links()['contacts']),'enabled module workspaces visible');
Module::$disabled=['news-digest','telegram','max','contact-inbox'];
module_tabs_check(sps_panel_links()['publications'][1]==='core.php?view=content_records'&&!isset(sps_panel_links()['contacts']),'native publications available with modules disabled');

foreach(cms_core_admin_views() as $view) {
    $_GET=['view'=>$view];$area=cms_core_admin_area($view);
    $layout=sps_panel_layout($area,sps_panel_context('core','index'));
    module_tabs_check(isset(($layout['routes']+$layout['context']['tabs']+($layout['context']['subtabs']??[]))[$view]),'reachable layout view '.$view);
    module_tabs_check(($layout['context']['subactive']??$layout['routeActive']??$layout['context']['active'])===$view,'active layout view '.$view);
    if(in_array($area,['core','accounts','files'],true))
        module_tabs_check(count($layout['context']['tabs'])<=4&&isset($layout['children'][$layout['current']]),'only active branch tabs '.$view);
}
$_GET=['view'=>'site_builder','structure'=>'forum'];$structure=['tabs'=>['@blocks'=>'Blocks','forum'=>'Forum'],'tab'=>'forum','selected'=>null];
$layout=sps_panel_layout('core',sps_panel_context('core','index'),$structure);
module_tabs_check(array_keys($layout['context']['tabs'])===['forum']&&$layout['context']['active']==='forum','structure tabs replace generic navigation');
$structure['selected']=['id'=>str_repeat('a',32),'type_key'=>'forum-a','title'=>'Forum A','records_url'=>'core.php?view=content_records&ctype=forum-a&cset=forum-a','type_url'=>'core.php?view=content_types&ctype=forum-a','address'=>'/forum-a','access_url'=>'core.php?view=section_access&ctype=forum-a'];
$layout=sps_panel_layout('core',sps_panel_context('core','index'),$structure);
module_tabs_check($layout['selected']['title']==='Forum A'&&$layout['context']['tabs']===[]&&array_keys($layout['selected']['links'])===['site_builder','functions','blocks','navigation','public','content_types','section_access']&&$layout['selected']['links']['public'][1]==='/forum-a','selected structure has its own workspace and links');
$section=['id'=>str_repeat('a',32),'preset'=>'forum','type_key'=>'forum-a','title'=>'Forum A','records_url'=>'core.php?view=content_records&ctype=forum-a','type_url'=>'core.php?view=content_types&ctype=forum-a','access_url'=>'core.php?view=section_access&ctype=forum-a','address'=>'/forum-a'];
foreach(['blocks','content_types','section_access'] as $view) {
    $_GET=['view'=>$view];$layout=sps_panel_layout(cms_core_admin_area($view),sps_panel_context('core','index'),null,$section,$view);
    module_tabs_check($layout['selected']['title']==='Forum A'&&$layout['selected']['active']===$view&&array_keys($layout['selected']['links'])===['site_builder','functions','blocks','navigation','public','content_types','section_access']&&$layout['selected']['links']['public'][1]==='/forum-a','retained structure branch '.$view);
    module_tabs_check($layout['children']===[]&&$layout['context']['tabs']===[],'no unrelated tabs '.$view);
}
$section['settings_blocks']=[17=>['owner'=>'extension','label'=>'Extension · #17']];
$_GET=['view'=>'blocks','block_id'=>'17'];$layout=sps_panel_layout('core',sps_panel_context('core','index'),null,$section,'blocks');
module_tabs_check($layout['selected']['active']==='block:17'&&isset($layout['selected']['links']['block:17']),'active module placement uses its own settings entry');
parse_str(parse_url($layout['selected']['links']['block:17'][1],PHP_URL_QUERY),$query);
module_tabs_check($query===['view'=>'blocks','section_uid'=>$section['id'],'block_id'=>'17'],'module settings link is bound to the selected structure and placement');
unset($section['settings_blocks']);$layout=sps_panel_layout('core',sps_panel_context('core','index'),null,$section,'blocks');
module_tabs_check(!isset($layout['selected']['links']['block:17'])&&$layout['selected']['active']==='blocks','removed availability removes only the module entry');
$_GET=[];
echo "PASS: $n module navigation checks.\n";
