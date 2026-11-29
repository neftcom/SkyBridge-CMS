<?php
require_once __DIR__.'/format.php';
require_once __DIR__.'/advisories.php';
require_once dirname(__DIR__).'/db.php';
require_once dirname(__DIR__,2).'/ai/client.php';

// Health data is operational evidence, deliberately independent of the
// application DB being diagnosed. Store it privately with atomic writes.
function cms_diag_path(string $name): string {
    return sps_data_path('private/diagnostics/'.$name);
}
function cms_diag_settings(): array {
    return cms_diag_settings_format(sps_storage_json_read(cms_diag_path('settings.json')));
}
function cms_diag_lock() {
    $dir=sps_private_area('diagnostics');
    return sps_storage_lock($dir.'/monitor.lock',true);
}
function cms_diag_save(array $post): void {
    $interval=filter_var($post['interval']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>intdiv(PHP_INT_MAX,60)]]);
    if ($interval===false||!is_string($post['revision']??null)
        ||!in_array($post['enabled']??'0',['0','1'],true)||!in_array($post['ai']??'0',['0','1'],true)
        ||!in_array($post['nvd']??'0',['0','1'],true))
        throw new InvalidArgumentException('Invalid diagnostic settings.');
    $lock=cms_diag_lock();
    try {
        $old=cms_diag_settings();
        if (!hash_equals($old['revision'],$post['revision'])) throw new DomainException('Diagnostic settings changed; refresh the page.');
        sps_storage_json_write(cms_diag_path('settings.json'),cms_diag_settings_format([
            'enabled'=>($post['enabled']??'0')==='1','ai'=>($post['ai']??'0')==='1',
            'nvd'=>($post['nvd']??'0')==='1','interval'=>$interval,'revision'=>bin2hex(random_bytes(16))]));
    } finally {fclose($lock);}
}
function cms_diag_history_ids(): array {
    $dir=sps_data_path('private/diagnostics');
    if (!is_dir($dir)) return [];
    $ids=[];
    foreach(new DirectoryIterator($dir) as $f) {
        if (preg_match('/^snapshot-([0-9]{14}-[a-f0-9]{16})\.json$/D',$f->getFilename(),$m)) {
            if ($f->isLink()||!$f->isFile()) throw new RuntimeException('Invalid diagnostic history file.');
            $ids[]=$m[1];
        }
    }
    rsort($ids,SORT_STRING);return $ids;
}
function cms_diag_snapshot(string $id): array {
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
    $r=sps_storage_json_read(cms_diag_path('snapshot-'.$id.'.json'));
    if (($r['schema']??null)!==1||!is_int($r['checked_at']??null)||!is_array($r['facts']??null)
        ||!in_array($r['scope']??null,['cli','web'],true)||!is_string($r['ai_status']??null))
        throw new RuntimeException('Invalid diagnostic snapshot.');
    return $r;
}
function cms_diag_collect(): array {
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
    $facts['db_private_mode']=$unknown;$facts['db_quick_check']=$unknown;
    try {
        if (cms_db_exists()) {
            $path=cms_db_path();$mode=fileperms($path);
            if ($mode!==false) $facts['db_private_mode']=cms_diag_fact(($mode&0077)===0?'ok':'error',($mode&0077)===0);
            if (extension_loaded('pdo_sqlite')&&defined('PDO::SQLITE_ATTR_OPEN_FLAGS')&&defined('PDO::SQLITE_OPEN_READONLY')) {
                $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                    PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
                $db->exec('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=1000');
                $ok=$db->query('PRAGMA quick_check(1)')->fetchColumn()==='ok';
                $facts['db_quick_check']=cms_diag_fact($ok?'ok':'error',$ok);
            }
        } else $facts['db_quick_check']=cms_diag_fact('warning',false);
    } catch(Throwable $e) {$facts['db_quick_check']=$unknown;}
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
    $facts['backup_age_hours']=$unknown;
    try {
        $dir=sps_data_path('backups');$latest=null;
        if (is_dir($dir)) foreach(new DirectoryIterator($dir) as $file)
            if (!$file->isLink()&&$file->isFile()&&preg_match('/^\d{4}-\d{2}-\d{2}[a-z0-9-]*\.zip$/D',$file->getFilename()))
                $latest=max($latest??0,$file->getMTime());
        if ($latest!==null&&$latest<=time()) {
            $age=round((time()-$latest)/3600,1);
            $facts['backup_age_hours']=cms_diag_fact($age>48?'warning':'ok',$age);
        } elseif ($latest===null) $facts['backup_age_hours']=cms_diag_fact('warning');
    } catch(Throwable $e) {}
    try {
        $count=count(cms_module_discovery()['errors']);
        $facts['module_manifest_errors']=cms_diag_fact($count?'error':'ok',$count);
    } catch(Throwable $e) {$facts['module_manifest_errors']=$unknown;}
    // No false "secure" state for checks not yet configured or implemented.
    foreach(['advisory_feed','http_probe','backup_integrity','source_integrity'] as $id) $facts[$id]=$unknown;
    return $facts;
}
function cms_diag_run(bool $manual=false): ?array {
    if (!$manual&&!cms_diag_settings()['enabled']) return null;
    $lock=cms_diag_lock();
    try {
        $cfg=cms_diag_settings();$ids=cms_diag_history_ids();$last=$ids?cms_diag_snapshot($ids[0]):null;
        $now=time();
        if (!$manual&&!cms_diag_due($cfg,$last['checked_at']??null,$now)) return null;
        $facts=cms_diag_collect();$scope=PHP_SAPI==='cli'?'cli':'web';
        if ($cfg['enabled']&&$cfg['nvd']) $facts['advisory_feed']=cms_diag_nvd_check($facts);
        $signature=cms_diag_issue_signature($facts);
        $r=['schema'=>1,'checked_at'=>$now,'scope'=>$scope,'facts'=>$facts,'ai_status'=>'disabled','ai_summary'=>null];
        if ($cfg['enabled']&&$cfg['ai']) {
            $r['ai_status']='unchanged';
            if ($manual||!$last||$scope!==$last['scope']||$signature!==cms_diag_issue_signature($last['facts'])
                ||!in_array($last['ai_status'],['ok','unchanged'],true)) {
                $r['ai_status']='not-authorized';
                if (cms_ai_allowed('diagnostics','health-analysis')) {
                    $r['ai_status']='failed';
                    try {
                        $stamp=cms_ai_permission_stamp('diagnostics','health-analysis');
                        $summary=cms_diag_ai_summary(cms_ai_model('diagnostics','health-analysis',cms_diag_ai_messages($facts,$scope,cms_diag_language())));
                        cms_ai_assert_stamp('diagnostics','health-analysis',$stamp);
                        $r['ai_summary']=$summary;$r['ai_status']='ok';
                    } catch(Throwable $e) {}
                }
            }
        }
        $id=gmdate('YmdHis',$now).'-'.bin2hex(random_bytes(8));
        sps_storage_json_write(cms_diag_path('snapshot-'.$id.'.json'),$r);
        return $r;
    } finally {fclose($lock);}
}

function cms_diag_language(): string {
    try {
        $raw=sps_storage_json_read(sps_data_path('config/languages.json'));
        $locale=$raw['default']??'ru';
        return is_string($locale)&&in_array($locale,['ru','en','de','fr','it','be'],true)?$locale:'ru';
    } catch(Throwable $e) {return 'ru';}
}
