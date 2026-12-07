<?php
require_once __DIR__.'/api-execution.php';
require_once __DIR__.'/api-handlers.php';
require_once __DIR__.'/services.php';
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/api-read-plan.php';
require_once __DIR__.'/api-types.php';
require_once __DIR__.'/security.php';
require_once dirname(__DIR__).'/public-search.php';

// A server adapter chooses anonymous or current browser session. Neither the
// operation arguments nor a model can construct a principal by account ID.
final class CmsCoreApiContext {
    private function __construct(private ?PDO $db,private ?string $siteOrigin,private ?object $page=null,private ?object $config=null,private bool $background=false,private bool $owner=false,private ?string $nativeToken=null) {}
    public static function anonymous(?string $origin=null): self {return new self(null,$origin);}
    public static function session(PDO $db,?string $origin=null): self {return new self($db,$origin);}
    public static function native(PDO $db,string $origin,string $token): self {
        require_once __DIR__.'/native-auth.php';
        if(cms_native_digest($token,'access')===null) throw new CmsNativeAuthorizationError('invalid_token');
        return new self($db,cms_native_origin($origin),null,null,false,false,$token);
    }
    public function isNative(): bool {return $this->nativeToken!==null;}
    public function nativeGrant(): array {
        if(!$this->isNative()||$this->db===null||!$this->db->inTransaction()) throw new LogicException('Native read snapshot required.');
        if(($GLOBALS['cms_host']['origin']??null)!==$this->origin()||empty($GLOBALS['cms_host']['primary'])) throw new CmsNativeAuthorizationError('invalid_token');
        return cms_native_grant_lookup($this->db,$this->nativeToken,$this->origin(),time())??throw new CmsNativeAuthorizationError('invalid_token');
    }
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
function cms_core_api_input(string $operation,array $input): array {
    return cms_core_api_input_definition(cms_core_api_definitions()[$operation]??null,$input);
}
function cms_core_api_input_definition(?array $contract,array $input): array {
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
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    cms_module_api_assert_caller($operation,$caller);
    cms_core_block_api_assert_caller($operation,$caller,$version);
    cms_calculation_assert_api_caller($operation,$input,$caller);
    $def=cms_core_api_definitions()[$operation]??null;
    if ($version!==null&&($def['version']??null)!==$version) throw new InvalidArgumentException('Operation version unavailable.');
    if (($def['effect']??null)==='read') return cms_core_api_read_many($operation,[$input],$context)[0];
    return cms_core_api_write($operation,$input,$context);
}
function cms_core_api_read_many(string $operation,array $inputs,?CmsCoreApiContext $context=null): array {
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    cms_module_api_assert_caller($operation,$caller);
    cms_core_block_api_assert_caller($operation,$caller);
    foreach($inputs as $input) if(is_array($input)) cms_calculation_assert_api_caller($operation,$input,$caller);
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
        if (is_string($operation)) {
            cms_module_api_assert_caller($operation,$caller);
            cms_core_block_api_assert_caller($operation,$caller);
        }
        if (!is_string($operation)||!is_array($inputs)||!array_is_list($inputs)||!$inputs)
            throw new InvalidArgumentException('Invalid read plan group.');
        foreach($inputs as $input) {
            if (!is_array($input)) throw new InvalidArgumentException('Invalid operation input.');
            cms_calculation_assert_api_caller($operation,$input,$caller);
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
