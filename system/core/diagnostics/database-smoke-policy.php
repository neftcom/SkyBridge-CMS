<?php
// SPDX-License-Identifier: MIT
// Fixed, bounded read-only samples: no SQL, identifiers, payloads or exceptions
// may appear in an observation or in the model input.
const CMS_DIAG_SMOKE_VERSION=2;
const CMS_DIAG_SMOKE_LIMIT=32;
const CMS_DIAG_SMOKE_CONFIG_BYTES=65536;
function cms_diag_smoke_keys(): array {
    return ['pages','materials','navigation','placements','files','scheduler'];
}
function cms_diag_smoke_public($raw): ?array {
    if(!is_array($raw)||($raw['suite']??null)!==CMS_DIAG_SMOKE_VERSION||
        ($raw['sample_limit']??null)!==CMS_DIAG_SMOKE_LIMIT||!is_int($raw['schema']??null)||$raw['schema']<1||
        !is_int($raw['build']??null)||!is_string($raw['engine_version']??null)||
        !preg_match('/^[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}$/D',$raw['engine_version'])||!is_array($raw['checks']??null)) return null;
    require_once dirname(__DIR__).'/release-identity.php';
    try {cms_build_key($raw['build']);} catch(Throwable) {return null;}
    $out=[];
    foreach(cms_diag_smoke_keys() as $key) {
        $r=$raw['checks'][$key]??null;
        if(!is_array($r)||!in_array($r['state']??null,['ok','error','unavailable'],true)) return null;
        foreach(['sampled','failed','skipped'] as $k)
            if(!is_int($r[$k]??null)||$r[$k]<0||$r[$k]>CMS_DIAG_SMOKE_LIMIT) return null;
        $elapsed=$r['elapsed_us']??null;
        if(!is_int($elapsed)||$elapsed<0||$r['failed']+$r['skipped']>$r['sampled']||
            ($r['state']==='ok'&&($r['failed']||$r['skipped']))||
            ($r['state']==='error'&&!$r['failed'])||($r['state']==='unavailable'&&$r['failed'])) return null;
        $out[$key]=['state'=>$r['state'],'sampled'=>$r['sampled'],'failed'=>$r['failed'],'skipped'=>$r['skipped'],'elapsed_us'=>$elapsed];
    }
    return ['suite'=>CMS_DIAG_SMOKE_VERSION,'schema'=>$raw['schema'],'build'=>$raw['build'],
        'engine_version'=>$raw['engine_version'],'sample_limit'=>CMS_DIAG_SMOKE_LIMIT,'checks'=>$out];
}
function cms_diag_smoke_counts(array $report): array {
    $out=['ok'=>0,'error'=>0,'unavailable'=>0,'sampled'=>0,'failed'=>0,'skipped'=>0];
    foreach($report['checks'] as $row) {
        ++$out[$row['state']];
        foreach(['sampled','failed','skipped'] as $key) $out[$key]+=$row[$key];
    }
    return $out;
}
function cms_diag_smoke_status(array $report): string {
    $n=cms_diag_smoke_counts($report);
    return $n['error']?'error':($n['unavailable']?'unavailable':'ok');
}
// A single slower bounded sample is a review signal, not a diagnosis. Only
// compare identical runtime/suite/build/sample sizes in a short time window.
function cms_diag_smoke_trend($current,$previous,int $now,int $then): ?array {
    $a=cms_diag_smoke_public($current);$b=cms_diag_smoke_public($previous);
    if($a===null||$b===null||$then<1||$now<=$then||$now-$then>604800) return null;
    foreach(['suite','schema','build','engine_version','sample_limit'] as $k) if($a[$k]!==$b[$k]) return null;
    $out=[];
    foreach(cms_diag_smoke_keys() as $k) {
        $x=$a['checks'][$k];$y=$b['checks'][$k];
        if($x['state']!=='ok'||$y['state']!=='ok'||$x['sampled']===0||$x['sampled']!==$y['sampled']) continue;
        $p=$y['elapsed_us'];$n=$x['elapsed_us'];
        $out[$k]=['previous_us'=>$p,'current_us'=>$n,
            'slower'=>$n>=100000&&$n-$p>=50000&&$p<=intdiv($n,2)];
    }
    return $out?['interval_seconds'=>$now-$then,'checks'=>$out]:null;
}
function cms_diag_smoke_trend_public($raw): ?array {
    if(!is_array($raw)||!is_int($raw['interval_seconds']??null)||$raw['interval_seconds']<1||
        $raw['interval_seconds']>604800||!is_array($raw['checks']??null)) return null;
    $out=[];
    foreach(cms_diag_smoke_keys() as $key) {
        if(!isset($raw['checks'][$key])) continue;
        $r=$raw['checks'][$key];$p=$r['previous_us']??null;$n=$r['current_us']??null;
        if(!is_array($r)||!is_int($p)||!is_int($n)||$p<0||$n<0) return null;
        $out[$key]=['previous_us'=>$p,'current_us'=>$n,
            'slower'=>$n>=100000&&$n-$p>=50000&&$p<=intdiv($n,2)];
    }
    return $out?['interval_seconds'=>$raw['interval_seconds'],'checks'=>$out]:null;
}
