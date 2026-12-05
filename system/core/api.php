<?php
require_once __DIR__.'/services.php';
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/api-read-plan.php';
require_once __DIR__.'/security.php';
require_once dirname(__DIR__).'/public-search.php';

// A server adapter chooses anonymous or current browser session. Neither the
// operation arguments nor a model can construct a principal by account ID.
final class CmsCoreApiContext {
    private function __construct(private ?PDO $db,private ?string $siteOrigin,private ?object $page=null,private ?object $config=null,private bool $background=false,private bool $owner=false) {}
    public static function anonymous(?string $origin=null): self {return new self(null,$origin);}
    public static function session(PDO $db,?string $origin=null): self {return new self($db,$origin);}
    // Only the server page renderer constructs this context. It is not a
    // module or external API grant: browser models can contain CSRF tokens.
    public static function pageRender(?PDO $db,object $page,?object $config=null): self {return new self($db,null,$page,$config);}
    public static function background(PDO $db): self {return new self($db,null,null,null,true);}
    // This context is constructed only by the owner administration adapter;
    // authorization is repeated on each owner-only read, never by a request ID.
    public static function owner(PDO $db): self {return new self($db,null,null,null,false,true);}
    public function isOwner(): bool {return $this->owner;}
    public function isBackground(): bool {return $this->background;}
    public function renderConfig(): ?object {return $this->config;}
    public function renderPage(): ?object {return $this->page;}
    public function database(): ?PDO {return $this->db;}
    public function origin(): string {
        require_once dirname(__DIR__).'/site-origin.php';
        $origin=cms_security_origin($this->siteOrigin??sps_site_origin_configured());
        if ($origin===null||!str_starts_with($origin,'https://')) throw new InvalidArgumentException('Invalid API site origin.');
        return $origin;
    }
}
function cms_core_api_type(mixed $value,string|array $type): bool {
    if (is_array($type)) {
        if (array_keys($type)===['$list']) {
            if (!is_array($value)||!array_is_list($value)) return false;
            foreach($value as $item) if (!cms_core_api_type($item,$type['$list'])) return false;
            return true;
        }
        if (!is_array($value)||array_diff_key($value,$type)||array_diff_key($type,$value)) return false;
        foreach($type as $key=>$field) if (!cms_core_api_type($value[$key],$field)) return false;
        return true;
    }
    return match($type) {'string'=>is_string($value),'integer'=>is_int($value),'array'=>is_array($value),
        'positive'=>is_int($value)&&$value>0,'boolean'=>is_bool($value),'flag'=>$value===0||$value===1,'nullable_array'=>$value===null||is_array($value),
        'nullable_string'=>$value===null||is_string($value),'nullable_integer'=>$value===null||is_int($value),
        'nullable_boolean'=>$value===null||is_bool($value),default=>false};
}
function cms_core_api_input(string $operation,array $input): array {
    $contract=cms_core_api_definitions()[$operation]??null;
    if ($contract===null||array_diff(array_keys($input),array_keys($contract['fields']))||array_diff($contract['required'],array_keys($input)))
        throw new InvalidArgumentException('Unknown core operation or invalid arguments.');
    foreach($input as $key=>$value) if (!cms_core_api_type($value,$contract['fields'][$key]))
        throw new InvalidArgumentException('Invalid core operation argument type.');
    return $input;
}
// Public operations never inherit a browser session. Writes require the
// trusted browser transport and an owned transaction. No model or module
// declaration can turn a read or a request parameter into a write grant.
function cms_core_api_call(string $operation,array $input,?CmsCoreApiContext $context=null,?int $version=null): array {
    if (str_starts_with($operation,'module.')) cms_module_api_assert_caller($operation,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $def=cms_core_api_definitions()[$operation]??null;
    if ($version!==null&&($def['version']??null)!==$version) throw new InvalidArgumentException('Operation version unavailable.');
    if (($def['effect']??null)==='read') return cms_core_api_read_many($operation,[$input],$context)[0];
    return cms_core_api_write($operation,$input,$context);
}
function cms_core_api_read_many(string $operation,array $inputs,?CmsCoreApiContext $context=null): array {
    if (str_starts_with($operation,'module.')) cms_module_api_assert_caller($operation,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if ((cms_core_api_definitions()[$operation]['effect']??null)!=='read') throw new InvalidArgumentException('Batch requires a read operation.');
    $plan=cms_core_api_read_plan([$operation=>$inputs],$context);
    if (isset($plan['failed'][$operation])) throw $plan['failed'][$operation];
    return $plan['results'][$operation];
}
// Existing scalar and flat batch calls lower into the same graph as page
// placements. Keep their result/error contract, not a second executor.
function cms_core_api_read_plan(array $groups,?CmsCoreApiContext $context=null): array {
    if (!$groups) throw new InvalidArgumentException('Empty read plan.');
    $jobs=[];$targets=[];
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    foreach($groups as $operation=>$inputs) {
        if (is_string($operation)&&str_starts_with($operation,'module.')) cms_module_api_assert_caller($operation,$caller);
        if (!is_string($operation)||!is_array($inputs)||!array_is_list($inputs)||!$inputs)
            throw new InvalidArgumentException('Invalid read plan group.');
        foreach($inputs as $input) {
            if (!is_array($input)) throw new InvalidArgumentException('Invalid operation input.');
            $targets[$operation][]=count($jobs);
            $jobs[]=['read'=>['operation'=>$operation,'input'=>$input]];
        }
    }
    $plan=cms_core_api_read_jobs($jobs,$context);$results=[];$failed=[];
    foreach($targets as $operation=>$ids) {
        $rows=[];
        foreach($ids as $id) {
            if (isset($plan['failed'][$id])) {$failed[$operation]=$plan['failed'][$id];break;}
            $rows[]=$plan['results'][$id]['read'];
        }
        if (!isset($failed[$operation])) $results[$operation]=$rows;
    }
    return compact('results','failed');
}
function cms_core_api_compile_read_job(array $requests): array {
    return cms_read_job_compile($requests,cms_core_api_definitions(),'cms_core_api_type');
}
// Compile every job before opening the snapshot. One actor is resolved for
// all waves; public operations never inherit an actor. A module provider
// receives only the shared guarded database snapshot for its declared read.
function cms_core_api_read_jobs(array $jobs,?CmsCoreApiContext $context=null): array {
    if (!$jobs) throw new InvalidArgumentException('Empty read plan.');
    $context??=CmsCoreApiContext::anonymous();
    if ($context->isBackground()) throw new DomainException('Background context is not a browser read grant.');
    $sessionDb=$context->database();$db=$sessionDb;
    $defs=cms_core_api_definitions();$compiled=[];$needsActor=false;
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    foreach($jobs as $id=>$requests) {
        if (!is_array($requests)) throw new InvalidArgumentException('Invalid read job.');
        $compiled[$id]=cms_read_job_compile($requests,$defs,'cms_core_api_type');
        foreach($requests as $node) if (str_starts_with($node['operation'],'module.')) cms_module_api_assert_caller($node['operation'],$caller);
        foreach($requests as $node) $needsActor=$needsActor||$defs[$node['operation']]['access']!=='public';
    }
    if ($db===null&&defined('DR')) {
        require_once __DIR__.'/db.php';
        if (cms_db_exists()) $db=cms_db();
    }
    $read=static function() use($compiled,$defs,$db,$sessionDb,$context,$needsActor): array {
        $actor=null;
        if ($sessionDb!==null&&$needsActor&&!$context->isOwner()) {
            require_once __DIR__.'/content-access.php';
            $actor=cms_account_session_actor($sessionDb);
        }
        return cms_read_jobs_execute($compiled,static function(string $operation,array $inputs) use($defs,$db,$context,$actor): array {
            $def=$defs[$operation];$public=$def['access']==='public';
            if ($def['access']==='account'&&$actor===null) throw new DomainException('API access denied.');
            if ($def['access']==='owner'&&(!$context->isOwner()||$db===null||$db!==$context->database()))
                throw new DomainException('Owner API context denied.');
            if (($def['transport']??null)==='page_render'&&$context->renderPage()===null) throw new DomainException('Page render context required.');
            return cms_core_api_dispatch($def,$inputs,$context,$public&&!isset($def['module_owner'])?null:$db,$public?null:$actor);
        },'cms_core_api_input');
    };
    return $db!==null&&!$db->inTransaction()?cms_transaction($db,static fn(PDO $db)=>$read()):$read();
}
function cms_core_api_dispatch(array $definition,array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $background=($definition['transport']??null)==='background_db';
    if ($background!==$context->isBackground()||($background&&($db===null||$db!==$context->database()||!$db->inTransaction()||$actor===null)))
        throw new DomainException('Invalid background operation context.');
    if (isset($definition['module_owner'])) {
        require_once __DIR__.'/module-api.php';
        $results=cms_module_api_batch($definition,$inputs,$db,$actor,$context->isOwner()&&$context->database()===$db);
    } elseif (isset($definition['batch_handler'])) $results=($definition['batch_handler'])($inputs,$context,$db,$actor);
    else {
        $results=[];$shared=[];
        foreach($inputs as $input) {
            if (!empty($definition['coalesce'])) {
                ksort($input);$key=serialize($input);
                $results[]=$shared[$key]??=$definition['handler']($input,$context,$db,$actor);
            } else $results[]=$definition['handler']($input,$context,$db,$actor);
        }
    }
    if (!array_is_list($results)||count($results)!==count($inputs)) throw new LogicException('Invalid core API batch result.');
    return array_map(static function(array $result) use($definition): array {
        foreach($definition['result'] as $name=>$type) if (!array_key_exists($name,$result)||!cms_core_api_type($result[$name],$type))
            throw new LogicException('Invalid core API result.');
        return array_intersect_key($result,$definition['result']);
    },$results);
}
// All session-scoped domain APIs use one context rule. Anonymous viewer
// operations may use the dispatcher's read snapshot; account operations must
// use exactly the connection in the authenticated context.
function cms_core_api_require_context(CmsCoreApiContext $context,?PDO $db,?int $actor,bool $write,bool $account): void {
    if ($db===null||!$db->inTransaction()||$context->isBackground()||
        (($account||$write)&&$actor===null)||
        ($context->database()!==null&&$context->database()!==$db)||
        ($actor!==null&&$context->database()!==$db)||
        ($GLOBALS['cms_host']['origin']??null)!==$context->origin())
        throw new DomainException('API context denied.');
}
// The existing browser write boundary is also used by the trusted multipart
// adapter. Callables are core code, never manifest or request values.
function cms_core_api_browser_write_database(CmsCoreApiContext $context): PDO {
    $db=$context->database();
    if ($context->isBackground()||$db===null||$db->inTransaction()) throw new DomainException('Write context denied.');
    $origin=$GLOBALS['cms_host']['origin']??'';
    if (!is_string($origin)||$context->origin()!==$origin||!cms_security_user_post($_SERVER,defined('HTTPS')&&HTTPS,$origin,$_COOKIE['__Host-cms_user']??null,$_POST['csrf']??null))
        throw new DomainException('Request denied.');
    return $db;
}
function cms_core_api_browser_actor(PDO $db): int {
    require_once __DIR__.'/content-access.php';
    return cms_account_session_actor($db)??throw new DomainException('API access denied.');
}
function cms_core_api_browser_write(CmsCoreApiContext $context,callable $execute): array {
    $db=cms_core_api_browser_write_database($context);
    require_once dirname(__DIR__).'/content-backup.php';
    $lock=sps_backup_lock(false);
    try {return cms_transaction($db,static function(PDO $db) use($execute): array {
        return $execute($db,cms_core_api_browser_actor($db));
    });} finally {fclose($lock);}
}
function cms_core_api_write(string $operation,array $input,?CmsCoreApiContext $context): array {
    $input=cms_core_api_input($operation,$input);
    $definition=cms_core_api_definitions()[$operation];
    if ($definition['effect']!=='write'||$definition['access']!=='account'||($definition['transport']??null)!=='browser_post'||$context===null)
        throw new DomainException('Write context denied.');
    return cms_core_api_browser_write($context,static fn(PDO $db,int $actor)=>
        cms_core_api_dispatch($definition,[$input],$context,$db,$actor)[0]);
}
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
    $jobs=cms_core_api_scheduler_list($input,$context,$db,$actor)['jobs'];
    return ['jobs'=>array_map(static fn(array $row)=>array_diff_key($row,['last_result'=>true]),$jobs)];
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
