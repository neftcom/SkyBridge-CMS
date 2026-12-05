<?php
// Exact and typed public document routes registered by deployment-owned packages.
// No user-controlled PHP path, regex, method, or header comes from JSON.
function cms_module_public_route_path(string $path): bool {
    return preg_match('~^/[a-z][a-z0-9-]*\.(?:xml|json)$~D',$path)===1;
}
// A closed grammar for document placement IDs, not arbitrary package regex.
function cms_module_public_route_template(string $path): bool {
    return cms_module_public_route_path($path)||in_array($path,['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json','/{key}.txt'],true);
}
function cms_module_public_route_match(string $path): ?array {
    if (cms_module_public_route_path($path)) return [$path,[]];
    if (preg_match('~^/([a-f0-9]{32})\.txt$~D',$path,$key)) return ['/{key}.txt',['key'=>$key[1]]];
    if (!preg_match('~^/feeds/block-([1-9][0-9]*)/(rss\\.xml|feed\\.json)$~D',$path,$m)) return null;
    $id=filter_var($m[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    return $id===false?null:['/feeds/block-{id}/'.$m[2],['id'=>$id]];
}
function cms_module_public_routes_validate($routes): array {
    if (!is_array($routes)||!array_is_list($routes)||!$routes) throw new InvalidArgumentException('Invalid module public routes.');
    $seen=[];
    foreach($routes as $path) {
        if (!is_string($path)||!cms_module_public_route_template($path)||isset($seen[$path]))
            throw new InvalidArgumentException('Invalid or duplicate document route.');
        if (file_exists(dirname(__DIR__,2).$path)||is_link(dirname(__DIR__,2).$path))
            throw new InvalidArgumentException('Module route shadows a deployed file.');
        $seen[$path]=true;
    }
    return $routes;
}
function cms_module_public_route_owners(array $packages): array {
    $owners=[];$conflicts=[];
    foreach($packages as $id=>$p) foreach($p['public_routes']??[] as $path) {
        if (isset($owners[$path])) {$conflicts[$owners[$path]]=true;$conflicts[$id]=true;}
        else $owners[$path]=$id;
    }
    return ['routes'=>array_diff($owners,array_keys($conflicts)),'conflicts'=>array_keys($conflicts)];
}
function cms_module_public_route_require_unique(array $packages): void {
    if (cms_module_public_route_owners($packages)['conflicts']) throw new DomainException('Conflicting public module route.');
}
// Resolve the same registered document owner for dispatch and discovery
// metadata (e.g. robots.txt). This never loads the provider's source.
function cms_module_public_route_owner(string $path): ?string {
    require_once __DIR__.'/module-catalog.php';
    $match=cms_module_public_route_match($path);
    if ($match===null) return null;
    $id=cms_module_public_route_owners(cms_module_discovery()['packages'])['routes'][$match[0]]??null;
    return $id!==null&&class_exists('Module')&&Module::enabled($id)?$id:null;
}
// Evaluate only the fixed provider, after live activation in the shared
// snapshot. The PDO guard prevents accidental writes; trusted PHP is not
// a sandbox. The core owns status, content type, caching and HEAD semantics.
function cms_module_public_route_response(string $path,array $query,string $method,?PDO $db=null,$sink=null): array {
    require_once __DIR__.'/module-catalog.php';
    $empty=static fn(int $status): array=>['status'=>$status,'body'=>''];
    $match=cms_module_public_route_match($path);
    if ($match===null) throw new InvalidArgumentException('Invalid document route.');
    [$template,$params]=$match;
    $id=cms_module_public_route_owner($path);
    if ($id===null) return $empty(404);
    if (!in_array($method,['GET','HEAD'],true)) return $empty(405);
    $file=cms_package_directory($id).'/routes.php';
    if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) return $empty(503);
    $previous=$db?(int)$db->query('PRAGMA query_only')->fetchColumn():null;
    if ($db) {
        if (!$db->inTransaction()) throw new LogicException('Route snapshot required.');
        $db->exec('PRAGMA query_only=ON');
    }
    $level=ob_get_level();ob_start();
    try {
        $routes=(static fn(string $file)=>require $file)($file);
        $declared=array_fill_keys(cms_module_package($id)['public_routes'],true);
        if (!is_array($routes)||array_diff_key($routes,$declared)||array_diff_key($declared,$routes))
            throw new RuntimeException('Incomplete module route provider.');
        foreach($routes as $handler) if (!$handler instanceof Closure) throw new RuntimeException('Invalid module route provider.');
        $response=$routes[$template]($query,$params,$db);
        if (ob_get_level()!==$level+1||ob_get_contents()!==''||!is_array($response)||count($response)!==2||
            !in_array($response['status']??null,[200,400,404],true)||
            (!is_string($response['body']??null)&&!is_iterable($response['body']??null))||
            ($response['status']!==200&&$response['body']!=='')||($db&&!$db->inTransaction()))
            throw new RuntimeException('Invalid module route response.');
        // Consume lazy providers before restoring query_only or committing.
        // On error the caller discards the entire staged document.
        $chunks=is_string($response['body'])?[$response['body']]:$response['body'];
        $body='';
        foreach($chunks as $chunk) {
            if (!is_string($chunk)||ob_get_level()!==$level+1||ob_get_contents()!==''||($db&&!$db->inTransaction()))
                throw new RuntimeException('Invalid module document chunk.');
            if ($sink!==null) cms_file_stream_write($sink,$chunk);
            elseif ($method==='GET') $body.=$chunk;
        }
        if (ob_get_level()!==$level+1||ob_get_contents()!==''||($db&&!$db->inTransaction()))
            throw new RuntimeException('Invalid module document completion.');
        return ['status'=>$response['status'],'body'=>$body];
    } catch(Throwable $e) {
        error_log('CMS: public module route unavailable: '.get_class($e));
        return $empty(503);
    } finally {
        while(ob_get_level()>$level) ob_end_clean();
        if ($db) $db->exec('PRAGMA query_only='.($previous===0?'OFF':'ON'));
    }
}
function cms_module_public_route_dispatch(string $path,array $query): bool {
    $match=cms_module_public_route_match($path);
    if ($match===null) return false;
    require_once __DIR__.'/db.php';
    require_once dirname(__DIR__).'/storage/file-transport.php';
    $method=$_SERVER['REQUEST_METHOD']??'GET';$buffer=null;
    try {
        $buffer=cms_file_stream_temp();
        $db=cms_db_exists()?cms_db():null;
        $read=static fn(?PDO $db)=>cms_module_public_route_response($path,$query,$method,$db,$buffer);
        $response=$db&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
        if ($response['status']===200) {
            $stat=fstat($buffer);if (!$stat) throw new RuntimeException('Document staging failed.');
            $mime=match(true) {
                str_ends_with($path,'/rss.xml')=>'application/rss+xml',
                str_ends_with($path,'/feed.json')=>'application/feed+json',
                str_ends_with($path,'.xml')=>'application/xml',
                $match[0]==='/{key}.txt'=>'text/plain',
                default=>'application/json'
            };
            cms_file_http_deliver($buffer,(int)$stat['size'],[
                'Content-Type'=>$mime.'; charset=UTF-8','X-Content-Type-Options'=>'nosniff',
                'Cache-Control'=>$match[1]?'private, no-store':'no-cache'
            ],$method);
            return true;
        }
    } catch(Throwable $e) {
        error_log('CMS: public module route failed: '.get_class($e));
        $response=['status'=>503,'body'=>''];
    } finally {if (is_resource($buffer)) fclose($buffer);}
    http_response_code($response['status']);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if ($response['status']===405) header('Allow: GET, HEAD');
    return true;
}
