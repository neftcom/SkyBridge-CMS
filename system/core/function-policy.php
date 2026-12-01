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

// A combined feed field can change the free format while preserving a prohibited format's stored preference.
function cms_function_local_edit_allowed(string $key,string $before,string $after,array $policy): bool {
    if ($before===$after) return true;
    if ($key==='feed_format') {
        foreach (['rss','json'] as $format) {
            if (($policy[$format]??null)==='deny'&&in_array($before,[$format,'both'],true)!==in_array($after,[$format,'both'],true)) return false;
        }
    }
    return ($policy[$key]??null)!=='deny';
}
function cms_function_local_options(string $key,string $saved,array $options,array $policy): array {
    if (($policy[$key]??null)==='deny') return [$saved=>cms_t('blocked')];
    if ($key!=='feed_format') return $options;
    $denied=[];
    foreach (['rss','json'] as $format) if (($policy[$format]??null)==='deny') $denied[]=$format;
    if (!$denied) return $options;
    $allowed=[];
    $unavailable=implode(', ',array_map(static fn($format)=>$options[$format],$denied)).' ('.cms_t('blocked').')';
    foreach (array_keys($options) as $mode) {
        if (!cms_function_local_edit_allowed($key,$saved,$mode,$policy)) continue;
        $rss=in_array($mode,['rss','both'],true)&&!in_array('rss',$denied,true);
        $json=in_array($mode,['json','both'],true)&&!in_array('json',$denied,true);
        $allowed[$mode]=$options[cms_content_feed_mode($rss,$json)].' · ' .$unavailable;
    }
    return $allowed;
}
