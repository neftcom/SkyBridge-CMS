<?php
require_once dirname(__DIR__).'/request-core.php';
require_once __DIR__.'/search-text.php';

// Only reviewed wire operations. This is not a projection of every
// internal operation, a module export list or a client-selected dispatcher.
function cms_mobile_routes(): array {
    return [
        'capabilities'=>['operation'=>'capabilities','version'=>1,'fields'=>[],'required'=>[]],
        'addresses'=>['operation'=>'public_addresses.page','version'=>1,'fields'=>['number'=>'positive','size'=>'page_size'],'required'=>[]],
        'search'=>['operation'=>'search.query','version'=>1,'fields'=>['q'=>'query','kind'=>'kind','match'=>'match','sort'=>'sort','p'=>'positive','size'=>'page_size'],'required'=>['q']]
    ];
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
function cms_mobile_request(array $target,array $server): array {
    $method=$server['REQUEST_METHOD']??'';
    if(!in_array($method,['GET','HEAD'],true)) throw new CmsMobileHttpError(405,'method_not_allowed');
    $https=strcasecmp((string)($server['HTTPS']??''),'on')===0||(string)($server['SERVER_PORT']??'')==='443';
    if(!$https) throw new CmsMobileHttpError(403,'https_required');
    if(isset($server['HTTP_AUTHORIZATION'])||isset($server['REDIRECT_HTTP_AUTHORIZATION'])||isset($server['PHP_AUTH_USER'])||isset($server['PHP_AUTH_PW']))
        throw new CmsMobileHttpError(403,'native_auth_not_available');
    if(!preg_match('~^/api/v1/([a-z]+)$~D',$target['path'],$m)) throw new CmsMobileHttpError(404,'route_not_found');
    $name=$m[1];$spec=cms_mobile_routes()[$name]??throw new CmsMobileHttpError(404,'route_not_found');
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
    if($name==='capabilities') return ['api_version'=>'integer','origin'=>'string','language'=>'string','authentication'=>'string','calculations_available'=>'boolean','max_page_size'=>'integer','operations'=>'array'];
    $shape=['items'=>['$list'=>cms_mobile_item_shape($name)],'number'=>'positive','pages'=>'positive','language'=>'string'];
    if($name==='search') $shape['total']='integer';
    return $shape;
}
function cms_mobile_contract(array $definitions): array {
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
    return $out;
}
function cms_mobile_envelope(string $id,?array $request,?array $result,?string $error): array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new LogicException('Invalid request identity.');
    $out=['api_version'=>1,'request_id'=>$id,'ok'=>$error===null];
    if($error!==null) return $out+['error'=>['code'=>$error]];
    if($request===null||$result===null) throw new LogicException('Missing mobile result.');
    return $out+['operation'=>$request['operation'],'operation_version'=>$request['version'],'result'=>$result];
}
