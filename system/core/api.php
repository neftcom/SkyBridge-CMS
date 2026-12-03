<?php
require_once __DIR__.'/services.php';
require_once __DIR__.'/security.php';
require_once dirname(__DIR__).'/public-search.php';

// A server adapter chooses anonymous or current browser session. Neither the
// operation arguments nor a model can construct a principal by account ID.
final class CmsCoreApiContext {
    private function __construct(private ?PDO $db,private ?string $siteOrigin) {}
    public static function anonymous(?string $origin=null): self {return new self(null,$origin);}
    public static function session(PDO $db,?string $origin=null): self {return new self($db,$origin);}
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
        'positive'=>is_int($value)&&$value>0,'flag'=>$value===0||$value===1,default=>false};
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
    return cms_core_api_execute($operation,[$input],$context)[0];
}
function cms_core_api_read_many(string $operation,array $inputs,?CmsCoreApiContext $context=null): array {
    if ((cms_core_api_definitions()[$operation]['effect']??null)!=='read') throw new InvalidArgumentException('Batch requires a read operation.');
    return cms_core_api_execute($operation,$inputs,$context);
}
function cms_core_api_execute(string $operation,array $inputs,?CmsCoreApiContext $context): array {
    if (!array_is_list($inputs)||!$inputs) throw new InvalidArgumentException('Invalid operation batch.');
    foreach($inputs as $input) if (!is_array($input)) throw new InvalidArgumentException('Invalid operation input.');
    $inputs=array_map(static fn(array $input): array=>cms_core_api_input($operation,$input),$inputs);
    $definition=cms_core_api_definitions()[$operation];$context??=CmsCoreApiContext::anonymous();
    $write=$definition['effect']==='write';
    if ((!$write&&$definition['effect']!=='read')||!in_array($definition['access'],['public','viewer','account'],true)) throw new DomainException('API access denied.');
    $db=$definition['access']==='public'?null:$context->database();
    if ($definition['access']==='account'&&$db===null) throw new DomainException('API access denied.');
    if ($write) {
        if (count($inputs)!==1||$definition['access']!=='account'||($definition['transport']??null)!=='browser_post'||$db===null||$db->inTransaction())
            throw new DomainException('Write context denied.');
        $origin=$GLOBALS['cms_host']['origin']??'';
        if (!is_string($origin)||!cms_security_user_post($_SERVER,defined('HTTPS')&&HTTPS,$origin,$_COOKIE['__Host-cms_user']??null,$_POST['csrf']??null))
            throw new DomainException('Request denied.');
    }
    $execute=static function() use($definition,$context,$db,$inputs): array {
        $actor=null;
        if ($db!==null) {
            require_once __DIR__.'/content-access.php';
            $actor=cms_content_access_session_actor($db);
        }
        if ($definition['access']==='account'&&$actor===null) throw new DomainException('API access denied.');
        $results=isset($definition['batch_handler'])?($definition['batch_handler'])($inputs,$context,$db,$actor):
            array_map(static fn(array $input): array=>($definition['handler'])($input,$context,$db,$actor),$inputs);
        if (!array_is_list($results)||count($results)!==count($inputs)) throw new LogicException('Invalid core API batch result.');
        return array_map(static function(array $result) use($definition): array {
            foreach($definition['result'] as $name=>$type) if (!array_key_exists($name,$result)||!cms_core_api_type($result[$name],$type))
                throw new LogicException('Invalid core API result.');
            return array_intersect_key($result,$definition['result']);
        },$results);
    };
    if ($write) {
        require_once dirname(__DIR__).'/content-backup.php';
        $lock=sps_backup_lock(false);
        try {return cms_transaction($db,static fn(PDO $db)=>$execute());}
        finally {fclose($lock);}
    }
    // A public read uses no actor, but may share the trusted page snapshot.
    $snapshot=$context->database();
    return $snapshot!==null&&!$snapshot->inTransaction()?cms_transaction($snapshot,static fn(PDO $db)=>$execute()):$execute();
}
function cms_core_api_search_query(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/search.php';
    // Search resolves files and pages in the current site's connection; never
    // authorize against a different database supplied by a trusted adapter.
    if ($db!==null&&$db!==cms_db()) throw new LogicException('Mismatched API site database.');
    return cms_search_query($input,$actor);
}
function cms_core_api_search_evidence(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/search.php';
    return ['sources'=>cms_search_evidence_rank(sps_search_public_items('all'),$input['question'],$context->origin(),$input['limit']??5)];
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
    $locale=cms_content_locale();
    $read=static fn(PDO $db): array=>cms_selection_models(array_column($inputs,'config'),
        static fn(array $config): array=>cms_selection_model($db,$config,$locale,$actor));
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_core_api_type_rules_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    return cms_content_manage_type_rules_inside($db,$actor,$input['type_key'],$input['revision'],$input['rules']);
}
function cms_core_api_placement_submission_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    require_once __DIR__.'/content-management.php';
    return cms_content_manage_placement_inside($db,$actor,$input['block_id'],$input['revision'],$input['accept_entries']);
}
