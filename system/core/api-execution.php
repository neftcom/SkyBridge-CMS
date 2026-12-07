<?php
// Internal companion of api.php; loaded by its existing entry.
// Compile every job before opening the snapshot. One actor is resolved for
// all waves; public operations never inherit an actor. A module provider
// receives only the shared guarded database snapshot for its declared read.
function cms_core_api_read_jobs(array $jobs,?CmsCoreApiContext $context=null): array {
    if (!$jobs) throw new InvalidArgumentException('Empty read plan.');
    $blockScope=cms_core_block_read_scope();
    if($blockScope!==null&&$context!==null) throw new DomainException('A technical dependency cannot replace its read context.');
    $context??=CmsCoreApiContext::anonymous();
    if ($context->isBackground()) throw new DomainException('Background context is not a browser read grant.');
    $sessionDb=$context->database();$db=$blockScope!==null?$blockScope['db']:$sessionDb;
    $defs=cms_core_api_definitions();$compiled=[];$needsActor=false;$nativeOps=[];
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    foreach($jobs as $id=>$requests) {
        if (!is_array($requests)) throw new InvalidArgumentException('Invalid read job.');
        $compiled[$id]=cms_read_job_compile($requests,$defs,'cms_core_api_type');
        foreach($requests as $node) {
            cms_module_api_assert_caller($node['operation'],$caller);
            cms_core_block_api_assert_caller($node['operation'],$caller);
            cms_calculation_assert_api_caller($node['operation'],$node['input'],$caller,$node['bindings']??[]);
            if($context->isNative()) {
                $operation=$node['operation'];$def=$defs[$operation];$scope=cms_native_operation_scope($operation);
                if($scope===null||$def['access']!=='account'||$def['effect']!=='read'||isset($def['transport'])||isset($def['module_owner'])||isset($def['block_owner']))
                    throw new CmsNativeAuthorizationError('insufficient_scope');
                $nativeOps[$operation]=$scope;
            }
        }
        foreach($requests as $node) $needsActor=$needsActor||$defs[$node['operation']]['access']!=='public';
    }
    if ($db===null&&$blockScope===null&&defined('DR')) {
        require_once __DIR__.'/db.php';
        if (cms_db_exists()) $db=cms_db();
    }
    $read=static function() use($compiled,$defs,$db,$sessionDb,$context,$needsActor,$nativeOps): array {
        $actor=null;
        if($context->isNative()) {
            $grant=$context->nativeGrant();
            foreach($nativeOps as $scope) if(!cms_native_scope_has($grant['scope'],$scope)) throw new CmsNativeAuthorizationError('insufficient_scope');
            $actor=$grant['account_id'];
        } elseif ($sessionDb!==null&&$needsActor&&!$context->isOwner()) {
            require_once __DIR__.'/content-access.php';
            $actor=cms_account_session_actor($sessionDb);
        }
        return cms_read_jobs_execute($compiled,static function(string $operation,array $inputs) use($defs,$db,$context,$actor): array {
            $def=$defs[$operation];$public=$def['access']==='public';
            if ($def['access']==='account'&&$actor===null) throw new DomainException('API access denied.');
            if ($def['access']==='owner'&&(!$context->isOwner()||$db===null||$db!==$context->database()))
                throw new DomainException('Owner API context denied.');
            if (($def['transport']??null)==='page_render'&&$context->renderPage()===null) throw new DomainException('Page render context required.');
            return cms_core_api_dispatch($def,$inputs,$context,$public&&!isset($def['module_owner'])&&!isset($def['block_owner'])?null:$db,$public?null:$actor);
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
    } elseif (isset($definition['block_owner'])) {
        $results=cms_core_block_api_batch($definition,$inputs,$db);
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
    if(cms_core_service_block_caller(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'')!==null) throw new DomainException('Thematic block cannot acquire a browser write grant.');
    $db=$context->database();
    if ($context->isNative()||$context->isBackground()||$db===null||$db->inTransaction()) throw new DomainException('Write context denied.');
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
    if(cms_core_service_block_caller(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'')!==null) throw new DomainException('Thematic block cannot acquire a browser write grant.');
    $db=cms_core_api_browser_write_database($context);
    require_once dirname(__DIR__).'/content-backup.php';
    $lock=sps_backup_lock(false);
    try {return cms_transaction($db,static function(PDO $db) use($execute): array {
        return $execute($db,cms_core_api_browser_actor($db));
    });} finally {fclose($lock);}
}
function cms_core_api_write(string $operation,array $input,?CmsCoreApiContext $context): array {
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    cms_core_block_api_assert_caller($operation,$caller);
    cms_calculation_assert_api_caller($operation,$input,$caller);
    $input=cms_core_api_input($operation,$input);
    $definition=cms_core_api_definitions()[$operation];
    if ($definition['effect']!=='write'||$definition['access']!=='account'||($definition['transport']??null)!=='browser_post'||$context===null)
        throw new DomainException('Write context denied.');
    return cms_core_api_browser_write($context,static fn(PDO $db,int $actor)=>
        cms_core_api_dispatch($definition,[$input],$context,$db,$actor)[0]);
}
