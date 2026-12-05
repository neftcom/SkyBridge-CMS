<?php
// Declarations choose which settings accept a site default or a site-wide prohibition.
// A transaction must not publish its provisional policy into the request cache.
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
    $transaction=$db->inTransaction();
    if ($transaction) unset($policies[$db]);
    if ($transaction||$refresh||!isset($policies[$db])) {
        $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='structure-functions.json'")->fetchColumn();
        $policy=$raw===false?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if ($transaction) return $policy;
        $policies[$db]=$policy;
    }
    return $policies[$db];
}
function cms_function_effective(string $key,string $local,bool $default,?array $policy=null): bool {
    $site=($policy??cms_function_policy())[$key]??'auto';
    if ($site==='deny') return false;
    if ($local!=='auto') return $local==='1';
    return $site==='auto'?$default:$site==='1';
}

// A prohibited preference cannot change through an alternate native form.
// Independent feed modes are handled by content-feed-format.php.
function cms_function_local_edit_allowed(string $key,string $before,string $after,array $policy): bool {
    return $before===$after||($policy[$key]??null)!=='deny';
}
function cms_function_local_options(string $key,string $saved,array $options,array $policy): array {
    return ($policy[$key]??null)==='deny'?[$saved=>cms_t('blocked')]:$options;
}

// Both the site builder and structure catalog bind the same policy snapshot.
function cms_function_policy_token(array $value,?array $policy=null): string {
    return hash('sha256',json_encode([$value,$policy??cms_function_policy()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
