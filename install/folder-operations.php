<?php
// Internal folder state machine; loaded only by the installer.
if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}

function folder_work(string $site,string $dir): void {
    $control=folder_lock($dir,'control');$accepted=false;
    try {
        $job=folder_read($dir,'folder-job');
        if (!folder_authorized($job)||$job['package']!==SPS_FOLDER_PACKAGE) {http_response_code(403);return;}
        $phase=$job['phase'];
        if (in_array($phase,['done','reverted'],true)) {folder_page($phase);return;}
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
            folder_page($phase==='files'?'files_step':$phase,folder_form('continue',$job['csrf'],false,true,$phase),$phase==='migrate'&&empty($job['changed'])?folder_text('no_migrations'):'');return;
        }
        if (!folder_origin()||($_POST['folder']??'')!=='continue'||!is_string($_POST['csrf']??null)||!hash_equals($job['csrf'],$_POST['csrf'])) {http_response_code(403);return;}
        if (($_POST['phase']??null)!==$phase) {header('Location: /install/',true,303);return;}
        $traffic=folder_lock($dir,'traffic');
        $GLOBALS['sps_folder_traffic']=$traffic;
        try {
            $m=folder_files();$backup=$dir.'/folder-'.$job['id'];
            switch ($phase) {
                case 'queued':
                    $changes=folder_plan($site,$m,folder_read($dir,'folder-baseline')['files']??folder_read($dir,'baseline')['files']??[]);
                    if (!is_dir($backup)&&!mkdir($backup,0700)) throw new RuntimeException('files');
                    foreach ($changes as $name=>$item) {
                        if ($item['old']===null) continue;
                        $bytes=file_get_contents(folder_path($site,$name));
                        if (!is_string($bytes)||hash('sha256',$bytes)!==$item['old']) throw new DomainException($name);
                        folder_write($backup.'/'.hash('sha256',$name),$bytes,0600);
                    }
                    folder_stage_runtime($site,$backup,$m,$changes);
                    $job['changes']=$changes;$job['phase']='backup';
                    break;
                case 'backup':
                    folder_step_runtime($site,$backup);$db=cms_db_open_existing();$plan=cms_db_update_preflight();
                    $job['plan']=$plan['id'];$job['changed']=$plan['changed'];
                    if ($plan['changed']) {
                        if (!class_exists('SQLite3')||!method_exists('SQLite3','backup')) throw new RuntimeException('sqlite_backup');
                        $tmp=$backup.'/before.tmp';
                        if (is_file($tmp)) unlink($tmp);
                        $db->exec('VACUUM INTO '.$db->quote($tmp));
                        $snapshot=folder_readonly($tmp);cms_db_integrity($snapshot,true);
                        if (cms_db_update_plan($snapshot)['id']!==$plan['id']) throw new RuntimeException('db');
                        $snapshot=null;
                        if (!chmod($tmp,0600)||!rename($tmp,$backup.'/before.sqlite3')) throw new RuntimeException('files');
                        $job['restore_sha']=folder_hash($backup.'/before.sqlite3');
                    } else {
                        $job['checkpoint']=cms_db_checkpoint_create($db,$plan)['id'];
                    }
                    $job['phase']='migrate';break;
                case 'migrate':
                    folder_step_runtime($site,$backup);$plan=cms_db_update_preflight();
                    if ($plan['changed']) cms_db_apply_update(cms_db_open_existing(),$job['plan']);
                    if (cms_db_update_preflight()['changed']) throw new RuntimeException('db');
                    $job['phase']='files';break;
                case 'files':
                    folder_overlay($site,$backup,$job['changes']);
                    $job['phase']='finish';break;
                case 'finish':
                    if (!defined('DR')) define('DR',$site);
                    require_once $site.'/system/core/db-update.php';
                    if (cms_db_update_preflight()['changed']) throw new RuntimeException('db');
                    folder_remove_staged_update($backup,$m);
                    folder_open_site($dir,$job,true,$m);$accepted=true;break;
                case 'undo':
                    folder_overlay($site,$backup,$job['changes']??[],true);
                    if (isset($job['restore_sha'])) folder_restore_database($site,$backup,$job);
                    folder_open_site($dir,$job,false,[]);break;
                default: throw new RuntimeException('resume');
            }
            if (!in_array($phase,['finish','undo'],true)) folder_record($dir,'folder-job',$job);
        } catch (Throwable $e) {
            if ($phase==='undo') throw $e;
            error_log('CMS folder installer: '.$e->getMessage());
            $job['phase']='undo';
            $job['reason']=in_array($phase,['backup','migrate','finish'],true)?'db':'files';
            if ($e->getMessage()==='sqlite_backup') $job['reason']='sqlite_backup';
            folder_record($dir,'folder-job',$job);
        } finally {unset($GLOBALS['sps_folder_traffic']);fclose($traffic);}
    } finally {fclose($control);}
    $cleaned=$accepted&&folder_auto_cleanup($site);
    header('Location: '.($cleaned?'/':'/install/'),true,303);
}

// Recover an interrupted operation from another browser using the private hosting file.
function folder_recovery(string $site,string $dir): void {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if ($method==='GET') {
        $csrf=bin2hex(random_bytes(24));folder_cookie('recover',$csrf);
        $form=folder_recover_form($csrf);
        folder_page('resume',$form,'data/private/install-recovery.dat');return;
    }
    $csrf=$_COOKIE['__Host-cms_folder_recover']??null;
    if ($method!=='POST'||!folder_origin()||!is_string($csrf)||$csrf===''||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])) {http_response_code(403);return;}
    $control=folder_lock($dir,'control');
    try {
        $job=folder_read($dir,'folder-job');$file=folder_path($site,'data/private/install-recovery.dat');
        $given=$_POST['key']??null;
        if ($job['package']!==SPS_FOLDER_PACKAGE||in_array($job['phase'],['done','reverted'],true)||!is_string($given)||!is_file($file)||!preg_match('/^[a-f0-9]{64}$/D',trim($given))||!hash_equals(trim(file_get_contents($file)),trim($given))) {http_response_code(403);return;}
        $key=bin2hex(random_bytes(32));$job['secret']=hash('sha256',$key);$job['csrf']=bin2hex(random_bytes(24));
        folder_write($file,bin2hex(random_bytes(32)),0600);
        folder_record($dir,'folder-job',$job);folder_cookie('job',$key);
        header('Location: /install/',true,303);
    } finally {fclose($control);}
}

function folder_readonly(string $file): PDO {
    $db=new PDO('sqlite:'.$file,null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY,
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=1000');
    return $db;
}

function folder_entry(string $site): void {
    try {
        if (is_file(__DIR__.'/.unpacking')||!is_file($site.'/system/global.dat')) {folder_clean($site);exit;}
        $dir=folder_dir($site);
        $job=$dir?folder_read($dir,'folder-job'):[];
        if ($job&&($job['package']??'')===SPS_FOLDER_PACKAGE&&!in_array($job['phase'],['done','reverted'],true)&&($_GET['recover']??'')==='1') {
            folder_recovery($site,$dir);exit;
        }
        if ($job&&!in_array($job['phase'],['done','reverted'],true)&&($job['package']??'')===SPS_FOLDER_PACKAGE&&folder_authorized($job)) {folder_work($site,$dir);exit;}
        if ($job&&($job['package']??'')===SPS_FOLDER_PACKAGE&&$job['phase']==='reverted'&&folder_authorized($job)&&!isset($_GET['retry'])) {
            folder_page('reverted',folder_retry_link(),folder_text($job['reason']??'files'));exit;
        }
        // Read a populated database without running the live application's initialization.
        $file=folder_path($site,'data/private/core/site.sqlite3');
        if (is_file($file)) {
            $db=folder_readonly($file);
            $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
            if ($version<SPS_FOLDER_BASE||$version>SPS_FOLDER_TARGET) {
                http_response_code(422);folder_page('unsupported','','SQLite '.$version.' → '.SPS_FOLDER_TARGET);exit;
            }
        }
    } catch (Throwable $e) {folder_error($e);exit;}
}

