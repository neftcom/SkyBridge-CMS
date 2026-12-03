<?php
require_once __DIR__.'/services.php';
require_once __DIR__.'/security.php';
require_once dirname(__DIR__).'/public-search.php';

// A server adapter chooses anonymous or current browser session. Neither the
// operation arguments nor a model can construct a principal by account ID.
final class CmsCoreApiContext {
    private function __construct(private ?PDO $db,private ?string $siteOrigin,private ?object $page=null,private ?object $config=null) {}
    public static function anonymous(?string $origin=null): self {return new self(null,$origin);}
    public static function session(PDO $db,?string $origin=null): self {return new self($db,$origin);}
    // Only the server page renderer constructs this context. It is not a
    // module or external API grant: browser models can contain CSRF tokens.
    public static function pageRender(?PDO $db,object $page,?object $config=null): self {return new self($db,null,$page,$config);}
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
        if (!is_array($value)||array_diff_key($value,$type)||array_diff_key($type,$value)) return false;
        foreach($type as $key=>$field) if (!cms_core_api_type($value[$key],$field)) return false;
        return true;
    }
    return match($type) {'string'=>is_string($value),'integer'=>is_int($value),'array'=>is_array($value),
        'positive'=>is_int($value)&&$value>0,'flag'=>$value===0||$value===1,'nullable_array'=>$value===null||is_array($value),default=>false};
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
function cms_core_api_call(string $operation,array $input,?CmsCoreApiContext $context=null): array {
    if ((cms_core_api_definitions()[$operation]['effect']??null)==='read') return cms_core_api_read_many($operation,[$input],$context)[0];
    return cms_core_api_write($operation,$input,$context);
}
function cms_core_api_read_many(string $operation,array $inputs,?CmsCoreApiContext $context=null): array {
    if ((cms_core_api_definitions()[$operation]['effect']??null)!=='read') throw new InvalidArgumentException('Batch requires a read operation.');
    $plan=cms_core_api_read_plan([$operation=>$inputs],$context);
    if (isset($plan['failed'][$operation])) throw $plan['failed'][$operation];
    return $plan['results'][$operation];
}
// Internal plan: validate all inputs before executing any read. The live
// session is resolved once in this snapshot; public operations stay anonymous.
// A failed group cannot release another group's private data to its consumer.
function cms_core_api_read_plan(array $groups,?CmsCoreApiContext $context=null): array {
    if (!$groups) throw new InvalidArgumentException('Empty read plan.');
    $context??=CmsCoreApiContext::anonymous();$sessionDb=$context->database();$db=$sessionDb;$defs=[];$needsActor=false;
    foreach($groups as $operation=>$inputs) {
        $def=cms_core_api_definitions()[$operation]??null;
        if (!$def||$def['effect']!=='read'||!in_array($def['access'],['public','viewer','account'],true)||!is_array($inputs)||!array_is_list($inputs)||!$inputs)
            throw new InvalidArgumentException('Invalid read plan group.');
        foreach($inputs as $input) {
            if (!is_array($input)) throw new InvalidArgumentException('Invalid operation input.');
            cms_core_api_input($operation,$input);
        }
        $defs[$operation]=$def;$needsActor=$needsActor||$def['access']!=='public';
    }
    // Anonymous site reads also share a snapshot, but acquiring the site
    // database is not a session grant. CLI format tests have no site root.
    if ($db===null&&defined('DR')) {
        require_once __DIR__.'/db.php';
        if (cms_db_exists()) $db=cms_db();
    }
    $read=static function() use($groups,$defs,$db,$sessionDb,$context,$needsActor): array {
        $actor=null;$results=[];$failed=[];
        if ($sessionDb!==null&&$needsActor) {
            require_once __DIR__.'/content-access.php';
            $actor=cms_content_access_session_actor($sessionDb);
        }
        foreach($groups as $operation=>$inputs) {
            $def=$defs[$operation];$public=$def['access']==='public';
            try {
                if ($def['access']==='account'&&$actor===null) throw new DomainException('API access denied.');
                if (($def['transport']??null)==='page_render'&&$context->renderPage()===null) throw new DomainException('Page render context required.');
                $results[$operation]=cms_core_api_dispatch($def,$inputs,$context,$public?null:$db,$public?null:$actor);
            } catch(Throwable $e) {$failed[$operation]=$e;}
        }
        return compact('results','failed');
    };
    return $db!==null&&!$db->inTransaction()?cms_transaction($db,static fn(PDO $db)=>$read()):$read();
}
function cms_core_api_dispatch(array $definition,array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    if (isset($definition['batch_handler'])) $results=($definition['batch_handler'])($inputs,$context,$db,$actor);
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
function cms_core_api_write(string $operation,array $input,?CmsCoreApiContext $context): array {
    $input=cms_core_api_input($operation,$input);
    $definition=cms_core_api_definitions()[$operation];$db=$context?->database();
    if ($definition['effect']!=='write'||$definition['access']!=='account'||($definition['transport']??null)!=='browser_post'||$db===null||$db->inTransaction())
        throw new DomainException('Write context denied.');
    $origin=$GLOBALS['cms_host']['origin']??'';
    if (!is_string($origin)||!cms_security_user_post($_SERVER,defined('HTTPS')&&HTTPS,$origin,$_COOKIE['__Host-cms_user']??null,$_POST['csrf']??null))
        throw new DomainException('Request denied.');
    require_once dirname(__DIR__).'/content-backup.php';
    $lock=sps_backup_lock(false);
    try {return cms_transaction($db,static function(PDO $db) use($definition,$context,$input): array {
        require_once __DIR__.'/content-access.php';
        $actor=cms_content_access_session_actor($db);
        if ($actor===null) throw new DomainException('API access denied.');
        return cms_core_api_dispatch($definition,[$input],$context,$db,$actor)[0];
    });} finally {fclose($lock);}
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
function cms_core_api_sitemap_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/sitemap.php';
    return cms_sitemap_pages(sps_sitemap_rows(),$inputs);
}
function cms_core_api_selection_batch(array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/selection-block.php';
    $db??=cms_db();if ($db!==cms_db()) throw new LogicException('Mismatched API site database.');
    return cms_selection_models($db,array_column($inputs,'config'),cms_content_locale(),$actor);
}
function cms_core_api_type_rules_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    return cms_content_manage_type_rules_inside($db,$actor,$input['type_key'],$input['revision'],$input['rules']);
}
function cms_core_api_placement_submission_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    return cms_content_manage_placement_inside($db,$actor,$input['block_id'],$input['revision'],$input['accept_entries']);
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
