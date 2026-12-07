<?php
require_once __DIR__.'/module-evidence.php';
// Internal companion of api.php; loaded by its existing entry.
function cms_core_api_search_query_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/search.php';
    // Search resolves files and pages in the current site's connection; never
    // authorize against a different database supplied by a trusted adapter.
    if ($db!==null&&$db!==cms_db()) throw new LogicException('Mismatched API site database.');
    return cms_search_queries($inputs,$actor);
}
function cms_core_api_search_evidence_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/search.php';
    return cms_search_evidence_rank_many(sps_search_public_items('all'),$inputs,$context->origin());
}
function cms_core_api_structure_catalog(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/site-section-routes.php';
    return ['structures'=>cms_account_structure_catalog($db,$actor,$context->origin())];
}
function cms_core_api_content_management(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    return ['model'=>cms_content_manage_model($db,$actor,$input)];
}
function cms_core_api_public_addresses_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/public-addresses.php';
    require_once __DIR__.'/output-format.php';
    return cms_iterable_pages(cms_public_address_rows(),$inputs);
}
function cms_core_api_selection_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/selection-block.php';
    $db??=cms_db();if ($db!==cms_db()) throw new LogicException('Mismatched API site database.');
    return cms_selection_models($db,array_column($inputs,'config'),cms_content_locale(),$actor);
}
function cms_core_api_content_placements_catalog(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-api-read.php';
    if ($db===null||$actor===null||($GLOBALS['cms_host']['origin']??null)!==$context->origin()) throw new DomainException('Placement API context denied.');
    return cms_content_api_catalog($db,$actor,$inputs,cms_content_locale());
}
function cms_core_api_content_placement_read(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-api-read.php';
    if ($db===null||$actor===null||($GLOBALS['cms_host']['origin']??null)!==$context->origin()) throw new DomainException('Placement API context denied.');
    return cms_content_api_read($db,$actor,$input,cms_content_locale());
}
function cms_core_api_type_rules_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    require_once __DIR__.'/scheduler.php';
    $result=cms_content_manage_type_rules_inside($db,$actor,$input['type_key'],$input['revision'],$input['rules']);
    cms_core_event_append($db,'types.rules.changed',$actor,$result['type_key'],$result['revision'],time());
    return $result;
}
function cms_core_api_placement_submission_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    require_once __DIR__.'/scheduler.php';
    $result=cms_content_manage_placement_inside($db,$actor,$input['block_id'],$input['revision'],$input['accept_entries']);
    if ($result['revision']!==$input['revision']) cms_core_event_append($db,'placements.submission.changed',$actor,(string)$result['block_id'],$result['revision'],time());
    return $result;
}
function cms_core_api_content_placement_render_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-block.php';
    require_once __DIR__.'/blocks.php';
    $page=$context->renderPage();
    if ($page===null||$db===null||$db!==cms_db()||!$db->inTransaction()) throw new DomainException('Invalid placement render context.');
    return cms_content_block_models($db,$page,$inputs,$actor);
}
function cms_core_api_module_placement_render_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/blocks.php';
    $page=$context->renderPage();
    if ($page===null||$db===null||$db!==cms_db()||!$db->inTransaction()) throw new DomainException('Invalid module render context.');
    return cms_block_module_models($db,$page,$inputs,$actor);
}
function cms_core_api_navigation_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/navigation-view.php';
    $page=$context->renderPage();
    if ($page===null||($db!==null&&($db!==cms_db()||!$db->inTransaction()))) throw new DomainException('Invalid navigation render context.');
    $config=$context->renderConfig()??$GLOBALS['Config']??(object)['indexPage'=>'index','template'=>'base-minimal'];
    $groups=array_map('cms_nav_id',array_column($inputs,'group'));
    return cms_nav_group_plan($groups,static fn(array $unique): array=>cms_nav_read_models($db,$page,$config,$unique,$actor));
}

function cms_core_api_scheduler_enqueue(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_enqueue($db,$actor,$input['request_key'],$input['operation'],$input['input'],$input['execute_at'],time(),$input['repeat_seconds']??0);
}
function cms_core_api_scheduler_list(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return ['jobs'=>cms_scheduler_list($db,$actor)];
}
function cms_core_api_scheduler_metadata(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_core_api_require_context($context,$db,$actor,false,true);
    require_once __DIR__.'/scheduler-analysis.php';
    return ['jobs'=>array_values(array_map('cms_scheduler_metadata_projection',cms_scheduler_metadata_rows($db,$actor)))];
}
function cms_core_api_scheduler_cancel(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_cancel($db,$actor,$input['job_id'],$input['revision'],time());
}
function cms_core_api_background_archive(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_archive($db,$actor,$input);
}
function cms_core_api_background_publish(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_publish($db,$actor,$input);
}
function cms_core_api_scheduler_pause(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_control($db,$actor,$input['job_id'],$input['revision'],time(),'pause');
}
function cms_core_api_scheduler_resume(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_control($db,$actor,$input['job_id'],$input['revision'],time(),'resume');
}
function cms_core_api_background_observe(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/scheduler.php';
    return cms_scheduler_observe($db,$actor,$input);
}

function cms_core_api_calculation_catalog(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    require_once __DIR__.'/calculations.php';
    return ['operations'=>cms_calculation_catalogue($db,$actor)];
}
function cms_core_api_calculation_run(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    require_once __DIR__.'/calculations.php';
    return cms_calculation_run($db,$actor,$input['operation'],$input['operation_version'],$input['inputs']);
}
function cms_core_api_calculation_submit(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,true,true);
    require_once __DIR__.'/calculations.php';
    return cms_calculation_submit_inside($db,$actor,$input['operation'],$input['operation_version'],$input['inputs'],$input['request_key'],$input['execute_at'],time(),$input['executor']??'local');
}
function cms_core_api_calculation_status(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    require_once __DIR__.'/calculations.php';
    return cms_calculation_status($db,$actor,$input['job_id'],$input['operation'],$input['operation_version']);
}
function cms_core_api_calculation_results(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    require_once __DIR__.'/calculations.php';
    return cms_calculation_results($db,$actor,$input['job_id'],$input['operation'],$input['operation_version'],$input['after'],$input['size']);
}

function cms_core_api_calculation_evidence(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,false,true);
    if($context->isNative()) throw new DomainException('Native evidence transport is not granted.');
    require_once __DIR__.'/calculation-evidence.php';
    return cms_calculation_evidence($db,$actor,$input);
}

function cms_core_api_calculation_control(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,true,true);
    require_once __DIR__.'/calculations.php';
    return cms_calculation_control_inside($db,$actor,$input['job_id'],$input['operation'],$input['operation_version'],$input['revision'],$input['action'],time());
}

function cms_core_api_calculation_export(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    cms_core_api_require_context($context,$db,$actor,true,true);
    require_once __DIR__.'/calculation-export.php';
    return cms_calculation_export_inside($db,$actor,$input);
}
