<?php
require_once __DIR__.'/format.php';
require_once __DIR__.'/advisories.php';
require_once __DIR__.'/integrity.php';
require_once __DIR__.'/source-checks.php';
require_once dirname(__DIR__).'/db-maintenance.php';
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
    $optInterval=filter_var($post['db_optimize_interval']??1440,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>intdiv(PHP_INT_MAX,60)]]);
    $optLoad=$post['db_optimize_load']??'0';
    if ($interval===false||$optInterval===false||!is_string($optLoad)||!is_numeric($optLoad)||!is_finite((float)$optLoad)||(float)$optLoad<0||!is_string($post['revision']??null)
        ||!in_array($post['enabled']??'0',['0','1'],true)||!in_array($post['ai']??'0',['0','1'],true)
        ||!in_array($post['nvd']??'0',['0','1'],true)||!in_array($post['source']??'0',['0','1'],true)||!in_array($post['backup']??'0',['0','1'],true))
        throw new InvalidArgumentException('Invalid diagnostic settings.');
    $lock=cms_diag_lock();
    try {
        $old=cms_diag_settings();
        if (!hash_equals($old['revision'],$post['revision'])) throw new DomainException('Diagnostic settings changed; refresh the page.');
        sps_storage_json_write(cms_diag_path('settings.json'),cms_diag_settings_format([
            'enabled'=>($post['enabled']??'0')==='1','ai'=>($post['ai']??'0')==='1',
            'nvd'=>($post['nvd']??'0')==='1','source'=>($post['source']??'0')==='1','backup'=>($post['backup']??'0')==='1','interval'=>$interval,'db_optimize_load'=>(float)$optLoad,'db_optimize_interval'=>$optInterval,'revision'=>bin2hex(random_bytes(16))]));
    } finally {fclose($lock);}
}
// Both forms update the same versioned settings. The existing save routine
// checks the revision again under the monitor lock; no concurrent overwrite.
function cms_diag_save_scope(array $post,string $scope): void {
    $old=cms_diag_settings();
    $monitor=['enabled','ai','nvd','source','backup','interval'];
    $db=['db_optimize_load','db_optimize_interval'];
    if (!in_array($scope,['monitor','database'],true)) throw new InvalidArgumentException('Unknown settings scope.');
    $input=['revision'=>$post['revision']??null];
    foreach($monitor as $key) $input[$key]=$scope==='monitor'?($post[$key]??'0'):(string)(int)$old[$key];
    if ($scope==='database') $input['interval']=(string)$old['interval'];
    foreach($db as $key) $input[$key]=$scope==='database'?($post[$key]??null):(string)$old[$key];
    cms_diag_save($input);
}
function cms_diag_history_iter(): iterable {
    $dir=sps_data_path('private/diagnostics');
    if (!is_dir($dir)) return;
    foreach(new DirectoryIterator($dir) as $f) {
        if (preg_match('/^snapshot-([0-9]{14}-[a-f0-9]{16})\.json$/D',$f->getFilename(),$m)) {
            if ($f->isLink()||!$f->isFile()) throw new RuntimeException('Invalid diagnostic history file.');
            yield $m[1];
        }
    }
}
function cms_diag_snapshot_kind(array $r): string {
    if(isset($r['facts']['site_crawl'])) return 'crawl';
    if(isset($r['facts']['site_browser'])) return 'browser';
    return 'monitor';
}
function cms_diag_snapshot_origin(array $r): ?string {
    $v=$r['facts']['site_crawl']['value']??$r['facts']['site_browser']['value']??null;
    return is_string($v['origin']??null)?$v['origin']:null;
}
function cms_diag_history_ids(?string $kind=null): array {
    $ids=iterator_to_array(cms_diag_history_iter(),false);rsort($ids,SORT_STRING);
    if ($kind===null) return $ids;
    if (!in_array($kind,['monitor','crawl','browser'],true)) throw new InvalidArgumentException('Invalid diagnostic history kind.');
    return array_values(array_filter($ids,static function(string $id) use($kind): bool {
        try {return cms_diag_snapshot_kind(cms_diag_snapshot($id))===$kind;}
        catch(Throwable) {return $kind==='monitor';}
    }));
}
function cms_diag_latest_monitor_id(): ?string {
    foreach(cms_diag_history_ids() as $id) {
        try {if (cms_diag_snapshot_kind(cms_diag_snapshot($id))==='monitor') return $id;}
        catch(Throwable) {return $id;}
    }
    return null;
}
// Caller holds the common monitor lock. All measurement kinds share one
// immutable snapshot store and one sequence; never overwrite a snapshot.
function cms_diag_publish_snapshot(string $id,array $snapshot): void {
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
    $path=cms_diag_path('snapshot-'.$id.'.json');if (file_exists($path)||is_link($path)) throw new RuntimeException('Diagnostic snapshot already exists.');
    sps_storage_json_write($path,$snapshot);
}
function cms_diag_latest_id(): ?string {
    $latest=null;foreach(cms_diag_history_iter() as $id) if ($latest===null||strcmp($id,$latest)>0) $latest=$id;
    return $latest;
}
function cms_diag_snapshot(string $id): array {
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
    $r=sps_storage_json_read(cms_diag_path('snapshot-'.$id.'.json'));
    if (($r['schema']??null)!==1||!is_int($r['checked_at']??null)||!is_array($r['facts']??null)
        ||!in_array($r['scope']??null,['cli','web'],true)||!in_array($r['ai_status']??null,['disabled','unchanged','not-authorized','failed','ok'],true)
        ||!array_key_exists('ai_summary',$r)||($r['ai_summary']!==null&&!is_string($r['ai_summary'])))
        throw new RuntimeException('Invalid diagnostic snapshot.');
    foreach($r['facts'] as $id=>$row) if (!is_string($id)||!is_array($row)||!in_array($row['status']??null,['ok','warning','error','unavailable'],true)||!array_key_exists('value',$row))
        throw new RuntimeException('Invalid diagnostic fact.');
    return $r;
}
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
    $facts+=array_fill_keys(['db_private_mode','db_quick_check','db_full_check','db_foreign_keys','db_schema','db_version','db_bytes','db_reusable_bytes'],$unknown);
    try {
        if (cms_db_exists()) {
            $path=cms_db_path();$mode=fileperms($path);
            if ($mode!==false) $facts['db_private_mode']=cms_diag_fact(($mode&0077)===0?'ok':'error',($mode&0077)===0);
            if ($mode!==false&&($mode&0077)===0&&extension_loaded('pdo_sqlite')) {
                $r=cms_db_maintenance_read($fullDatabase);
                $facts[$fullDatabase?'db_full_check':'db_quick_check']=cms_diag_fact($r['integrity']?'ok':'error',$r['integrity']);
                $facts['db_foreign_keys']=cms_diag_fact($r['foreign_keys']?'ok':'error',$r['foreign_keys']);
                if ($r['schema']!==null) $facts['db_schema']=cms_diag_fact($r['schema']?'ok':'error',$r['schema']);
                $facts['db_version']=cms_diag_fact($r['version']===CMS_DB_SCHEMA?'ok':'warning',$r['version']);
                $facts['db_bytes']=cms_diag_fact('ok',$r['bytes']);
                $facts['db_reusable_bytes']=cms_diag_fact('ok',$r['reusable_bytes']);
            }
        } else $facts[$fullDatabase?'db_full_check':'db_quick_check']=cms_diag_fact('warning',false);
    } catch(Throwable $e) {if(cms_db_maintenance_corrupt($e))$facts[$fullDatabase?'db_full_check':'db_quick_check']=cms_diag_fact('error',false);}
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
function cms_diag_run(bool $manual=false,bool $fullDatabase=false,bool $sourceChecks=false): ?array {
    if (!$manual&&!cms_diag_settings()['enabled']) return null;
    $lock=cms_diag_lock();
    try {
        $cfg=cms_diag_settings();$latest=cms_diag_latest_id();$lastId=cms_diag_latest_monitor_id();$last=null;$previousBad=false;
        if ($lastId!==null) try {$last=cms_diag_snapshot($lastId);}catch(Throwable $e) {$previousBad=true;}
        $now=time();
        if (!$manual&&!cms_diag_due($cfg,$last['checked_at']??null,$now)) return null;
        $optimization=$last['facts']['db_optimization']??cms_diag_fact('unavailable');
        $optimizedAt=$optimization['value']??null;
        if (!is_int($optimizedAt)||$optimizedAt<1) $optimizedAt=null;
        $optimization=cms_diag_fact($optimization['status'],$optimizedAt);
        if ($cfg['db_optimize_load']<=0) $optimization=cms_diag_fact('unavailable',$optimizedAt);
        elseif (!$manual&&PHP_SAPI==='cli'&&cms_diag_optimize_due($cfg,$optimizedAt,$now)) {
            try {
                $result=cms_db_maintenance_optimize($cfg['db_optimize_load']);
                $optimization=$result['status']==='COMPLETED'?cms_diag_fact('ok',time()):cms_diag_fact('warning',$optimizedAt);
            } catch(Throwable $e) {$optimization=cms_diag_fact('error',$optimizedAt);}
        }
        $facts=cms_diag_collect($cfg['source'],$cfg['backup'],$fullDatabase,$sourceChecks);
        $facts['db_optimization']=$optimization;
        $facts['previous_snapshot']=cms_diag_fact($previousBad?'warning':($last?'ok':'unavailable'));
        $scope=PHP_SAPI==='cli'?'cli':'web';
        if ($cfg['enabled']&&$cfg['nvd']) $facts['advisory_feed']=cms_diag_nvd_check($facts);
        $r=['schema'=>1,'checked_at'=>$now,'scope'=>$scope,'facts'=>$facts,'ai_status'=>'disabled','ai_summary'=>null];
        cms_diag_analyze($r,$cfg,$last,$manual);
        $id=cms_diag_next_id($now,$latest);
        cms_diag_publish_snapshot($id,$r);
        return $r;
    } finally {fclose($lock);}
}

// Shared analyzer for every immutable diagnostic measurement.
function cms_diag_analyze(array &$r,array $cfg,?array $last,bool $manual): void {
    if (!$cfg['enabled']||!$cfg['ai']) return;
    $r['ai_status']='not-authorized';$stamp=null;
    try {$stamp=cms_ai_permission_stamp('diagnostics','health-analysis');}catch(Throwable){}
    if ($stamp===null) return;
    $language=cms_diag_language();$r['ai_stamp']=$stamp;$r['ai_language']=$language;
    $r['ai_status']='unchanged';$facts=$r['facts'];$scope=$r['scope'];
    if (!cms_diag_should_analyze($manual,$last,$scope,cms_diag_issue_signature($facts),$stamp,$language)) return;
    $r['ai_status']='failed';
    try {
        $summary=cms_diag_ai_summary(cms_ai_model('diagnostics','health-analysis',cms_diag_ai_messages($facts,$scope,$language)));
        cms_ai_assert_stamp('diagnostics','health-analysis',$stamp);
        $r['ai_summary']=$summary;$r['ai_status']='ok';
    } catch(Throwable){}
}

function cms_diag_language(): string {
    try {
        $raw=sps_storage_json_read(sps_data_path('config/languages.json'));
        $locale=$raw['default']??'ru';
        return is_string($locale)&&in_array($locale,['ru','en','de','fr','it','be'],true)?$locale:'ru';
    } catch(Throwable $e) {return 'ru';}
}
