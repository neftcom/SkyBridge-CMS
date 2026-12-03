<?php
require_once __DIR__.'/services.php';
require_once dirname(__DIR__).'/public-search.php';
require_once __DIR__.'/security.php';
// Versioned in-process public operations. No HTTP endpoint or direct model
// execution authority. No actor, grant, SQL, callback or raw source in input.
function cms_core_api_input(string $operation,array $input): array {
    $contract=cms_core_api_catalog()[$operation]??null;
    if ($contract===null||array_diff(array_keys($input),array_keys($contract['fields']))||array_diff($contract['required'],array_keys($input)))
        throw new InvalidArgumentException('Unknown public operation or invalid arguments.');
    foreach($input as $key=>$value) if (!match($contract['fields'][$key]) {'string'=>is_string($value),'integer'=>is_int($value),default=>false})
        throw new InvalidArgumentException('Invalid public operation argument type.');
    return $input;
}
// The context is created by the server integration, not the operation input.
// This first service is public/read-only. Future authenticated operations must
// authorize a server-verified principal here, never accept an input actor ID.
function cms_core_api_call(string $operation,array $input,?string $origin=null): array {
    $input=cms_core_api_input($operation,$input);
    $definition=cms_core_api_definitions()[$operation];
    if ($definition['access']!=='public'||$definition['effect']!=='read') throw new DomainException('API access denied.');
    require_once __DIR__.'/search.php';
    $result=($definition['handler'])($input,$origin);
    if (array_diff($definition['result'],array_keys($result))) throw new LogicException('Incomplete core API result.');
    return array_intersect_key($result,array_flip($definition['result']));
}
function cms_core_api_search_query(array $input,?string $origin=null): array {
    return cms_search_query($input,null);
}
function cms_core_api_search_evidence(array $input,?string $origin=null): array {
    require_once dirname(__DIR__).'/site-origin.php';
    $origin??=sps_site_origin_configured();
    return ['sources'=>cms_search_evidence_rank(sps_search_public_items('all'),$input['question'],$origin,$input['limit']??5)];
}
