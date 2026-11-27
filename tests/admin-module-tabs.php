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
module_tabs_check($all['tabs']===[] && $all['active']===null,'module list has no tabs');
module_tabs_check(!str_contains(sps_panel_context_html($all),'class="panel-tabs"'),'no empty nav rendered');
module_tabs_check(sps_panel_links()['modules'][1]==='modules.php','sidebar owns list');
foreach (Module::registry() as $id=>$def) {
    $details=sps_admin_module_tabs($id,'index',true);
    $expected=['details'=>['Сведения','modules.php?act=info&module='.rawurlencode($id)]];
    if (Module::isAdminPage($id)) foreach ($def['technical'] ?? [] as $view=>$label)
        $expected['technical-'.$view]=[$label,sps_admin_module_url($id,$view)];
    module_tabs_check($details['tabs']===$expected && $details['active']==='details',$id.' details');
    $html=sps_panel_context_html($details);
    module_tabs_check(!str_contains($html,'Установленные модули') && substr_count($html,'aria-current="page"')===1,$id.' no duplicate list tab');
    if (Module::isAdminPage($id)) foreach ($def['technical'] ?? [] as $view=>$label) {
        $context=sps_admin_workspace_context($id,$view);
        module_tabs_check($context['tabs']===$expected && $context['active']==='technical-'.$view,$id.' '.$view);
        module_tabs_check(substr_count(sps_panel_context_html($context),'aria-current="page"')===1,$id.' active tab');
    }
}
Module::$disabled=['telegram'];
$disabled=sps_admin_module_tabs('telegram','index',true);
module_tabs_check(array_keys($disabled['tabs'])===['details'],'disabled module details only');
echo "PASS: $n module navigation checks.\n";
