<?php
// SPDX-License-Identifier: MIT
// The existing file manager remains authoritative. Never expose names, paths,
// hashes, content, or deletion decisions in the diagnostics/AI projection.
function cms_diag_media_audit_counts($value): ?array {
    if (!is_array($value)) return null;
    $out=[];
    foreach(['files','bytes','referenced','candidates','duplicates','missing','errors'] as $key) {
        if (!is_int($value[$key]??null)||$value[$key]<0) return null;
        $out[$key]=$value[$key];
    }
    if ($out['referenced']>$out['files']||$out['files']-$out['referenced']!==$out['candidates']||
        $out['duplicates']>intdiv($out['files'],2)) return null;
    return $out;
}
function cms_diag_media_audit_fact(array $report): array {
    $counts=[];
    foreach(['files','bytes','referenced'] as $key) $counts[$key]=$report[$key]??null;
    foreach(['candidates','duplicates','missing','errors'] as $key) {
        if (!is_array($report[$key]??null)) return cms_diag_fact('unavailable');
        $counts[$key]=count($report[$key]);
    }
    $counts=cms_diag_media_audit_counts($counts);
    if ($counts===null) return cms_diag_fact('unavailable');
    $status=$counts['errors']?'unavailable':($counts['missing']?'error':
        (($counts['candidates']||$counts['duplicates'])?'warning':'ok'));
    return cms_diag_fact($status,$counts);
}
// Explicit operator request only. No routine scheduler scan and no mutation.
function cms_diag_media_audit(string $site): array {
    try {
        require_once dirname(__DIR__,2).'/content-backup.php';
        require_once dirname(__DIR__,2).'/storage/media-usage.php';
        if (!cms_media_database($site)) return cms_diag_fact('unavailable');
        $gate=sps_backup_lock(true,true,true);
        if (!is_resource($gate)) return cms_diag_fact('unavailable');
        try {
            if (!cms_media_database($site)) return cms_diag_fact('unavailable');
            return cms_diag_media_audit_fact(sps_usage_report($site));
        } finally {fclose($gate);}
    } catch(Throwable) {return cms_diag_fact('unavailable');}
}
