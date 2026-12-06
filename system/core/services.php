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
        'site_builder'=>'site_builder','typed_pages'=>'content_page','content'=>'content_records','content_types'=>'content_types','content_queries'=>'admin_query_service','content_views'=>'content_view','forms'=>'blocks','components'=>'components','branding'=>'branding','discussions'=>'content_comments','section_access'=>'section_access',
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

// Built-in contracts and validated module declarations are merged into one
// catalog. JSON and model arguments never select an executable handler.
function cms_core_builtin_api_definitions(): array {
    require_once __DIR__.'/presentation-functions.php';
    $rules=array_fill_keys(array_keys(cms_presentation_catalog()['type_rules']),'flag');
    $job=['job_id'=>'string','operation'=>'string','state'=>'string','execute_at'=>'positive','available_at'=>'positive','attempts'=>'integer','revision'=>'positive','repeat_seconds'=>'integer','occurrence_at'=>'positive','last_result'=>'nullable_array'];
    return [
        'search.query'=>['service'=>'search','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Search visible materials using an anonymous or server-verified session context.',
            'required'=>['q'],'fields'=>['q'=>'string','kind'=>'string','match'=>'string','sort'=>'string','size'=>'integer','p'=>'integer'],
            'result'=>['items'=>'array','total'=>'integer','number'=>'integer','pages'=>'integer','terms'=>'array','labels'=>'array'],'batch_handler'=>'cms_core_api_search_query_batch'],
        'search.evidence'=>['service'=>'search','version'=>1,'access'=>'public','effect'=>'read','ai_public'=>true,
            'description'=>'Find exclusively public source excerpts for a natural-language question.',
            'required'=>['question'],'fields'=>['question'=>'string','limit'=>'integer'],'result'=>['sources'=>['$list'=>['url'=>'string','title'=>'string','kind'=>'string','text'=>'string','score'=>'integer','hits'=>'integer']]],'batch_handler'=>'cms_core_api_search_evidence_batch'],
        'structures.catalog'=>['service'=>'site_builder','version'=>1,'access'=>'account','effect'=>'read','ai_account'=>true,
            'description'=>'List structures and placement links authorized for the current account.',
            'required'=>[],'fields'=>[],'result'=>['structures'=>['$list'=>['title'=>'string','url'=>'string','mask'=>'integer']]],'coalesce'=>true,'handler'=>'cms_core_api_structure_catalog'],
        'content.management'=>['service'=>'content_types','version'=>1,'access'=>'account','effect'=>'read',
            'description'=>'Read delegated settings and allowed type/placement targets; select at most one type or block.',
            'required'=>[],'fields'=>['manage_type'=>'string','manage_block'=>'integer'],'result'=>['model'=>'array'],'coalesce'=>true,'handler'=>'cms_core_api_content_management'],
        'types.rules.write'=>['service'=>'content_types','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Replace delegated material-type rules at the expected revision.',
            'required'=>['type_key','revision','rules'],'fields'=>['type_key'=>'string','revision'=>'positive','rules'=>$rules],
            'result'=>['type_key'=>'string','revision'=>'positive','rules'=>$rules],'handler'=>'cms_core_api_type_rules_write'],
        'public_addresses.page'=>['service'=>'public_addresses','version'=>1,'access'=>'public','effect'=>'read','ai_public'=>true,
            'description'=>'Read a page of publicly discoverable canonical addresses; independent of Sitemap.',
            'required'=>['number','size'],'fields'=>['number'=>'positive','size'=>'positive'],
            'result'=>['items'=>['$list'=>['url'=>'string','title'=>'string','modified'=>'integer','child'=>'boolean']],'number'=>'positive','pages'=>'positive'],
            'batch_handler'=>'cms_core_api_public_addresses_batch'],
        'selection.query'=>['service'=>'content_queries','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Read authorized materials and replies in a configured selection.',
            'required'=>['config'],'fields'=>['config'=>'array'],'result'=>['title'=>'string','items'=>'array'],'batch_handler'=>'cms_core_api_selection_batch'],
        'placements.submission.write'=>['service'=>'site_builder','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Change whether a delegated placement accepts submissions at the expected block revision.',
            'required'=>['block_id','revision','accept_entries'],'fields'=>['block_id'=>'positive','revision'=>'positive','accept_entries'=>'flag'],
            'result'=>['block_id'=>'positive','revision'=>'positive','accept_entries'=>'flag'],'handler'=>'cms_core_api_placement_submission_write'],
        'content.placements.catalog'=>['service'=>'content_queries','version'=>1,'access'=>'account','effect'=>'read','ai_account'=>true,
            'description'=>'List accessible material placements on the current site origin; returns block IDs and revisions for material reads.',
            'required'=>['number','size'],'fields'=>['number'=>'positive','size'=>'positive'],
            'result'=>['items'=>['$list'=>['block_id'=>'positive','revision'=>'positive','title'=>'string','type'=>'string','view'=>'string','href'=>'string']],'number'=>'positive','pages'=>'positive'],
            'batch_handler'=>'cms_core_api_content_placements_catalog'],
        'content.placement.read'=>['service'=>'content_queries','version'=>1,'access'=>'account','effect'=>'read','ai_account'=>true,
            'description'=>'Read published visible materials in a live placement at its revision. Supply entry_id for detail and optionally entry_revision; no private fields, binary file paths, or drafts.',
            'required'=>['block_id','revision','number','size'],'fields'=>['block_id'=>'positive','revision'=>'positive','number'=>'positive','size'=>'positive','entry_id'=>'string','entry_revision'=>'positive'],
            'result'=>['available'=>'boolean','items'=>['$list'=>['entry_id'=>'string','revision'=>'positive','type'=>'string','title'=>'string','title_locale'=>'string','summary'=>'string','summary_locale'=>'string','body'=>'string','body_locale'=>'string','fields'=>['$list'=>['key'=>'string','title'=>'string','kind'=>'string','value'=>'string']],'href'=>'string']],'total'=>'integer','number'=>'positive','pages'=>'positive'],
            'coalesce'=>true,'handler'=>'cms_core_api_content_placement_read'],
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
            'batch_handler'=>'cms_core_api_navigation_batch'],
        'scheduler.enqueue'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Schedule an authorized registered transactional operation with an idempotency key and UTC execution time.',
            'required'=>['operation','input','execute_at','request_key'],'fields'=>['operation'=>'string','input'=>'array','execute_at'=>'positive','request_key'=>'string','repeat_seconds'=>'positive'],
            'result'=>$job,'handler'=>'cms_core_api_scheduler_enqueue'],
        'scheduler.list'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'read',
            'description'=>'Read only the current account’s scheduled operation metadata.',
            'required'=>[],'fields'=>[],'result'=>['jobs'=>'array'],'coalesce'=>true,'handler'=>'cms_core_api_scheduler_list'],
        'scheduler.metadata'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'read','ai_account'=>true,
            'description'=>'Read current account scheduled job metadata without inputs, results or credentials.',
            'required'=>[],'fields'=>[],'result'=>['jobs'=>['$list'=>array_diff_key($job,['last_result'=>true])]],'coalesce'=>true,'handler'=>'cms_core_api_scheduler_metadata'],
        'scheduler.cancel'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Cancel an owned queued, paused or leased operation at its expected revision.',
            'required'=>['job_id','revision'],'fields'=>['job_id'=>'string','revision'=>'positive'],'result'=>$job,'handler'=>'cms_core_api_scheduler_cancel'],
        'scheduler.pause'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Pause an owned operation and invalidate any outstanding lease.',
            'required'=>['job_id','revision'],'fields'=>['job_id'=>'string','revision'=>'positive'],
            'result'=>$job,'handler'=>'cms_core_api_scheduler_pause'],
        'scheduler.resume'=>['service'=>'scheduler','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post',
            'description'=>'Resume an owned paused operation after renewed authorization.',
            'required'=>['job_id','revision'],'fields'=>['job_id'=>'string','revision'=>'positive'],
            'result'=>$job,'handler'=>'cms_core_api_scheduler_resume'],
        'content.archive'=>['service'=>'content','version'=>1,'access'=>'account','effect'=>'write','transport'=>'background_db',
            'description'=>'Archive a material at its expected revision under the current domain moderation grant.',
            'required'=>['type_key','entry_id','revision'],'fields'=>['type_key'=>'string','entry_id'=>'string','revision'=>'positive'],
            'result'=>['entry_id'=>'string','revision'=>'positive','state'=>'string'],
            'authorize'=>'cms_scheduler_archive_authorize','handler'=>'cms_core_api_background_archive'],
        'content.publish'=>['service'=>'content','version'=>1,'access'=>'account','effect'=>'write','transport'=>'background_db',
            'description'=>'Publish a material at its expected revision and not-before date under current moderation rights.',
            'required'=>['type_key','entry_id','revision'],'fields'=>['type_key'=>'string','entry_id'=>'string','revision'=>'positive'],
            'result'=>['entry_id'=>'string','revision'=>'positive','state'=>'string'],
            'authorize'=>'cms_scheduler_publish_authorize','handler'=>'cms_core_api_background_publish'],
        'events.observe'=>['service'=>'events','version'=>1,'access'=>'account','effect'=>'write','transport'=>'background_db','repeatable'=>true,'retain_result'=>true,
            'description'=>'Record the current public event generation without acknowledging a module subscription.',
            'required'=>['kind'],'fields'=>['kind'=>'string'],'result'=>['kind'=>'string','generation'=>'integer','observed_at'=>'positive'],
            'authorize'=>'cms_scheduler_observe_authorize','handler'=>'cms_core_api_background_observe']
    ]+cms_calculation_api_definitions()+cms_project_api_definitions()+cms_workspace_api_definitions()+cms_core_block_api_definitions();
}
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

