<?php
// Declarations choose which settings accept a site default or a site-wide prohibition.
// Read once per request and database. Writes re-read inside their transaction.
function cms_function_policy(?PDO $db=null,bool $refresh=false): array {
    static $policies=null,$requestDb=null;
    if ($db===null) {
        if ($requestDb===null) {
            if (!function_exists('cms_db_exists')||!cms_db_exists()) return [];
            $requestDb=cms_db();
        }
        $db=$requestDb;
    }
    $policies??=new WeakMap();
    if ($refresh||!isset($policies[$db])) {
        $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='structure-functions.json'")->fetchColumn();
        $policies[$db]=$raw===false?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    }
    return $policies[$db];
}
function cms_function_effective(string $key,string $local,bool $default,?array $policy=null): bool {
    $site=($policy??cms_function_policy())[$key]??'auto';
    if ($site==='deny') return false;
    if ($local!=='auto') return $local==='1';
    return $site==='auto'?$default:$site==='1';
}
