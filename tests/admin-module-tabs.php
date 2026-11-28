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
module_tabs_check(array_keys($all['tabs'])===['overview','materials','services','structure'] && $all['active']==='overview','module overview and registry groups');
module_tabs_check(substr_count(sps_panel_context_html($all),'aria-current="page"')===1,'overview active');
foreach (['materials','services','structure'] as $group) {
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
$settings=sps_panel_context('setting','index');
module_tabs_check(array_keys($settings['tabs'])===['index','theme','factor','pass'],'theme belongs to global settings');
module_tabs_check(sps_panel_context('setting','theme')['active']==='theme'&&sps_admin_settings_owner('theme')===null,'theme independent of removed module');
module_tabs_check(sps_panel_context('files','trash')['active']==='trash','file workspace uses shared navigation');
echo "PASS: $n module navigation checks.\n";
