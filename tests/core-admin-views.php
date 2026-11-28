<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/admin-views.php';
require dirname(__DIR__).'/system/core/services.php';
$n=0;
function core_view_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$groups=cms_core_admin_groups();$views=cms_core_admin_views();
core_view_check(count($groups)===7,'seven groups');
core_view_check(count($views)===24&&count(array_unique($views))===count($views),'single owner of every view');
foreach($groups as $group=>$items) foreach($items as $view) core_view_check(cms_core_admin_group($view)===$group,'group '.$view);
foreach(['file_settings','file_upload','text_files','backup_files','ai_connections','ai_prompts'] as $view) {
    $s=cms_core_admin_service($view);
    core_view_check(is_array($s)&&str_starts_with($s['file'],'system/core/'),'fixed core controller '.$view);
    core_view_check(in_array('GET',$s['methods'],true)&&in_array('HEAD',$s['methods'],true)&&!in_array('DELETE',$s['methods'],true),'safe methods '.$view);
    core_view_check(in_array('POST',$s['methods'],true)===($view!=='file_settings'),'write policy '.$view);
}
foreach(['unknown','../system/global.dat','backups','blocks','components','branding','storage','ai'] as $view)
    core_view_check(cms_core_admin_service($view)===null,'no arbitrary include '.$view);
try {cms_core_admin_group('../bad');throw new LogicException('invalid group accepted');}
catch(InvalidArgumentException $expected) {core_view_check(true,'unknown view rejected');}
core_view_check(cms_core_packages()===['file_manager','site-editor','content-blocks','mod.sitemap'],'fixed components');
foreach(cms_core_packages() as $id) core_view_check(cms_core_package($id),'reserved '.$id);
core_view_check(!cms_core_package('file-manager')&&!cms_core_package('../site-editor')&&!cms_core_package('notes'),'external IDs not reserved');
echo "PASS: $n core administration and ownership checks.\n";
