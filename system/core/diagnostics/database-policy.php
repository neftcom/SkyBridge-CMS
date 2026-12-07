<?php
// SPDX-License-Identifier: MIT
// Fixed diagnostic/repair recommendations, not executable model output.
require_once __DIR__.'/database-smoke-policy.php';
function cms_diag_db_full_due(array $settings,?int $last,int $now): bool {
    $minutes=$settings['db_full_interval'];
    return $settings['enabled']&&$minutes>0&&($last===null||$now<$last||$now-$last>=$minutes*60);
}
function cms_diag_db_module_counts($value): ?array {
    if(!is_array($value)) return null;
    $out=[];
    foreach(['installed','current','pending','detached','invalid','unavailable'] as $key) {
        if(!is_int($value[$key]??null)||$value[$key]<0) return null;
        $out[$key]=$value[$key];
    }
    $remaining=$out['installed'];
    foreach(['current','pending','detached','invalid','unavailable'] as $key) {
        if($out[$key]>$remaining) return null;
        $remaining-=$out[$key];
    }
    return $remaining===0?$out:null;
}
function cms_diag_syntax_counts($value): ?array {
    if(!is_array($value)||!is_int($value['total']??null)||!is_int($value['checked']??null)||
        !is_array($value['failed']??null)||!is_array($value['unavailable']??null)) return null;
    $total=$value['total'];$checked=$value['checked'];$failed=count($value['failed']);$unavailable=count($value['unavailable']);
    if($total<0||$checked<0||$checked>$total||$failed>$checked||$unavailable!==$total-$checked) return null;
    return compact('total','checked','failed','unavailable');
}
// Closed machine states; never relay a driver message, SQL or a path.
function cms_diag_db_probe_state($value): ?string {
    return is_string($value)&&in_array($value,['checked','missing','invalid-location','invalid-layout','unprotected',
        'driver-unavailable','runtime-unsupported','busy','locked','io','corrupt','capacity','cancelled','read_only','constraint','unknown'],true)?$value:null;
}
// Bounded exact title-index audit, never the cursor, raw title or gram.
// A page cannot establish global health, even if it is the last page.
function cms_diag_title_index_counts($value): ?array {
    if(!is_array($value)||($value['suite']??null)!==1||!is_int($value['checked']??null)||
        $value['checked']<0||$value['checked']>128||!is_bool($value['more']??null)) return null;
    $out=['suite'=>1,'checked'=>$value['checked']];$remaining=$out['checked'];
    foreach(['current','missing','stale','mismatch','fallback'] as $key) {
        if(!is_int($value[$key]??null)||$value[$key]<0||$value[$key]>$remaining) return null;
        $out[$key]=$value[$key];$remaining-=$value[$key];
    }
    return $remaining===0?($out+['more'=>$value['more']]):null;
}
// All actions are recommendations requiring a fresh trusted check. A
// historical snapshot or a model response can never grant mutation rights.
function cms_diag_db_actions(array $facts): array {
    $status=static fn(string $id)=>$facts[$id]['status']??'unavailable';
    $ok=static fn(string $id)=>($facts[$id]['status']??null)==='ok'&&($facts[$id]['value']??null)===true;
    $actions=[];$probe=cms_diag_db_probe_state($facts['db_probe_state']['value']??null);
    if(in_array($probe,['driver-unavailable','runtime-unsupported'],true)) $actions[]='review-db-runtime';
    elseif(in_array($probe,['busy','locked'],true)) $actions[]='review-db-contention';
    elseif(in_array($probe,['missing','invalid-location','invalid-layout','io','cancelled','read_only','constraint','unknown'],true)) $actions[]='review-db-connection';
    if($status('db_private_mode')==='error') $actions[]='restrict-db-access';
    if($status('db_quick_check')==='error'||$status('db_full_check')==='error'||$status('db_foreign_keys')==='error') {
        $actions[]='isolate-writes';$actions[]='verify-backup';$actions[]='stage-recovery';
    } elseif(!$ok('db_full_check')||!$ok('db_foreign_keys')||!$ok('db_private_mode')) $actions[]='full-check';
    $titleIndex=cms_diag_title_index_counts($facts['db_title_index']['value']??null);
    if($status('db_smoke')==='error'||($titleIndex!==null&&($titleIndex['missing']||$titleIndex['stale']||$titleIndex['mismatch'])))
        $actions[]='review-db-functional';
    if($status('db_smoke_trend')==='warning') $actions[]='review-db-performance';
    if($status('db_schema')==='error'||$status('db_module_schema')==='error') $actions[]='inspect-schema';
    if($status('db_version')==='warning'||$status('db_module_schema')==='warning') $actions[]='review-offline-update';
    if(!$ok('backup_integrity')&&!in_array('verify-backup',$actions,true)) $actions[]='verify-backup';
    if($probe==='capacity'||$status('disk_free_percent')==='error'||$status('disk_free_percent')==='warning') $actions[]='review-capacity';
    if($ok('db_full_check')&&$ok('db_foreign_keys')&&$ok('db_schema')&&$ok('db_private_mode')&&
        $status('db_version')==='ok'&&$status('db_module_schema')==='ok'&&$status('db_smoke')!=='error'&&$ok('backup_integrity')&&
        $status('disk_free_percent')==='ok'&&$status('db_optimization')==='error') $actions[]='review-optimization';
    return $actions;
}
