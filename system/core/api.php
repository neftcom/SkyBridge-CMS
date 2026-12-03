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
function cms_core_api_type(mixed $value,string $type): bool {
    return match($type) {'string'=>is_string($value),'integer'=>is_int($value),'array'=>is_array($value),default=>false};
}
function cms_core_api_input(string $operation,array $input): array {
    $contract=cms_core_api_definitions()[$operation]??null;
    if ($contract===null||array_diff(array_keys($input),array_keys($contract['fields']))||array_diff($contract['required'],array_keys($input)))
        throw new InvalidArgumentException('Unknown core operation or invalid arguments.');
    foreach($input as $key=>$value) if (!cms_core_api_type($value,$contract['fields'][$key]))
        throw new InvalidArgumentException('Invalid core operation argument type.');
    return $input;
}
// All current operations are reads. A public operation deliberately does not
// inherit a browser session. A viewer can be anonymous; an account operation
// must resolve a live session. Scope ACLs remain in the domain services.
function cms_core_api_call(string $operation,array $input,?CmsCoreApiContext $context=null): array {
    $input=cms_core_api_input($operation,$input);
    $definition=cms_core_api_definitions()[$operation];$context??=CmsCoreApiContext::anonymous();
    if ($definition['effect']!=='read'||!in_array($definition['access'],['public','viewer','account'],true)) throw new DomainException('API access denied.');
    $db=$definition['access']==='public'?null:$context->database();
    if ($definition['access']==='account'&&$db===null) throw new DomainException('API access denied.');
    $execute=static function() use($definition,$context,$db,$input): array {
        $actor=null;
        if ($db!==null) {
            require_once __DIR__.'/content-access.php';
            $actor=cms_content_access_session_actor($db);
        }
        if ($definition['access']==='account'&&$actor===null) throw new DomainException('API access denied.');
        $result=($definition['handler'])($input,$context,$db,$actor);
        foreach($definition['result'] as $name=>$type) if (!array_key_exists($name,$result)||!cms_core_api_type($result[$name],$type))
            throw new LogicException('Invalid core API result.');
        return array_intersect_key($result,$definition['result']);
    };
    return $db!==null&&!$db->inTransaction()?cms_transaction($db,static fn(PDO $db)=>$execute()):$execute();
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
