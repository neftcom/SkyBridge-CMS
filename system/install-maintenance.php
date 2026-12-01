<?php
require_once __DIR__.'/site-maintenance.php';
require_once __DIR__.'/site-origin.php';
require_once __DIR__.'/core/locale.php';

function sps_install_method(): string {
    header('Cache-Control: no-store, private');header('Referrer-Policy: strict-origin');
    header('Content-Type: text/html; charset=utf-8');
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if (!in_array($method,['GET','HEAD','POST'],true)) {
        header('Allow: GET, HEAD, POST');http_response_code(405);exit;
    }
    return $method;
}
function sps_install_panel(): ?string {
    $panel=getenv('SKYBRIDGE_TLS_PANEL_URL')?:sps_installer_file()['tls_panel_url']??null;
    if (!is_string($panel)||!filter_var($panel,FILTER_VALIDATE_URL)) return null;
    $parts=parse_url($panel);
    return ($parts['scheme']??'')==='https'&&!isset($parts['user'])&&!isset($parts['pass'])?$panel:null;
}
function sps_install_certificate(bool $owner): void {
    $method=sps_install_method();
    $secure=defined('HTTPS')&&HTTPS;
    $origin=sps_site_origin_configured();
    $dir=sps_maintenance_dir();
    $record=$dir?sps_maintenance_read($dir,'tls'):[];
    if ($origin==='') {
        $host=$record['domain']??parse_url(sps_site_origin_from_server($_SERVER,''),PHP_URL_HOST);
        $origin='https://'.$host;
    }
    $hostname=strtolower((string)parse_url($origin,PHP_URL_HOST));
    $expected=$secure?$origin:'http://'.$hostname;
    $actual=cms_security_origin(($secure?'https://':'http://').($_SERVER['HTTP_HOST']??''));
    if (!str_starts_with($origin,'https://')||$actual===null||$actual!==cms_security_origin($expected)) {
        http_response_code(404);return;
    }
    $domainMatches=($record['domain']??null)===$hostname;
    $first=$domainMatches&&($record['first_until']??0)>time();
    $eligible=$domainMatches&&($owner||$first);
    $visible=$domainMatches&&($eligible||$owner||(($record['phase']??'')!=='ready'&&($record['view_until']??0)>time()));
    $phase=$visible?($record['phase']??''):'';
    $pending=$dir&&$visible&&is_file($dir.'/tls-request.json')&&$phase==='ready';
    $panel=sps_install_panel();
    $ticket=$record['ticket']??'';
    $notice='';
    if ($method==='POST') {
        if ($owner) sps_admin_post();
        if (!$eligible||!cms_security_same_origin($_SERVER,$expected)||($_POST['action']??'')!=='certificate') {
            http_response_code(403);return;
        }
        if (is_string($_POST['ticket']??null)&&sps_maintenance_request($dir,'tls','certificate',$_POST['ticket'])) {
            header('Location: /install/?https=1',true,303);return;
        }
        http_response_code(409);$notice='mt_stale';
    }
    $screen='tls';require dirname(__DIR__).'/templates/admin/maintenance.php';
}
function sps_install_update(): void {
    $method=sps_install_method();
    $dir=sps_maintenance_dir();$record=$dir?sps_maintenance_read($dir,'update'):[];
    $phase=$record['phase']??'';$ticket=$record['ticket']??'';
    $pending=$dir&&is_file($dir.'/update-request.json')&&in_array($phase,['ready','trial'],true);
    $notice='';$checked=null;
    $filePlan=[];
    if ($dir&&isset($record['sha'])&&in_array($phase,['ready','trial','failed'],true)) {
        $review=sps_maintenance_read($dir,'offer-review');
        if (($review['sha']??null)===$record['sha']) $filePlan=$review['changes']??[];
    }
    $schema=(int)cms_db()->query('PRAGMA user_version')->fetchColumn();
    $opcache=extension_loaded('Zend OPcache')&&filter_var(ini_get('opcache.enable'),FILTER_VALIDATE_BOOLEAN);
    if ($opcache&&$phase==='ready') $notice='mt_opcache';
    $expected=$dir?sps_install_expected_zip($dir):null;
    $intake=$dir?sps_maintenance_read($dir,'intake'):[];
    $workerLast=$dir?(sps_maintenance_read($dir,'worker')['started_at']??null):null;
    $canUpload=$dir&&$expected&&is_file($dir.'/baseline.json')&&!$pending&&!in_array($phase,['switching','trial','reverting','accepting'],true);
    $uploadQueued=$canUpload&&($_SESSION['cms_waiting_zip']??null)===$expected&&($intake['sha']??null)!==$expected;
    if ($expected===null) unset($_SESSION['cms_waiting_zip']);
    if ($method==='POST') {
        require_once __DIR__.'/core/db-update.php';
        // PHP discards both the file and CSRF field when post_max_size is exceeded.
        // Report the transport error only to the signed-in owner. No action runs.
        if (($_GET['upload']??'')==='1'&&!$_POST&&!$_FILES&&sps_same_origin()) {
            http_response_code(413);$notice='mt_upload_error';
        } else {
            sps_admin_post();
            $action=$_POST['action']??null;
            if ($action==='upload') {
                $notice=$canUpload&&($_POST['approved']??null)===$expected?sps_install_receive_zip($dir,$expected):'mt_stale';
                if ($notice==='') {
                    $_SESSION['cms_waiting_zip']=$expected;
                    header('Location: /install/',true,303);return;
                }
                http_response_code($notice==='mt_stale'?409:422);
            } elseif ($action==='check') {
                try {$checked=cms_db_update_preflight();}
                catch (Throwable $e) {http_response_code(422);$notice='mt_bad_db';}
            } elseif (!in_array($action,['apply','accept','rollback'],true)||!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) {
                http_response_code(403);$notice='mt_denied';
            } else {
                if ($action!=='rollback') {
                    try {cms_db_update_preflight();}
                    catch (Throwable $e) {http_response_code(422);$notice='mt_bad_db';}
                }
                if ($notice!=='mt_bad_db') {
                    if (!$dir||($opcache&&$action==='apply')||!is_string($_POST['ticket']??null)||!sps_maintenance_request($dir,'update',$action,$_POST['ticket'])) {
                        http_response_code(409);$notice='mt_stale';
                    } else {header('Location: /install/',true,303);return;}
                }
            }
        }
    }
    $screen='update';require dirname(__DIR__).'/templates/admin/maintenance.php';
}

function sps_install_expected_zip(string $dir): ?string {
    $marker=$dir.'/incoming/release.sha256';
    if (!file_exists($marker)&&!is_link($marker)) return null;
    if (realpath($marker)!==$marker||!is_file($marker)||filesize($marker)>128) return '';
    $contents=file_get_contents($marker);
    return is_string($contents)&&preg_match('/\A([a-f0-9]{64})[ \t\r\n]*\z/',$contents,$m)?$m[1]:'';
}
function sps_install_receive_zip(string $dir,string $expected): string {
    $file=$_FILES['package']??null;
    if (!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
        return 'mt_upload_error';
    if (!hash_equals($expected,hash_file('sha256',$file['tmp_name']))) return 'mt_wrong_sha';
    $path=$dir.'/control.lock';
    $lock=realpath($path)===$path?fopen($path,'rb'):false;
    if (!$lock) return 'mt_stale';
    $temp=null;
    try {
        if (!flock($lock,LOCK_EX|LOCK_NB)||sps_install_expected_zip($dir)!==$expected||
            is_file($dir.'/update-request.json')||!is_file($dir.'/baseline.json')||
            in_array(sps_maintenance_read($dir,'update')['phase']??'', ['switching','trial','reverting','accepting'],true)) return 'mt_stale';
        $inbox=$dir.'/incoming';
        $temp=tempnam($inbox,'.upload-');
        if (!$temp||dirname($temp)!==$inbox||!move_uploaded_file($file['tmp_name'],$temp)||!chmod($temp,0600)) return 'mt_upload_error';
        if (!rename($temp,$inbox.'/release.zip')) return 'mt_upload_error';
        $old=$dir.'/intake.json';
        if (is_file($old)) unlink($old);
        return '';
    } finally {if ($temp&&is_file($temp)) unlink($temp);fclose($lock);}
}
