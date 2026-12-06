<?php
require_once __DIR__.'/mobile-api-format.php';
// The preflight and error serializer must be usable before the shared
// runtime bootstrap. The normal read executor is loaded after it.

function cms_mobile_url(string $url,string $origin): string {
    if(str_starts_with($url,$origin.'/')) $url=substr($url,strlen($origin));
    $result=cms_search_evidence_url($url,$origin);
    if($result===''||cms_mobile_namespace(parse_url($url,PHP_URL_PATH)??'')||strlen($result)>8192)
        throw new LogicException('Invalid public mobile address.');
    return $result;
}
function cms_mobile_projection(string $name,array $data,string $origin): array {
    $shape=cms_mobile_item_shape($name);
    $items=[];
    foreach($data['items'] as $row) {
        if($name==='search') $row+=['pdf_text'=>false];
        $item=array_intersect_key($row,$shape);
        if(!cms_core_api_type($item,$shape)) throw new LogicException('Invalid public projection.');
        $item['url']=cms_mobile_url($item['url'],$origin);
        // API strings are plain text. A mobile client must not render them
        // as executable HTML or load arbitrary links from a response.
        $items[]=$item;
    }
    $out=['items'=>$items,'number'=>$data['number'],'pages'=>$data['pages']];
    if($name==='search') $out+=['total'=>$data['total']];
    return $out;
}
function cms_mobile_read(array $request): array {
    $origin=cms_current_origin();
    if(empty($GLOBALS['cms_host']['primary'])||$origin!==cms_primary_origin()||!str_starts_with($origin,'https://'))
        throw new CmsMobileHttpError(403,'primary_https_origin_required');
    $contract=cms_mobile_contract(cms_core_builtin_api_definitions());
    if($request['lang']!==null&&!isset(cms_languages()[$request['lang']])) throw new CmsMobileHttpError(400,'invalid_language');
    if($request['name']==='capabilities') return ['api_version'=>1,'origin'=>$origin,'language'=>cms_content_locale(),
        'authentication'=>'anonymous_only','calculations_available'=>false,'max_page_size'=>50,'operations'=>$contract];
    // Use the existing anonymous read graph, never session/owner context.
    $result=cms_core_api_call($request['operation'],$request['input'],CmsCoreApiContext::anonymous($origin),$request['version']);
    $wire=cms_mobile_projection($request['name'],$result,$origin)+['language'=>cms_content_locale()];
    if(!cms_core_api_type($wire,cms_mobile_result_shape($request['name']))) throw new LogicException('Invalid mobile result.');
    return $wire;
}
function cms_mobile_rate(PDO $db,string $name,string $ip): bool {
    if(!filter_var($ip,FILTER_VALIDATE_IP)) throw new CmsMobileHttpError(403,'request_denied');
    $scope='mobile-v1-'.$name;$limit=$name==='search'?15:60;$siteLimit=$name==='search'?120:600;
    return cms_transaction($db,static function(PDO $db)use($scope,$limit,$siteLimit,$ip): bool {
        $now=time();return cms_rate_reserve_inside($db,$scope,hash('sha256',$ip),$limit,60,$now)&&
            cms_rate_reserve_inside($db,$scope,'site',$siteLimit,60,$now);
    });
}
function cms_mobile_emit(string $id,?array $request,?array $result,int $status=200,?string $error=null): void {
    // Encode before writing headers to avoid a partial success envelope.
    $body=json_encode(cms_mobile_envelope($id,$request,$result,$error),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
    if($status===405) header('Allow: GET, HEAD');
    if($status===429) header('Retry-After: 60');
    if(($_SERVER['REQUEST_METHOD']??'')!=='HEAD') echo $body;
}
function cms_mobile_serve(string $id,array $request,object $config): void {
    $guards=[];
    try {
        require_once __DIR__.'/api.php';
        require_once __DIR__.'/hosts.php';
        require_once dirname(__DIR__).'/page-routes.php';
        require_once dirname(__DIR__).'/content-backup.php';
        if(empty($GLOBALS['cms_host']['primary'])||cms_current_origin()!==cms_primary_origin()) throw new CmsMobileHttpError(403,'primary_https_origin_required');
        if(!cms_db_exists()) throw new CmsMobileHttpError(503,'site_unavailable');
        $db=cms_db();
        if(($config->ipBanRule??0)&&in_array($_SERVER['REMOTE_ADDR']??'',$config->ipBan??[],true)) throw new CmsMobileHttpError(403,'request_denied');
        // Rate counters are private housekeeping writes; respect the
        // existing backup barrier, then use the normal public read locks.
        $backup=sps_backup_lock(false);
        try {$allowed=cms_mobile_rate($db,$request['name'],$_SERVER['REMOTE_ADDR']??'');}
        finally {fclose($backup);}
        if(!$allowed) throw new CmsMobileHttpError(429,'rate_limited');
        $guards=sps_public_content_read_locks();
        $result=cms_mobile_read($request);
        cms_mobile_emit($id,$request,$result);
    } catch(CmsMobileHttpError $e) {cms_mobile_emit($id,null,null,$e->status,$e->reason);}
    catch(InvalidArgumentException $e) {cms_mobile_emit($id,null,null,400,'invalid_argument');}
    catch(Throwable $e) {
        error_log('CMS: mobile public API unavailable: '.get_class($e));
        cms_mobile_emit($id,null,null,503,'site_unavailable');
    } finally {foreach(array_reverse($guards) as $g) if(is_resource($g)) fclose($g);}
}
