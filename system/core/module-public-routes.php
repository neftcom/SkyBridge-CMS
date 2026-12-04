<?php
// Exact and typed public document routes registered by deployment-owned packages.
// No user-controlled PHP path, regex, method, or header comes from JSON.
function cms_module_public_route_path(string $path): bool {
    return preg_match('~^/[a-z][a-z0-9-]*\.(?:xml|json)$~D',$path)===1;
}
// A closed grammar for document placement IDs, not arbitrary package regex.
function cms_module_public_route_template(string $path): bool {
    return cms_module_public_route_path($path)||in_array($path,['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json'],true);
}
function cms_module_public_route_match(string $path): ?array {
    if (cms_module_public_route_path($path)) return [$path,[]];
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
// Evaluate only the fixed provider, after live activation in the shared
// snapshot. The PDO guard prevents accidental writes; trusted PHP is not
// a sandbox. The core owns status, content type, caching and HEAD semantics.
function cms_module_public_route_response(string $path,array $query,string $method,?PDO $db=null): array {
    require_once __DIR__.'/module-catalog.php';
    $empty=static fn(int $status): array=>['status'=>$status,'body'=>''];
    if (!cms_module_public_route_path($path)) throw new InvalidArgumentException('Invalid document route.');
    $id=cms_module_public_route_owners(cms_module_discovery()['packages'])['routes'][$path]??null;
    if ($id===null||!class_exists('Module')||!Module::enabled($id)) return $empty(404);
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
        $response=$routes[$path]($query);
        if (ob_get_level()!==$level+1||ob_get_contents()!==''||!is_array($response)||count($response)!==2||
            !in_array($response['status']??null,[200,400,404],true)||!is_string($response['body']??null)||
            ($response['status']!==200&&$response['body']!=='')||($db&&!$db->inTransaction()))
            throw new RuntimeException('Invalid module route response.');
        if ($method==='HEAD') $response['body']='';
        return $response;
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
    [$template,$params]=$match;
    if ($params) {
        require_once __DIR__.'/module-catalog.php';
        $id=cms_module_public_route_owners(cms_module_discovery()['packages'])['routes'][$template]??null;
        $format=$template==='/feeds/block-{id}/rss.xml'?'rss':'json';
        if ($id===null||!class_exists('Module')||!Module::enabled($id)||
            !in_array($format,cms_module_package($id)['feed_formats']??[],true)) {
            header('Cache-Control: no-store');http_response_code(404);return true;
        }
        require_once __DIR__.'/content-feeds.php';
        cms_content_feed_serve([$params['id'],$format]);return true;
    }
    require_once __DIR__.'/db.php';
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    try {
        $db=cms_db_exists()?cms_db():null;
        $read=static fn(?PDO $db)=>cms_module_public_route_response($path,$query,$method,$db);
        $response=$db&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
    } catch(Throwable $e) {
        error_log('CMS: public module route failed: '.get_class($e));
        $response=['status'=>503,'body'=>''];
    }
    http_response_code($response['status']);
    header('Cache-Control: '.($response['status']===200?'no-cache':'no-store'));
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: '.(str_ends_with($path,'.xml')?'application/xml':'application/json').'; charset=UTF-8');
    if ($response['status']===405) header('Allow: GET, HEAD');
    if ($method==='GET') echo $response['body'];
    return true;
}
