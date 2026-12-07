<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/database-smoke-policy.php';
function cms_diag_smoke_label(string $name,?string $locale=null): string {
    return $name==='placements'?cms_mt('diagnostics','smoke_placements','',$locale):
        (in_array($name,['pages','materials','navigation','files','scheduler'],true)?cms_t($name,$locale):$name);
}
function cms_diag_smoke_admin_text(string $key,$value,?string $locale=null): string {
    if($key==='db_smoke'&&($r=cms_diag_smoke_public($value))!==null) {
        $n=cms_diag_smoke_counts($r);$times=[];
        foreach($r['checks'] as $name=>$check)
            if($check['state']!=='unavailable'||$check['sampled']>0) $times[]=cms_diag_smoke_label($name,$locale).': '.number_format($check['elapsed_us']/1000,3,'.','');
        return sprintf(cms_mt('diagnostics','db_smoke_counts','',$locale),$n['ok'],count($r['checks']),$n['sampled'],$n['failed'],$n['skipped'],$n['unavailable']).
            ($times?' — '.implode('; ',$times).' ms':'');
    }
    if($key==='db_smoke_trend'&&($r=cms_diag_smoke_trend_public($value))!==null) {
        $slow=array_keys(array_filter($r['checks'],static fn($v)=>$v['slower']));
        return sprintf(cms_mt('diagnostics','db_smoke_trend_counts','',$locale),count($r['checks']),count($slow),$r['interval_seconds']).
            ($slow?' — '.implode(', ',array_map(static fn($name)=>cms_diag_smoke_label($name,$locale),$slow)):'');
    }
    return '—';
}
