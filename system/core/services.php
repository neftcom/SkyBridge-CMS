<?php
require_once __DIR__.'/project-api.php';
require_once __DIR__.'/workspace-api.php';
require_once __DIR__.'/service-blocks.php';
require_once __DIR__.'/service-block-api.php';
require_once __DIR__.'/calculation-format.php';
// The distribution owns these services. Modules consume them, not replace them.
function cms_core_services(): array {
    $services=[
        'database'=>'admin_database','modules'=>'modules','pages'=>'pages','navigation'=>'navigation',
        'users'=>'accounts','access'=>'access','locale'=>'language','hosts'=>'hosts',
        'files'=>'files','wysiwyg'=>'wysiwyg','search'=>'search','public_addresses'=>'public_addresses','output_format'=>'output_format',
        'site_builder'=>'site_builder','typed_pages'=>'content_page','content'=>'content_records','content_types'=>'content_types','content_queries'=>'admin_query_service','content_views'=>'content_view','forms'=>'blocks','components'=>'components','visualizer'=>'visualizer','branding'=>'branding','discussions'=>'content_comments','section_access'=>'section_access','paid_access'=>'access',
        'network'=>'network_connections','messaging'=>'messaging_connections','delivery'=>'delivery','ai'=>'ai_connections','events'=>'events','scheduler'=>'scheduler','calculations'=>'scheduler','backups'=>'backups','history'=>'history','security'=>'access','diagnostics'=>'diagnostics'
    ];
    foreach(cms_core_service_blocks() as $id=>$block) {
        if(isset($services[$id])) throw new RuntimeException('Core service block collision: '.$id);
        $services[$id]=$id;
    }
    return $services;
}
function cms_core_packages(): array {
    return ['file_manager','site-editor','content-blocks','diagnostics'];
}
function cms_core_package(string $id): bool {return in_array($id,cms_core_packages(),true);}

require_once __DIR__.'/service-catalog.php';
function cms_core_api_definitions(): array {
    require_once __DIR__.'/module-catalog.php';
    require_once __DIR__.'/module-api.php';
    return cms_core_builtin_api_definitions()+cms_module_api_definitions(cms_module_discovery()['packages']);
}
function cms_core_api_catalog(): array {
    return array_map(static function(array $definition): array {$definition['batch']=isset($definition['batch_handler']);unset($definition['handler'],$definition['batch_handler'],$definition['authorize'],$definition['module_operation'],$definition['block_operation']);if(isset($definition['block_owner'])) $definition['available']=cms_core_service_block_state($definition['block_owner'])==='ready';return $definition;},cms_core_api_definitions());
}
// Manifest declares the phase and allowed operations; actual typed arguments
// depend on the current placement. Only implemented phases are accepted.
function cms_core_api_data_requests(array $requirements,$phases,bool $ownRender=false,?array $declaring=null): array {
    if (!is_array($phases)||!$phases||array_diff(array_keys($phases),['page.render']))
        throw new InvalidArgumentException('Invalid data request phase.');
    $catalog=$declaring===null?cms_core_api_definitions():cms_core_builtin_api_definitions();
    foreach($phases as $operations) {
        if (!is_array($operations)||!array_is_list($operations)||!$operations) throw new InvalidArgumentException('Invalid data requests.');
        $seen=[];
        foreach($operations as $operation) {
            if (!is_string($operation)||isset($seen[$operation])||
                (!isset($requirements[$operation])&&!($ownRender&&$operation==='module.placement.render'))||
                (($catalog[$operation]['effect']??null)!=='read'&&!($declaring!==null&&isset($requirements[$operation])&&cms_module_api_name($operation)!==null&&!isset($catalog[$operation]))))
                throw new InvalidArgumentException('Undeclared or non-read data request.');
            $seen[$operation]=true;
        }
    }
    return $phases;
}
function cms_core_api_requirements(array $uses,$requirements,?array $declaring=null): array {
    if (!is_array($requirements)) throw new InvalidArgumentException('Invalid API requirements.');
    $catalog=$declaring===null?cms_core_api_definitions():cms_core_builtin_api_definitions();
    foreach($requirements as $name=>$version) {
        if (!is_string($name)||!is_int($version)) throw new InvalidArgumentException('Invalid API dependency.');
        if ($declaring!==null&&!isset($catalog[$name])&&cms_module_api_name($name)!==null) {
            cms_module_api_reference($declaring,$name,$version);continue;
        }
        $operation=$catalog[$name]??null;
        if (!$operation||in_array($operation['transport']??null,['page_render','background_db'],true)||$version!==$operation['version']||!in_array($operation['service'],$uses,true))
            throw new InvalidArgumentException('Incompatible core API operation or undeclared service.');
    }
    return $requirements;
}

