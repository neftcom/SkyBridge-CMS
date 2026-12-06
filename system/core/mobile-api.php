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
    require_once __DIR__.'/native-auth.php';
    $enabled=cms_native_enabled(cms_db());
    $contract=cms_mobile_contract(cms_core_builtin_api_definitions(),$enabled);
    if($request['lang']!==null&&!isset(cms_languages()[$request['lang']])) throw new CmsMobileHttpError(400,'invalid_language');
    if($request['name']==='capabilities') return ['api_version'=>1,'origin'=>$origin,'language'=>cms_content_locale(),
        'authentication'=>$enabled?'device_code':'anonymous_only','calculations_available'=>$enabled&&cms_mobile_calculations_available(cms_db()),'max_page_size'=>50,'operations'=>$contract];
    // Use the existing anonymous read graph, never session/owner context.
    $result=cms_core_api_call($request['operation'],$request['input'],CmsCoreApiContext::anonymous($origin),$request['version']);
    $wire=cms_mobile_projection($request['name'],$result,$origin)+['language'=>cms_content_locale()];
    if(!cms_core_api_type($wire,cms_mobile_result_shape($request['name']))) throw new LogicException('Invalid mobile result.');
    return $wire;
}
// An authorized structure may live on a registered secondary host. A native
// grant is bound to the primary origin, so omit those links from this wire
// projection rather than inviting credential forwarding or breaking the read.
function cms_mobile_native_structure_projection(array $rows,string $origin): array {
    $out=[];
    foreach($rows as $row) {
        if(!cms_core_api_type($row,['title'=>'string','url'=>'string','mask'=>'integer']))
            throw new LogicException('Invalid native structure projection.');
        if(!str_starts_with($row['url'],$origin.'/')) continue;
        $row['url']=cms_mobile_url($row['url'],$origin);$out[]=$row;
    }
    return $out;
}
function cms_mobile_calculations_available(PDO $db): bool {
    require_once __DIR__.'/calculations.php';
    return cms_transaction($db,static fn(PDO $db)=>cms_calculation_available_definitions($db)!==[]);
}
// Only the explicitly reviewed calculation writes may use a native bearer.
// Revalidate the live grant under the writer lock; no browser cookies,
// arbitrary operation, generic native write dispatcher or owner grant.
function cms_mobile_calculation_write(PDO $db,CmsCoreApiContext $context,string $operation,array $input): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $scope=cms_native_write_scope($operation);$def=cms_core_api_definitions()[$operation]??null;
    if(!$context->isNative()||$context->database()!==$db||$db->inTransaction()||$scope===null||
        !$def||$def!==cms_calculation_api_definitions()[$operation]||$def['transport']!=='browser_post')
        throw new DomainException('Native calculation write denied.');
    $input=cms_core_api_input_definition($def,$input);
    require_once dirname(__DIR__).'/content-backup.php';
    $backup=sps_backup_lock(false);
    try {
        return cms_transaction($db,static function(PDO $db)use($context,$scope,$def,$input): array {
            cms_store_reserve_inside($db);
            $grant=$context->nativeGrant();
            if(!cms_native_scope_has($grant['scope'],$scope)) throw new CmsNativeAuthorizationError('insufficient_scope');
            return cms_core_api_dispatch($def,[$input],$context,$db,$grant['account_id'])[0];
        });
    } finally {fclose($backup);}
}
function cms_mobile_native(PDO $db,array $request): array {
    require_once __DIR__.'/native-auth.php';
    $origin=cms_native_origin(cms_current_origin());
    if(!cms_native_enabled($db)) throw new CmsMobileHttpError(403,'access_denied');
    if($request['lang']!==null&&!isset(cms_languages()[$request['lang']])) throw new CmsMobileHttpError(400,'invalid_language');
    $name=$request['name'];$input=$request['input'];
    // Validate the reviewed external contract on use, not only discovery.
    cms_mobile_contract(cms_core_builtin_api_definitions(),true);
    $calc=cms_mobile_calculation_routes()[$name]??null;
    if($calc!==null) {
        $context=CmsCoreApiContext::native($db,$origin,$request['bearer']);
        $out=$calc['effect']==='write'?cms_mobile_calculation_write($db,$context,$request['operation'],$input):
            cms_core_api_call($request['operation'],$input,$context,1);
    } elseif($name==='structures') {
        $context=CmsCoreApiContext::native($db,$origin,$request['bearer']);
        $out=cms_core_api_call($request['operation'],[],$context,1)+['language'=>cms_content_locale()];
        $out['structures']=cms_mobile_native_structure_projection($out['structures'],$origin);
    } elseif($name==='session') {
        $out=cms_transaction($db,static function(PDO $db)use($request,$origin): array {
            $grant=cms_native_grant_lookup($db,$request['bearer'],$origin,time())??throw new CmsNativeAuthorizationError('invalid_token');
            if(!cms_native_scope_has($grant['scope'],'account.read')) throw new CmsNativeAuthorizationError('insufficient_scope');
            return $grant;
        });
    } else {
        $backup=sps_backup_lock(false);
        try {
            $out=cms_transaction($db,static function(PDO $db)use($name,$input,$origin): array {
                $now=time();
                return match($name) {
                    'device'=>cms_native_device_start_inside($db,$input['client_id'],$origin,$input['scope'],$now),
                    'token'=>$input['grant_type']==='refresh_token'?
                        cms_native_refresh_inside($db,$input['client_id'],$origin,$input['refresh_token'],$now):
                        cms_native_device_poll_inside($db,$input['client_id'],$origin,$input['device_code'],$now),
                    'revoke'=>(static function()use($db,$input,$origin,$now): array {
                        cms_native_revoke_token_inside($db,$input['client_id'],$origin,$input['token'],$now);
                        return ['revoked'=>true];
                    })(),
                    default=>throw new LogicException('Unknown native route.')
                };
            });
        } finally {fclose($backup);}
        // Never roll back a refresh replay revocation or polling throttle.
        if(isset($out['error'])) throw new CmsMobileHttpError(400,$out['error']);
    }
    if(!cms_core_api_type($out,cms_mobile_result_shape($name))) throw new LogicException('Invalid native result.');
    return $out;
}
function cms_mobile_rate(PDO $db,string $name,string $ip): bool {
    if(!filter_var($ip,FILTER_VALIDATE_IP)) throw new CmsMobileHttpError(403,'request_denied');
    $scope='mobile-v1-'.$name;$limit=match($name){'search'=>15,'device'=>6,'token'=>30,'calculate','runs'=>8,default=>60};$siteLimit=match($name){'search'=>120,'device'=>120,'calculate','runs'=>120,default=>600};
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
    if($status===405) {
        $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        $name=is_string($path)?basename($path):'';
        $spec=cms_mobile_native_routes()[$name]??null;
        header('Allow: '.implode(', ',$name==='computestep'?['POST']:($spec['methods']??['GET','HEAD'])));
    }
    if($status===401) header('WWW-Authenticate: Bearer error="invalid_token"');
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
        // Credential POSTs use the backup barrier in the writer, not the public read locks.
        $calc=cms_mobile_calculation_routes()[$request['name']]??null;
        if(empty($request['native'])||($request['bearer']!==null&&($calc['effect']??null)!=='write')) $guards=sps_public_content_read_locks();
        $result=empty($request['native'])?cms_mobile_read($request):cms_mobile_native($db,$request);
        cms_mobile_emit($id,$request,$result);
    } catch(CmsMobileHttpError $e) {cms_mobile_emit($id,null,null,$e->status,$e->reason);}
    catch(CmsCalculationBusy $e) {cms_mobile_emit($id,null,null,429,'rate_limited');}
    catch(CmsNativeAuthorizationError $e) {cms_mobile_emit($id,null,null,$e->reason==='invalid_token'?401:403,$e->reason);}
    catch(DomainException $e) {cms_mobile_emit($id,null,null,403,'access_denied');}
    catch(InvalidArgumentException $e) {cms_mobile_emit($id,null,null,400,'invalid_argument');}
    catch(Throwable $e) {
        error_log('CMS: mobile API unavailable: '.get_class($e));
        cms_mobile_emit($id,null,null,503,'site_unavailable');
    } finally {foreach(array_reverse($guards) as $g) if(is_resource($g)) fclose($g);}
}
