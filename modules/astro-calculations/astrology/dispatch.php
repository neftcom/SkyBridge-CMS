<?php
// SPDX-License-Identifier: MIT
// Optional module-owned traditional calculations. No core catalogue changes,
// module-to-module calls, data access, public routes or new execution grants.
require_once dirname(__DIR__,3).'/system/core/api.php';

function mod_astro_calculations__astrology_contract(): array {
    static $contract=null;
    if($contract!==null) return $contract;
    $raw=file_get_contents(__DIR__.'/contract.json');
    if(!is_string($raw)||strlen($raw)>1048576) throw new RuntimeException('Invalid astrology contract.');
    $candidate=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
    if(($candidate['format']??null)!==1||($candidate['api']??null)!==1||
        !is_array($candidate['operations']??null)||!$candidate['operations'])
        throw new RuntimeException('Invalid astrology contract.');
    foreach($candidate['operations'] as $name=>$op) {
        if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||($op['version']??null)!==1||
            !is_array($op['fields']??null)||!is_array($op['required']??null)||!is_array($op['result']??null))
            throw new RuntimeException('Invalid astrology operation.');
        cms_module_api_fields($op['fields']);
        cms_module_api_fields($op['result']);
        if(!array_is_list($op['required'])||array_diff($op['required'],array_keys($op['fields']))||
            count(array_unique($op['required']))!==count($op['required']))
            throw new RuntimeException('Invalid astrology operation fields.');
    }
    return $contract=$candidate;
}

function mod_astro_calculations__astrology_handlers(): array {
    static $handlers=null;
    if($handlers!==null) return $handlers;
    $contract=mod_astro_calculations__astrology_contract();
    // Load the single original numerical implementation, only on demand.
    require_once __DIR__.'/service.php';
    foreach($contract['sources'] as $source) {
        if(!is_string($source)||!preg_match('/^[a-z][a-z0-9-]*\.php$/D',$source)||
            realpath(__DIR__.'/'.$source)!==__DIR__.'/'.$source)
            throw new RuntimeException('Invalid astrology source.');
        require_once __DIR__.'/'.$source;
    }
    $candidate=require __DIR__.'/api.php';
    if(!is_array($candidate)||array_diff_key($candidate,$contract['operations'])||
        array_diff_key($contract['operations'],$candidate))
        throw new RuntimeException('Invalid astrology handlers.');
    foreach($candidate as $handler)
        if(!$handler instanceof Closure) throw new RuntimeException('Invalid astrology handler.');
    return $handlers=$candidate;
}

function mod_astro_calculations__astrology_dispatch(string $name,array $input,int $version=1): array {
    $spec=mod_astro_calculations__astrology_contract()['operations'][$name]??null;
    if(!$spec||$spec['version']!==$version) throw new InvalidArgumentException('Unknown astrology operation.');
    cms_core_api_input_definition($spec,$input);
    $handlers=mod_astro_calculations__astrology_handlers();
    $result=$handlers[$name]($input);
    if(!cms_core_api_type($result,$spec['result']))
        throw new RuntimeException('Invalid astrology result.');
    return $result;
}
