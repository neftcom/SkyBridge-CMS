<?php
require_once dirname(__DIR__).'/request-core.php';
require_once __DIR__.'/search-text.php';
require_once __DIR__.'/native-auth-format.php';
require_once __DIR__.'/calculation-format.php';

// Only reviewed wire operations. This is not a projection of every
// internal operation, a module export list or a client-selected dispatcher.
function cms_mobile_routes(): array {
    return [
        'capabilities'=>['operation'=>'capabilities','version'=>1,'fields'=>[],'required'=>[]],
        'addresses'=>['operation'=>'public_addresses.page','version'=>1,'fields'=>['number'=>'positive','size'=>'page_size'],'required'=>[]],
        'search'=>['operation'=>'search.query','version'=>1,'fields'=>['q'=>'query','kind'=>'kind','match'=>'match','sort'=>'sort','p'=>'positive','size'=>'page_size'],'required'=>['q']]
    ];
}
// Credential routes are transport operations, not internal domain writes.
function cms_mobile_native_routes(): array {
    return [
        'device'=>['operation'=>'native.device','version'=>1,'methods'=>['POST'],'auth'=>'public_client','fields'=>['client_id'=>'string','scope'=>'string'],'required'=>['client_id']],
        'token'=>['operation'=>'native.token','version'=>1,'methods'=>['POST'],'auth'=>'public_client','fields'=>['client_id'=>'string','grant_type'=>'string','device_code'=>'string','refresh_token'=>'string'],'required'=>['client_id','grant_type']],
        'revoke'=>['operation'=>'native.revoke','version'=>1,'methods'=>['POST'],'auth'=>'public_client','fields'=>['client_id'=>'string','token'=>'string'],'required'=>['client_id','token']],
        'session'=>['operation'=>'native.session','version'=>1,'methods'=>['GET','HEAD'],'auth'=>'bearer','scope'=>'account.read','fields'=>[],'required'=>[]],
        'structures'=>['operation'=>'structures.catalog','version'=>1,'methods'=>['GET','HEAD'],'auth'=>'bearer','scope'=>'structures.read','fields'=>[],'required'=>[]]
    ]+cms_mobile_calculation_routes();
}
// An explicit external surface over the same core operation declarations.
// Status and result reads use POST to keep job IDs/parameters out of URLs.
const CMS_MOBILE_CALCULATION_BODY_BYTES=2097152;
function cms_mobile_calculation_routes(): array {
    $defs=cms_calculation_api_definitions();$out=[];
    $names=['calculations'=>'catalog','calculate'=>'run','runs'=>'submit','runstatus'=>'status','runresults'=>'results','runcontrol'=>'control'];
    foreach($names as $name=>$op) {
        $operation='calculation.'.$op;$d=$defs[$operation];
        $scope=$d['effect']==='write'?cms_native_write_scope($operation):cms_native_operation_scope($operation);
        $out[$name]=['operation'=>$operation,'version'=>1,'methods'=>$name==='calculations'?['GET','HEAD']:['POST'],
            'auth'=>'bearer','scope'=>$scope,'fields'=>$d['fields'],'required'=>$d['required'],'calculation'=>true,'effect'=>$d['effect']];
    }
    return $out;
}
function cms_mobile_body_limit(string $path): int {
    if(preg_match('~^/api/v1/([a-z]+)$~D',$path,$m)&&isset(cms_mobile_calculation_routes()[$m[1]]))
        return CMS_MOBILE_CALCULATION_BODY_BYTES;
    return 4096;
}
// PHP validates JSON syntax and depth. A lexical pass detects duplicate
// object keys (including escaped spellings), so no caller may exploit
// ambiguous last-key-wins parsing. Both checks use the same bounded body.
function cms_mobile_json_object(?string $body): array {
    if($body===null||strlen($body)>CMS_MOBILE_CALCULATION_BODY_BYTES||!str_starts_with(ltrim($body),'{'))
        throw new CmsMobileHttpError(400,'invalid_argument');
    try {$value=json_decode($body,true,32,JSON_THROW_ON_ERROR);}
    catch(JsonException $e) {throw new CmsMobileHttpError(400,'invalid_argument');}
    if(!is_array($value)) throw new CmsMobileHttpError(400,'invalid_argument');
    $stack=[];$length=strlen($body);$i=0;
    while($i<$length) {
        $i+=strcspn($body,"\"{}[]",$i);
        if($i>=$length) break;
        $char=$body[$i++];
        if($char==='"') {
            $start=$i-1;
            while($i<$length) {
                $i+=strcspn($body,"\"\\",$i);
                $end=$body[$i++];
                if($end==='"') break;
                ++$i;
            }
            $after=$i+strspn($body," \t\r\n",$i);
            if(($body[$after]??null)===':') {
                $key=json_decode(substr($body,$start,$i-$start),true,4,JSON_THROW_ON_ERROR);
                $top=count($stack)-1;
                if($top<0||$stack[$top]===null||array_key_exists($key,$stack[$top]))
                    throw new CmsMobileHttpError(400,'invalid_argument');
                $stack[$top][$key]=true;
            }
        } elseif($char==='{') $stack[]=[];
        elseif($char==='[') $stack[]=null;
        else array_pop($stack);
    }
    return $value;
}
function cms_mobile_calculation_input(array $spec,?string $body,array $server): array {
    if(isset($server['HTTP_ORIGIN'])||isset($server['HTTP_SEC_FETCH_SITE'])) throw new CmsMobileHttpError(403,'native_transport_required');
    if(strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]))!=='application/json')
        throw new CmsMobileHttpError(415,'unsupported_media_type');
    $input=cms_mobile_json_object($body);
    if(array_diff_key($input,$spec['fields'])||array_diff($spec['required'],array_keys($input))) throw new CmsMobileHttpError(400,'invalid_argument');
    foreach($input as $key=>$value) {
        $ok=match($spec['fields'][$key]) {'string'=>is_string($value),'positive'=>is_int($value)&&$value>0,'integer'=>is_int($value),'array'=>is_array($value)&&array_is_list($value),default=>false};
        if(!$ok) throw new CmsMobileHttpError(400,'invalid_argument');
    }
    if(!preg_match('/^block\.[a-z][a-z0-9-]*\.[a-z][a-z0-9_]*$/D',$input['operation']??''))
        throw new CmsMobileHttpError(400,'invalid_argument');
    foreach(['job_id','request_key'] as $key)
        if(isset($input[$key])&&!preg_match('/^[a-f0-9]{32}$/D',$input[$key])) throw new CmsMobileHttpError(400,'invalid_argument');
    if(isset($input['executor'])&&!in_array($input['executor'],['local','remote'],true)) throw new CmsMobileHttpError(400,'invalid_argument');
    if(isset($input['action'])&&!in_array($input['action'],['pause','resume','cancel','purge'],true)) throw new CmsMobileHttpError(400,'invalid_argument');
    return $input;
}
function cms_mobile_native_request(string $name,array $spec,array $target,array $server,?string $body): array {
    $method=$server['REQUEST_METHOD']??'';
    $hasAuth=isset($server['HTTP_AUTHORIZATION'])||isset($server['REDIRECT_HTTP_AUTHORIZATION'])||isset($server['PHP_AUTH_USER'])||isset($server['PHP_AUTH_PW']);
    $token=null;$lang=null;$input=[];
    if($spec['auth']==='bearer') {
        $token=cms_native_bearer($server);
        if($token===null) throw new CmsMobileHttpError(401,'invalid_token');
        $query=cms_mobile_query_string($target['query']);
        if(array_diff(array_keys($query),['lang','operation_version'])) throw new CmsMobileHttpError(400,'invalid_argument');
        if(isset($query['operation_version'])&&$query['operation_version']!=='1') throw new CmsMobileHttpError(409,'operation_version_unavailable');
        $lang=$query['lang']??null;
        if($lang!==null&&!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$lang)) throw new CmsMobileHttpError(400,'invalid_language');
        if(!empty($spec['calculation'])&&$method==='POST') $input=cms_mobile_calculation_input($spec,$body,$server);
    } else {
        if($hasAuth) throw new CmsMobileHttpError(403,'authorization_not_allowed');
        // Prevent browser form submissions and credential leakage to URLs.
        if(isset($server['HTTP_ORIGIN'])||isset($server['HTTP_SEC_FETCH_SITE'])) throw new CmsMobileHttpError(403,'native_transport_required');
        if($target['query']!=='') throw new CmsMobileHttpError(400,'invalid_argument');
        if(strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]))!=='application/x-www-form-urlencoded')
            throw new CmsMobileHttpError(415,'unsupported_media_type');
        if($body===null||strlen($body)>4096) throw new CmsMobileHttpError(400,'invalid_argument');
        $input=cms_mobile_query_string($body);
        if(array_diff(array_keys($input),array_keys($spec['fields']))||array_diff($spec['required'],array_keys($input)))
            throw new CmsMobileHttpError(400,'invalid_argument');
        try {
            cms_native_client($input['client_id']);
            if($name==='device') $input['scope']=cms_native_scope($input['scope']??'account.read');
            elseif($name==='token') {
                $field=match($input['grant_type']) {'urn:ietf:params:oauth:grant-type:device_code'=>'device_code','refresh_token'=>'refresh_token',default=>null};
                if($field===null||!isset($input[$field])||count($input)!==3) throw new InvalidArgumentException('Invalid native token request.');
            }
        } catch(InvalidArgumentException $e) {throw new CmsMobileHttpError(400,'invalid_argument');}
    }
    return ['name'=>$name,'operation'=>$spec['operation'],'version'=>1,'input'=>$input,'lang'=>$lang,'native'=>true,'bearer'=>$token];
}
function cms_mobile_namespace(string $path): bool {
    return preg_match('~^/api(?:/|$)~iD',rawurldecode($path))===1;
}
final class CmsMobileHttpError extends RuntimeException {
    public function __construct(public readonly int $status,public readonly string $reason) {parent::__construct($reason);}
}
function cms_mobile_query_string(string $query): array {
    if(strlen($query)>4096) throw new CmsMobileHttpError(400,'invalid_query');
    if($query==='') return [];
    $out=[];
    foreach(explode('&',$query) as $pair) {
        if(!str_contains($pair,'=')||preg_match('/%(?![0-9a-f]{2})/i',$pair)) throw new CmsMobileHttpError(400,'invalid_query');
        [$key,$value]=array_map('urldecode',explode('=',$pair,2));
        if(!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||array_key_exists($key,$out)||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new CmsMobileHttpError(400,'invalid_query');
        $out[$key]=$value;
    }
    return $out;
}
function cms_mobile_positive(string $value): int {
    if(!preg_match('/^[1-9][0-9]*$/D',$value)||(string)(int)$value!==$value) throw new CmsMobileHttpError(400,'invalid_argument');
    return (int)$value;
}
function cms_mobile_request(array $target,array $server,?string $body=null): array {
    $method=$server['REQUEST_METHOD']??'';
    if(!preg_match('~^/api/v1/([a-z]+)$~D',$target['path'],$m)) throw new CmsMobileHttpError(404,'route_not_found');
    $name=$m[1];$native=cms_mobile_native_routes()[$name]??null;
    $spec=$native??cms_mobile_routes()[$name]??throw new CmsMobileHttpError(404,'route_not_found');
    if(!in_array($method,$spec['methods']??['GET','HEAD'],true)) throw new CmsMobileHttpError(405,'method_not_allowed');
    $https=strcasecmp((string)($server['HTTPS']??''),'on')===0||(string)($server['SERVER_PORT']??'')==='443';
    if(!$https) throw new CmsMobileHttpError(403,'https_required');
    if($native!==null) return cms_mobile_native_request($name,$spec,$target,$server,$body);
    if(isset($server['HTTP_AUTHORIZATION'])||isset($server['REDIRECT_HTTP_AUTHORIZATION'])||isset($server['PHP_AUTH_USER'])||isset($server['PHP_AUTH_PW']))
        throw new CmsMobileHttpError(403,'authorization_not_allowed');
    $query=cms_mobile_query_string($target['query']);
    if(array_diff(array_keys($query),['lang','operation_version',...array_keys($spec['fields'])])||array_diff($spec['required'],array_keys($query)))
        throw new CmsMobileHttpError(400,'invalid_argument');
    if(isset($query['operation_version'])&&$query['operation_version']!=='1') throw new CmsMobileHttpError(409,'operation_version_unavailable');
    $lang=$query['lang']??null;
    if($lang!==null&&!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$lang)) throw new CmsMobileHttpError(400,'invalid_language');
    $input=[];
    foreach($spec['fields'] as $field=>$type) {
        if(!array_key_exists($field,$query)) continue;
        $value=$query[$field];
        if($type==='positive'||$type==='page_size') {
            $value=cms_mobile_positive($value);
            if($type==='page_size'&&$value>50) throw new CmsMobileHttpError(400,'invalid_page_size');
        } elseif($type==='query') {
            try {sps_search_terms($value);}catch(InvalidArgumentException $e){throw new CmsMobileHttpError(400,'invalid_argument');}
        } elseif($type==='kind') {
            if(!preg_match('/^[a-z][a-z0-9._-]{0,127}$/D',$value)) throw new CmsMobileHttpError(400,'invalid_argument');
        } elseif($type==='match') {
            if(!in_array($value,['all','any','phrase'],true)) throw new CmsMobileHttpError(400,'invalid_argument');
        } elseif($type==='sort') {
            if(!in_array($value,['relevance','newest','oldest','title'],true)) throw new CmsMobileHttpError(400,'invalid_argument');
        } else throw new LogicException('Unknown mobile field.');
        $input[$field]=$value;
    }
    if($name==='addresses') $input+=['number'=>1,'size'=>20];
    if($name==='search') $input+=['p'=>1,'size'=>12];
    return ['name'=>$name,'operation'=>$spec['operation'],'version'=>$spec['version'],'input'=>$input,'lang'=>$lang];
}
function cms_mobile_item_shape(string $name): array {
    return match($name) {
        'addresses'=>['url'=>'string','title'=>'string','modified'=>'integer','child'=>'boolean'],
        'search'=>['url'=>'string','title'=>'string','kind'=>'string','excerpt'=>'string','score'=>'integer','modified'=>'integer','pdf_text'=>'boolean'],
        default=>throw new LogicException('Unknown mobile projection.')
    };
}
function cms_mobile_result_shape(string $name): array {
    $calc=cms_mobile_calculation_routes()[$name]??null;
    if($calc!==null) return cms_calculation_api_definitions()[$calc['operation']]['result'];
    if($name==='device') return ['device_code'=>'string','user_code'=>'string','verification_uri'=>'string','expires_in'=>'positive','interval'=>'positive'];
    if($name==='token') return ['access_token'=>'string','refresh_token'=>'string','token_type'=>'string','scope'=>'string','expires_in'=>'positive','refresh_expires_in'=>'positive'];
    if($name==='revoke') return ['revoked'=>'boolean'];
    if($name==='session') return ['grant_id'=>'string','account_id'=>'positive','login'=>'string','client_id'=>'string','scope'=>'string','access_expires_at'=>'positive','refresh_expires_at'=>'positive'];
    if($name==='structures') return ['structures'=>['$list'=>['title'=>'string','url'=>'string','mask'=>'integer']],'language'=>'string'];
    if($name==='capabilities') return ['api_version'=>'integer','origin'=>'string','language'=>'string','authentication'=>'string','calculations_available'=>'boolean','max_page_size'=>'integer','operations'=>'array'];
    $shape=['items'=>['$list'=>cms_mobile_item_shape($name)],'number'=>'positive','pages'=>'positive','language'=>'string'];
    if($name==='search') $shape['total']='integer';
    return $shape;
}
function cms_mobile_contract(array $definitions,bool $nativeEnabled=false): array {
    // Refuse to expose a formerly public operation if its core contract
    // becomes private, gains a transport restriction or changes version.
    $out=[];
    foreach(cms_mobile_routes() as $name=>$spec) {
        if($name!=='capabilities') {
            $d=$definitions[$spec['operation']]??null;
            $expectedAccess=$name==='addresses'?'public':'viewer';
            if(!$d||$d['version']!==$spec['version']||$d['effect']!=='read'||$d['access']!==$expectedAccess||
                isset($d['transport'])||isset($d['module_owner'])||array_diff(array_keys($spec['fields']),array_keys($d['fields']))||
                array_diff($d['required'],array_keys($spec['fields']))) throw new LogicException('Mobile operation contract changed.');
            foreach($spec['fields'] as $field=>$type) {
                $allowed=match($type){'positive'=>['positive','integer'],'page_size'=>['positive','integer'],default=>['string']};
                if(!in_array($d['fields'][$field],$allowed,true)) throw new LogicException('Mobile operation field changed.');
            }
        }
        $out[]=['path'=>'/api/v1/'.$name,'methods'=>['GET','HEAD'],'operation'=>$spec['operation'],'version'=>$spec['version'],
            'auth'=>'anonymous','fields'=>(object)$spec['fields'],'required'=>$spec['required'],'result'=>cms_mobile_result_shape($name)];
    }
    if($nativeEnabled) foreach(cms_mobile_native_routes() as $name=>$spec) {
        if($name==='structures') {
            $d=$definitions[$spec['operation']]??null;
            $expected=cms_mobile_result_shape($name);unset($expected['language']);
            if(!$d||$d['version']!==1||$d['access']!=='account'||$d['effect']!=='read'||isset($d['transport'])||
                isset($d['module_owner'])||isset($d['block_owner'])||$d['fields']!==[]||$d['required']!==[]||$d['result']!==$expected||
                cms_native_operation_scope($spec['operation'])!==$spec['scope']) throw new LogicException('Native read contract changed.');
        }
        if(!empty($spec['calculation'])) {
            $d=$definitions[$spec['operation']]??null;$expected=cms_calculation_api_definitions()[$spec['operation']];
            if(!$d||$d!==$expected||$d['access']!=='account'||isset($d['module_owner'])||isset($d['block_owner'])||
                ($d['effect']==='write'?cms_native_write_scope($spec['operation']):cms_native_operation_scope($spec['operation']))!==$spec['scope'])
                throw new LogicException('Native calculation contract changed.');
        }
        $out[]=['path'=>'/api/v1/'.$name,'methods'=>$spec['methods'],'operation'=>$spec['operation'],'version'=>1,'auth'=>$spec['auth'],
            'fields'=>(object)$spec['fields'],'required'=>$spec['required'],'result'=>cms_mobile_result_shape($name)]
            +(isset($spec['scope'])?['scope'=>$spec['scope']]:[]);
    }
    return $out;
}
function cms_mobile_envelope(string $id,?array $request,?array $result,?string $error): array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new LogicException('Invalid request identity.');
    $out=['api_version'=>1,'request_id'=>$id,'ok'=>$error===null];
    if($error!==null) return $out+['error'=>['code'=>$error]];
    if($request===null||$result===null) throw new LogicException('Missing mobile result.');
    return $out+['operation'=>$request['operation'],'operation_version'=>$request['version'],'result'=>$result];
}
