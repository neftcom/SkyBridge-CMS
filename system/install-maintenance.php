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
    $notice='';
    require_once __DIR__.'/core/db-update.php';
    try {$plan=cms_db_update_preflight();}
    catch(Throwable $e) {$plan=null;$notice='mt_bad_db';}
    $opcache=extension_loaded('Zend OPcache')&&filter_var(ini_get('opcache.enable'),FILTER_VALIDATE_BOOLEAN);
    if ($opcache&&$phase==='ready') $notice='mt_opcache';
    if ($method==='POST') {
        sps_admin_post();
        $action=$_POST['action']??null;
        $valid=is_string($action)&&in_array($action,['apply','accept','rollback'],true);
        if (!$valid||!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) {
            http_response_code(403);$notice='mt_denied';
        } elseif (!$dir||($action!=='rollback'&&$plan===null)||($opcache&&$action==='apply')||!is_string($_POST['ticket']??null)
            ||!sps_maintenance_request($dir,'update',$action,$_POST['ticket'])) {
            http_response_code(409);$notice='mt_stale';
        } else {header('Location: /install/',true,303);return;}
    }
    $screen='update';require dirname(__DIR__).'/templates/admin/maintenance.php';
}
