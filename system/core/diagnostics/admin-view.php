<?php
// SPDX-License-Identifier: MIT
// Presentation only: keep machine facts and AI input language-independent.
require_once dirname(__DIR__).'/locale.php';
require_once __DIR__.'/format.php';
require_once __DIR__.'/database-smoke-view.php';

function cms_diag_admin_labels(?string $locale=null): array {
    $core=['db_full_check'=>'db_check_full','db_foreign_keys'=>'db_check_relations','db_schema'=>'schema_status',
        'db_version'=>'schema_installed','db_optimization'=>'db_optimization_last','db_bytes'=>'db_size_bytes',
        'db_reusable_bytes'=>'db_reusable_bytes','theme_manifest_errors'=>'theme_manifest_errors'];
    $local=['php_version'=>'fact_php','sqlite_version'=>'fact_sqlite','disk_free_percent'=>'fact_disk_free',
        'host_load_1m'=>'fact_load','host_memory_used_percent'=>'fact_memory','db_private_mode'=>'fact_db_private',
        'db_quick_check'=>'fact_db_quick','db_full_check'=>null,'db_foreign_keys'=>null,'db_schema'=>null,
        'db_version'=>null,'db_optimization'=>null,'db_smoke'=>'db_smoke','db_smoke_trend'=>'db_smoke_trend',
        'db_probe_state'=>'db_probe_state','db_probe_ms'=>'db_probe_ms','db_full_attempt'=>'db_full_attempt',
        'db_module_schema'=>'db_module_schema','php_syntax'=>'php_syntax','js_syntax'=>'js_syntax',
        'db_bytes'=>null,'db_reusable_bytes'=>null,'data_guard_present'=>'fact_guard',
        'php_display_errors'=>'fact_display_errors','php_error_sample'=>'fact_log_sample','backup_age_hours'=>'fact_backup_age',
        'module_manifest_errors'=>'fact_module_manifest','theme_manifest_errors'=>null,'advisory_feed'=>'fact_advisory',
        'http_probe'=>'fact_http','backup_integrity'=>'fact_backup_integrity','source_integrity'=>'fact_source_integrity',
        'previous_snapshot'=>'fact_previous'];
    $out=[];foreach($local as $key=>$id) $out[$key]=$id===null?cms_t($core[$key],$locale):cms_mt('diagnostics',$id,'',$locale);
    return $out;
}
function cms_diag_admin_states(?string $locale=null): array {
    $out=[];foreach(['ok'=>'state_measured','warning'=>'state_warning','error'=>'state_error','unavailable'=>'state_unavailable'] as $state=>$key)
        $out[$state]=cms_mt('diagnostics',$key,'',$locale);
    return $out;
}
function cms_diag_admin_value_text(string $key,$v,?string $locale=null): string {
    $tr=static fn(string $id)=>cms_mt('diagnostics',$id,'',$locale);
    if($v===null) return '—';
    if(in_array($key,['db_smoke','db_smoke_trend'],true)) return cms_diag_smoke_admin_text($key,$v,$locale);
    if(is_bool($v)) return cms_t($v?'yes':'no',$locale);
    if(in_array($key,['db_optimization','db_full_attempt'],true)&&is_int($v)) return gmdate('Y-m-d H:i:s',$v).' UTC';
    if($key==='source_integrity'&&($n=cms_diag_source_counts($v))!==null)
        return sprintf($tr('source_counts'),$n['checked'],$n['changed'],$n['missing'],$n['unexpected'],$n['unreadable']);
    if($key==='php_error_sample'&&is_array($v)) {
        $parts=[];foreach(['fatal','warning','notice','deprecated'] as $id)
            if(is_int($v[$id]??null)&&$v[$id]>=0) $parts[]=$tr('log_'.$id).': '.$v[$id];
        return implode('; ',$parts);
    }
    if($key==='db_module_schema'&&($m=cms_diag_db_module_counts($v))!==null)
        return sprintf($tr('db_module_counts'),...array_values($m));
    if(in_array($key,['php_syntax','js_syntax'],true)&&($n=cms_diag_syntax_counts($v))!==null)
        return sprintf($tr('syntax_counts'),$n['checked'],$n['total'],$n['failed'],$n['unavailable']);
    if($key==='db_title_index'&&($n=cms_diag_title_index_counts($v))!==null)
        return sprintf($tr('db_title_index_counts'),$n['checked'],$n['current'],$n['missing'],$n['stale'],$n['mismatch'],$n['fallback']);
    if($key==='media_audit'&&($n=cms_diag_media_audit_counts($v))!==null)
        return sprintf($tr('media_audit_counts'),...array_values($n));
    if($key==='advisory_feed') return $tr('advisories_below');
    return is_scalar($v)?(string)$v:'—';
}
function cms_diag_admin_ai_labels(?string $locale=null): array {
    $out=['disabled'=>cms_t('settings_disabled',$locale)];
    foreach(['unchanged'=>'monitor_ai_unchanged','not-authorized'=>'monitor_ai_no_grant','failed'=>'monitor_ai_failed','ok'=>'monitor_ai_ok'] as $state=>$key)
        $out[$state]=cms_mt('diagnostics',$key,'',$locale);
    return $out;
}
function cms_diag_admin_url(array $params=[]): string {
    return cms_ui_path('/vid/core.php?'.http_build_query(['view'=>'diagnostics']+$params,'','&',PHP_QUERY_RFC3986));
}
