<?php
// SPDX-License-Identifier: MIT
// Measurement-only companion of the health monitor.
require_once __DIR__.'/database-probe.php';
function cms_diag_collect(bool $verifySource=false,bool $verifyBackup=false,bool $fullDatabase=false,bool $sourceChecks=false): array {
    $facts=[];$unknown=cms_diag_fact('unavailable');
    $php=cms_diag_version(PHP_VERSION);
    $facts['php_version']=$php===null?$unknown:cms_diag_fact(version_compare($php,'8.4.0','>=')?'ok':'warning',$php);
    try {
        $v=cms_diag_version(cms_sqlite_version());
        $facts['sqlite_version']=$v===null?$unknown:cms_diag_fact(cms_sqlite_supported($v)?'ok':'warning',$v);
    } catch(Throwable $e) {$facts['sqlite_version']=$unknown;}
    try {
        $dir=sps_data_root();$total=@disk_total_space($dir);$free=@disk_free_space($dir);
        if ($total>0&&$free!==false) {
            $pct=round(100*$free/$total,1);
            $facts['disk_free_percent']=cms_diag_fact($pct<5?'error':($pct<15?'warning':'ok'),$pct);
        }
    } catch(Throwable $e) {}
    $facts['disk_free_percent']??=$unknown;
    $facts['host_load_1m']=$unknown;
    if (function_exists('sys_getloadavg')) {
        try {$load=@sys_getloadavg();if (is_array($load)&&isset($load[0])&&is_finite((float)$load[0]))
            $facts['host_load_1m']=cms_diag_fact('ok',round($load[0],2));}catch(Throwable $e){}
    }
    $facts['host_memory_used_percent']=$unknown;
    if (PHP_OS_FAMILY==='Linux') {
        $mem=@file_get_contents('/proc/meminfo',false,null,0,8192);
        if (is_string($mem)&&preg_match('/^MemTotal:\s+(\d+) kB$/m',$mem,$a)
            &&preg_match('/^MemAvailable:\s+(\d+) kB$/m',$mem,$b)&&(int)$a[1]>0&&(int)$b[1]<=(int)$a[1]) {
            $pct=round(100*(1-(int)$b[1]/(int)$a[1]),1);
            $facts['host_memory_used_percent']=cms_diag_fact($pct>95?'warning':'ok',$pct);
        }
    }
    $facts+=cms_diag_db_probe($fullDatabase);
    try {
        $guard=sps_data_path('.htaccess');$present=is_file($guard)&&!is_link($guard);
        $facts['data_guard_present']=cms_diag_fact($present?'ok':'warning',$present);
    } catch(Throwable $e) {$facts['data_guard_present']=cms_diag_fact('error',false);}
    $facts['php_display_errors']=$unknown;
    if (PHP_SAPI!=='cli') {
        $v=strtolower((string)ini_get('display_errors'));
        $on=!in_array($v,['','0','off','false','no'],true);
        $facts['php_display_errors']=cms_diag_fact($on?'warning':'ok',$on);
    }
    $facts['php_error_sample']=$unknown;
    try {
        $log=(string)ini_get('error_log');
        // Only a configured regular local file, not syslog, stderr, a URL,
        // stream wrapper, symlink, FIFO or user-supplied path.
        if (str_starts_with($log,'/')&&realpath($log)===$log&&!is_link($log)&&is_file($log)) {
            $fp=@fopen($log,'rb');
            if ($fp) try {
                $st=fstat($fp);
                if ($st&&($st['mode']&0170000)===0100000) {
                    $offset=max(0,$st['size']-65536);
                    if (fseek($fp,$offset)===0&&is_string($sample=stream_get_contents($fp,65536))) {
                        $n=cms_diag_log_counts($sample,$offset>0);
                        $facts['php_error_sample']=cms_diag_fact($n['fatal']?'error':(array_sum($n)?'warning':'ok'),$n);
                    }
                }
            } finally {fclose($fp);}
        }
    } catch(Throwable $e) {}
    $facts+=cms_diag_backup_facts($verifyBackup);
    try {
        $count=count(cms_module_discovery()['errors']);
        $facts['module_manifest_errors']=cms_diag_fact($count?'error':'ok',$count);
    } catch(Throwable $e) {$facts['module_manifest_errors']=$unknown;}
    try {
        require_once dirname(__DIR__,2).'/site-templates.php';
        $count=count(sps_site_template_discovery()['errors']);
        $facts['theme_manifest_errors']=cms_diag_fact($count?'error':'ok',$count);
    } catch(Throwable $e) {$facts['theme_manifest_errors']=$unknown;}
    // No false "secure" state for checks not yet configured or implemented.
    $facts['advisory_feed']=$facts['http_probe']=$unknown;
    $facts['source_integrity']=$verifySource?cms_diag_source_fact():$unknown;
    $facts+=array_fill_keys(['php_syntax','js_syntax','browser_source_candidates','http_csp','browser_trusted_types'],$unknown);
    if ($sourceChecks&&PHP_SAPI==='cli') $facts=array_replace($facts,cms_diag_source_checks(DR));
    return $facts;
}
