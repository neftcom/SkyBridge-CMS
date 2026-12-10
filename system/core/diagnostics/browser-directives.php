<?php
// SPDX-License-Identifier: MIT
// Shared closed vocabulary for collector imports, owner presentation and
// the numeric-only AI projection. No report body, URL or sample is retained.
function cms_diag_browser_directive_keys(): array {
    return ['script-src','script-src-elem','script-src-attr','style-src','style-src-elem','style-src-attr','default-src','connect-src','img-src','font-src','frame-src','child-src','frame-ancestors','media-src','worker-src','object-src','base-uri','form-action','manifest-src','require-trusted-types-for','trusted-types','other'];
}
function cms_diag_browser_directive_counts($raw,$security): ?array {
    if (!is_array($raw)||count($raw)!==2||array_diff(array_keys($raw),['enforce','report'])||!is_array($security)) return null;
    $keys=cms_diag_browser_directive_keys();$out=[];$tt=0;
    foreach(['enforce'=>'csp_enforced_violations','report'=>'csp_report_only_violations'] as $mode=>$totalKey) {
        $map=$raw[$mode]??null;$total=$security[$totalKey]??null;
        if (!is_array($map)||count($map)!==count($keys)||array_diff(array_keys($map),$keys)||
            !is_int($total)||$total<0||$total>2147483647) return null;
        $sum=0;foreach($keys as $key) {
            $count=$map[$key]??null;
            if (!is_int($count)||$count<0||$count>$total-$sum) return null;
            $sum+=$count;$out[$mode][$key]=$count;
            if (in_array($key,['require-trusted-types-for','trusted-types'],true)) $tt+=$count;
        }
        if ($sum!==$total) return null;
    }
    if ($tt!==($security['trusted_types_violations']??null)||$tt>2147483647) return null;
    return $out;
}
// Nonzero observed directives, in fixed order; zero is distinct from a
// legacy report that never collected directive-level evidence.
function cms_diag_browser_directive_rows(array $value): ?array {
    $counts=cms_diag_browser_directive_counts($value['security_directives']??null,$value['security']??null);
    if ($counts===null) return null;
    $out=[];foreach(cms_diag_browser_directive_keys() as $key) {
        if ($counts['enforce'][$key]||$counts['report'][$key]) $out[$key]=['enforce'=>$counts['enforce'][$key],'report'=>$counts['report'][$key]];
    }
    return $out;
}
