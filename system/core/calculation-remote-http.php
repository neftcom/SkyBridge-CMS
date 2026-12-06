<?php
// SPDX-License-Identifier: MIT
// A separate machine credential domain on the existing HTTPS entrypoint.
// Disabled by default; no browser, native account, arbitrary code or owner API.
require_once __DIR__.'/calculation-remote-format.php';
require_once __DIR__.'/mobile-api-format.php';

function cms_compute_http_preflight(array $target,array $server,?string $wire,int $now): array {
    $config=cms_compute_receiver_config();
    if($config===null) throw new CmsMobileHttpError(404,'route_not_found');
    if($target['path']!==CMS_COMPUTE_PATH||$target['query']!=='') throw new CmsMobileHttpError(404,'route_not_found');
    if(($server['REQUEST_METHOD']??'')!=='POST') throw new CmsMobileHttpError(405,'method_not_allowed');
    if(strcasecmp((string)($server['HTTPS']??''),'on')!==0&&(string)($server['SERVER_PORT']??'')!=='443')
        throw new CmsMobileHttpError(403,'https_required');
    foreach(['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION','PHP_AUTH_USER','PHP_AUTH_PW','HTTP_ORIGIN','HTTP_SEC_FETCH_SITE','HTTP_COOKIE'] as $name)
        if(isset($server[$name])) throw new CmsMobileHttpError(403,'compute_transport_required');
    if(strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]))!=='application/json')
        throw new CmsMobileHttpError(415,'unsupported_media_type');
    if($wire===null||strlen($wire)>CMS_COMPUTE_REQUEST_BYTES) throw new CmsMobileHttpError(413,'request_too_large');
    try {
        $request=cms_compute_open($wire,$config['key'],'request');
        cms_compute_request_validate($request,$now);
        if(($config['operations'][$request['operation']]??null)!==$request['operation_version'])
            throw new DomainException('Compute operation not approved.');
    } catch(DomainException|InvalidArgumentException|JsonException $e) {throw new CmsMobileHttpError(403,'compute_request_denied');}
    return ['wire'=>$wire,'config'=>$config];
}
function cms_compute_http_serve(string $id,array $request,object $config): void {
    $guards=[];
    try {
        require_once __DIR__.'/calculation-remote.php';
        require_once __DIR__.'/hosts.php';
        require_once dirname(__DIR__).'/page-routes.php';
        require_once dirname(__DIR__).'/content-backup.php';
        if(empty($GLOBALS['cms_host']['primary'])||cms_current_origin()!==cms_primary_origin())
            throw new CmsMobileHttpError(403,'primary_https_origin_required');
        if(!cms_db_exists()) throw new CmsMobileHttpError(503,'site_unavailable');
        $db=cms_db();
        if(($config->ipBanRule??0)&&in_array($_SERVER['REMOTE_ADDR']??'',$config->ipBan??[],true))
            throw new CmsMobileHttpError(403,'request_denied');
        $backup=sps_backup_lock(false);
        try {$allowed=cms_mobile_rate($db,'computestep',$_SERVER['REMOTE_ADDR']??'');}
        finally {fclose($backup);}
        if(!$allowed) throw new CmsMobileHttpError(429,'rate_limited');
        $guards=sps_public_content_read_locks();
        $wire=cms_compute_receive($db,$request['wire'],$request['config'],time());
        http_response_code(200);header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
        echo $wire;
    } catch(CmsMobileHttpError $e) {cms_mobile_emit($id,null,null,$e->status,$e->reason);}
    catch(CmsCalculationBusy $e) {cms_mobile_emit($id,null,null,429,'rate_limited');}
    catch(DomainException|InvalidArgumentException|JsonException $e) {cms_mobile_emit($id,null,null,403,'compute_request_denied');}
    catch(Throwable $e) {error_log('CMS: compute receiver unavailable: '.get_class($e));cms_mobile_emit($id,null,null,503,'site_unavailable');}
    finally {foreach(array_reverse($guards) as $g) if(is_resource($g)) fclose($g);}
}
