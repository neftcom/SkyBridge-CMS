<?php
// The distribution owns these services. Modules consume them, not replace them.
function cms_core_services(): array {
    return [
        'database'=>'admin_database','modules'=>'modules','pages'=>'pages','navigation'=>'navigation',
        'users'=>'accounts','access'=>'access','locale'=>'language','hosts'=>'hosts',
        'files'=>'files','wysiwyg'=>'wysiwyg','search'=>'search','sitemap'=>'sitemap',
        'site_builder'=>'site_builder','typed_pages'=>'content_page','content'=>'content_records','content_types'=>'content_types','content_queries'=>'admin_query_service','content_views'=>'content_view','forms'=>'blocks','components'=>'components','branding'=>'branding','discussions'=>'content_comments','section_access'=>'section_access',
        'ai'=>'ai_connections','backups'=>'backups','history'=>'history','security'=>'access'
    ];
}
function cms_core_packages(): array {
    return ['file_manager','site-editor','content-blocks','mod.sitemap','diagnostics'];
}
function cms_core_package(string $id): bool {return in_array($id,cms_core_packages(),true);}

// Core-owned operation contracts: module dependencies, discovery and execution
// use the same registry. Handlers are never supplied by a module or model.
function cms_core_api_definitions(): array {
    require_once __DIR__.'/presentation-functions.php';
    $rules=array_fill_keys(array_keys(cms_presentation_catalog()['type_rules']),'flag');
    return [
        'search.query'=>['service'=>'search','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Search visible materials using an anonymous or server-verified session context.',
            'required'=>['q'],'fields'=>['q'=>'string','kind'=>'string','match'=>'string','sort'=>'string','size'=>'integer','p'=>'integer'],
            'result'=>['items'=>'array','total'=>'integer','number'=>'integer','pages'=>'integer','terms'=>'array','labels'=>'array'],'batch_handler'=>'cms_core_api_search_query_batch'],
        'search.evidence'=>['service'=>'search','version'=>1,'access'=>'public','effect'=>'read',
            'description'=>'Find exclusively public source excerpts for a natural-language question.',
            'required'=>['question'],'fields'=>['question'=>'string','limit'=>'integer'],'result'=>['sources'=>'array'],'batch_handler'=>'cms_core_api_search_evidence_batch'],
        'structures.catalog'=>['service'=>'site_builder','version'=>1,'access'=>'account','effect'=>'read',
            'description'=>'List structures and placement links authorized for the current account.',
            'required'=>[],'fields'=>[],'result'=>['structures'=>'array'],'coalesce'=>true,'handler'=>'cms_core_api_structure_catalog'],
        'content.management'=>['service'=>'content_types','version'=>1,'access'=>'account','effect'=>'read',
            'description'=>'Read delegated settings and allowed type/placement targets; select at most one type or block.',
            'required'=>[],'fields'=>['manage_type'=>'string','manage_block'=>'integer'],'result'=>['model'=>'array'],'coalesce'=>true,'handler'=>'cms_core_api_content_management'],
        'types.rules.write'=>['service'=>'content_types','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Replace delegated material-type rules at the expected revision.',
            'required'=>['type_key','revision','rules'],'fields'=>['type_key'=>'string','revision'=>'positive','rules'=>$rules],
            'result'=>['type_key'=>'string','revision'=>'positive','rules'=>$rules],'handler'=>'cms_core_api_type_rules_write'],
        'sitemap.page'=>['service'=>'sitemap','version'=>1,'access'=>'public','effect'=>'read',
            'description'=>'Read a page of public sitemap links.',
            'required'=>['number','size'],'fields'=>['number'=>'positive','size'=>'positive'],
            'result'=>['items'=>'array','number'=>'positive','pages'=>'positive'],'batch_handler'=>'cms_core_api_sitemap_batch'],
        'selection.query'=>['service'=>'content_queries','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Read authorized materials and replies in a configured selection.',
            'required'=>['config'],'fields'=>['config'=>'array'],'result'=>['title'=>'string','items'=>'array'],'batch_handler'=>'cms_core_api_selection_batch'],
        'placements.submission.write'=>['service'=>'site_builder','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Change whether a delegated placement accepts submissions at the expected block revision.',
            'required'=>['block_id','revision','accept_entries'],'fields'=>['block_id'=>'positive','revision'=>'positive','accept_entries'=>'flag'],
            'result'=>['block_id'=>'positive','revision'=>'positive','accept_entries'=>'flag'],'handler'=>'cms_core_api_placement_submission_write'],
        'content.placement.render'=>['service'=>'content','version'=>1,'access'=>'viewer','effect'=>'read','transport'=>'page_render',
            'description'=>'Internal browser projection of a live material placement, including form and editor state.',
            'required'=>['block_id','revision'],'fields'=>['block_id'=>'positive','revision'=>'positive'],
            'result'=>['model'=>'nullable_array','failed'=>'flag'],'batch_handler'=>'cms_core_api_content_placement_render_batch'],
        'module.placement.render'=>['service'=>'modules','version'=>1,'access'=>'viewer','effect'=>'read','transport'=>'page_render',
            'description'=>'Internal projection of a live placement by its own declared module provider.',
            'required'=>['block_id','revision'],'fields'=>['block_id'=>'positive','revision'=>'positive'],
            'result'=>['model'=>'nullable_array','failed'=>'flag'],'batch_handler'=>'cms_core_api_module_placement_render_batch'],
        'navigation.group.render'=>['service'=>'navigation','version'=>1,'access'=>'viewer','effect'=>'read','transport'=>'page_render',
            'description'=>'Internal navigation projection for the current page and verified viewer.',
            'required'=>['group'],'fields'=>['group'=>'string'],'result'=>['model'=>'array','context'=>'array'],
            'batch_handler'=>'cms_core_api_navigation_batch']
    ];
}
function cms_core_api_catalog(): array {
    return array_map(static function(array $definition): array {$definition['batch']=isset($definition['batch_handler']);unset($definition['handler'],$definition['batch_handler']);return $definition;},cms_core_api_definitions());
}
// Manifest declares the phase and allowed operations; actual typed arguments
// depend on the current placement. Only implemented phases are accepted.
function cms_core_api_data_requests(array $requirements,$phases,bool $ownRender=false): array {
    if (!is_array($phases)||!$phases||array_diff(array_keys($phases),['page.render']))
        throw new InvalidArgumentException('Invalid data request phase.');
    $catalog=cms_core_api_catalog();
    foreach($phases as $operations) {
        if (!is_array($operations)||!array_is_list($operations)||!$operations) throw new InvalidArgumentException('Invalid data requests.');
        $seen=[];
        foreach($operations as $operation) {
            if (!is_string($operation)||isset($seen[$operation])||
                (!isset($requirements[$operation])&&!($ownRender&&$operation==='module.placement.render'))||
                ($catalog[$operation]['effect']??null)!=='read')
                throw new InvalidArgumentException('Undeclared or non-read data request.');
            $seen[$operation]=true;
        }
    }
    return $phases;
}
function cms_core_api_requirements(array $uses,$requirements): array {
    if (!is_array($requirements)) throw new InvalidArgumentException('Invalid API requirements.');
    $catalog=cms_core_api_catalog();
    foreach($requirements as $name=>$version) {
        $operation=$catalog[$name]??null;
        if (!$operation||($operation['transport']??null)==='page_render'||$version!==$operation['version']||!in_array($operation['service'],$uses,true))
            throw new InvalidArgumentException('Incompatible core API operation or undeclared service.');
    }
    return $requirements;
}
