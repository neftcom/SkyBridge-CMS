<?php
require_once __DIR__.'/module-manifest.php';
require_once __DIR__.'/module-capability-catalog.php';
require_once __DIR__.'/module-discovery.php';
require_once dirname(__DIR__).'/ai/policy-format.php';
require_once __DIR__.'/module-api.php';
require_once __DIR__.'/module-groups.php';
require_once __DIR__.'/module-public-routes.php';
require_once __DIR__.'/module-package-layout.php';
// Deployed manifests are descriptive JSON, never executable installer code.
// Executable packages are deployment-owned. The admin installer can attach
// only a reviewed archive pinned independently by the deployment owner.
const CMS_MODULE_API=1;
const CMS_MODULE_CAPABILITIES=['search','public_addresses','media','backup','ai','presentation'];
function cms_module_id_valid($id): bool {
    return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;
}
// Built-in extensions keep their initial state; discovered packages start disabled.
function cms_module_requested_state(array $definition,array $state,string $id): bool {
    return empty($definition['optional'])||($state[$id]??($definition['default_enabled']??false))===true;
}
// Check the same package-removal policy for the owner view and the locked operation.
// Keep declared dependents and shared code references intact; never remove data.
function cms_module_removal_state(string $id,array $registry,array $row,?string $root=null,array $state=[]): string {
    $def=$registry[$id]??[];
    if(!cms_module_id_valid($id)||empty($def['optional'])||!empty($def['core'])||!empty($def['internal'])||empty($row['installed']))return 'module_remove_unavailable';
    if(($row['requested']??null)!==false)return 'module_remove_off';
    $root??=cms_module_code_root();$path=$root.'/'.$id;
    if(realpath($root)!==$root||realpath($path)!==$path||!is_dir($path))return 'module_remove_unavailable';
    foreach($registry as $other=>$entry) {
        if($other===$id)continue;
        if(cms_module_requested_state($entry,$state,$other)&&in_array($id,$entry['requires']??[],true))return 'module_remove_blocked';
        if(empty($entry['core'])&&!is_dir($root.'/'.$other))continue;
        foreach([...($entry['health_files']??[]),...array_values($entry['hook_files']??[])] as $file)
            if(str_starts_with($file,'modules/'.$id.'/'))return 'module_remove_blocked';
    }
    return is_writable($root)?'ready':'module_remove_host';
}
function cms_module_prefix(string $id): string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid module ID.');
    return 'mod_'.str_replace(['.','-'],'_',$id).'__';
}
const CMS_MODULE_PURPOSES=['output','input','library','component','standalone'];
function cms_module_code_root(): string {return dirname(__DIR__,2).'/modules';}
function cms_package_relative(string $id): string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid package ID.');
    require_once __DIR__.'/services.php';
    return (cms_core_package($id)?'system/core/':'modules/').$id;
}
function cms_package_directory(string $id): string {return dirname(__DIR__,2).'/'.cms_package_relative($id);}
function cms_module_action_names($value): array {
    if (!is_array($value)||!array_is_list($value)) throw new InvalidArgumentException('Invalid module actions.');
    foreach($value as $v) if (!is_string($v)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$v)) throw new InvalidArgumentException('Invalid action name.');
    return array_values(array_unique($value));
}
