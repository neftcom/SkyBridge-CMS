<?php
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';

// Stable identity and all previously occupied addresses, independent of the
// article history. A deleted page leaves a tombstone, not a reusable address.
function sps_page_slug_valid($id): bool {
    return is_string($id) && strlen($id)<=180 && preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;
}
function sps_page_uid_valid($id): bool {return is_string($id) && preg_match('/^[a-f0-9]{32}$/D',$id)===1;}
function sps_page_legacy_uid(string $id): string {return substr(hash('sha256',"sps.page.v1\0".$id),0,32);}
function sps_page_route_list(?string $site=null): array {
    $list=sps_storage_json_read(sps_data_path('pages/list.dat',$site));
    if (!array_is_list($list)) throw new RuntimeException('Поврежден список страниц.');
    $used=[];
    foreach ($list as $id) {
        if (!sps_page_slug_valid($id) || isset($used[$id])) throw new RuntimeException('Некорректный или повторный адрес страницы.');
        $used[$id]=true;
    }
    return $list;
}
function sps_page_route_state(?string $site=null): array {
    $path=sps_data_path('pages/routes.json',$site);
    if (!is_file($path)) return ['schema'=>'sps.page-routes','version'=>1,'pages'=>[]];
    if (filesize($path)>8000000) throw new RuntimeException('Реестр адресов слишком велик.');
    $state=sps_storage_json_read($path);
    if (($state['schema'] ?? '')!=='sps.page-routes' || ($state['version'] ?? null)!==1 || !is_array($state['pages'] ?? null))
        throw new RuntimeException('Поврежден реестр адресов.');
    $used=[];
    foreach ($state['pages'] as $uid=>$page) {
        if (!sps_page_uid_valid($uid) || !is_array($page) || !array_key_exists('current',$page)
            || !is_array($page['names'] ?? null) || !array_is_list($page['names']) || !$page['names']
            || ($page['current']!==null && (!sps_page_slug_valid($page['current']) || !in_array($page['current'],$page['names'],true))))
            throw new RuntimeException('Повреждена запись адреса страницы.');
        foreach ($page['names'] as $name) {
            if (!sps_page_slug_valid($name) || isset($used[$name])) throw new RuntimeException('Конфликт адресов страниц.');
            $used[$name]=true;
        }
    }
    return $state;
}
function sps_page_route_owner(array $state,string $slug): ?string {
    foreach ($state['pages'] as $uid=>$entry) if (in_array($slug,$entry['names'],true)) return $uid;
    return null;
}
function sps_page_route_resolve(string $slug,?string $site=null,?array $state=null,?array $list=null): array {
    $empty=['known'=>false,'uid'=>null,'current'=>null];
    if (!sps_page_slug_valid($slug)) return $empty;
    $state ??= sps_page_route_state($site);$list ??= sps_page_route_list($site);
    $uid=sps_page_route_owner($state,$slug);
    if ($uid!==null) {
        $current=$state['pages'][$uid]['current'];
        return ['known'=>true,'uid'=>$uid,'current'=>$current!==null && in_array($current,$list,true)?$current:null];
    }
    return in_array($slug,$list,true)?['known'=>true,'uid'=>sps_page_legacy_uid($slug),'current'=>$slug]:$empty;
}
function sps_page_protected_address(string $slug,string $index='index'): bool {
    return $slug===$index || in_array(strtolower($slug),[
        'index','company','services','experts','jobs','documents','scientific','news','contacts','events',
        'fz152','laboratory','expertise','publications','reviews'
    ],true);
}
function sps_page_reserved_address(string $slug,string $index='index'): bool {
    if (sps_page_protected_address($slug,$index)) return true;
    $slug=strtolower($slug);
    return in_array($slug,['files','data','system','vid','modules','templates','docs','tests','bin','pages','expert',
        'index.php','robots.txt','ads.txt','sitemap.xml','favicon.svg','sps-favicon-1.png'],true)
        || preg_match('/^(?:news|jobs|scientific|events)-(?:rss\.xml|feed\.json)$/D',$slug)===1
        || preg_match('/\.(?:php[0-9]?|phtml|phar|dat|ini|lock|html?|js|css|json|xml)$/D',$slug)===1;
}
function sps_page_route_plan(array $state,array $list,?string $previous,?string $target,string $index='index'): array {
    if ($previous===null && $target===null) throw new InvalidArgumentException('Нет адреса страницы.');
    if (($previous!==null && !sps_page_slug_valid($previous)) || ($target!==null && !sps_page_slug_valid($target)))
        throw new InvalidArgumentException('Некорректный адрес страницы.');
    if ($previous!==null) {
        $position=array_search($previous,$list,true);
        if ($position===false) throw new RuntimeException('Страница больше недоступна.');
        $uid=sps_page_route_owner($state,$previous) ?? sps_page_legacy_uid($previous);
        if (isset($state['pages'][$uid]) && $state['pages'][$uid]['current']!==$previous)
            throw new RuntimeException('Адрес страницы уже изменен.');
        $entry=$state['pages'][$uid] ?? ['current'=>$previous,'names'=>[$previous]];
    } else {
        $position=null;$uid=bin2hex(random_bytes(16));$entry=['current'=>null,'names'=>[]];
        if (isset($state['pages'][$uid])) throw new RuntimeException('Конфликт идентификатора страницы.');
    }
    if ($target!==null && $target!==$previous) {
        if (sps_page_reserved_address($target,$index) || ($previous!==null && sps_page_protected_address($previous,$index)))
            throw new RuntimeException('Системный адрес нельзя назначить или изменить.');
        $owner=sps_page_route_owner($state,$target);
        if (in_array($target,$list,true) || ($owner!==null && $owner!==$uid))
            throw new RuntimeException('Адрес уже используется или зарезервирован историей.');
        if (!in_array($target,$entry['names'],true)) $entry['names'][]=$target;
    }
    $entry['current']=$target;$state['pages'][$uid]=$entry;
    if ($target===null) {unset($list[$position]);$list=array_values($list);}
    elseif ($position===null) $list[]=$target;
    else $list[$position]=$target;
    return compact('state','list','uid');
}
function sps_page_route_bytes(array $state): string {
    $bytes=json_encode($state,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
    if (strlen($bytes)>8000000) throw new RuntimeException('Реестр адресов слишком велик.');
    return $bytes;
}
function sps_page_route_path(string $id,string $index): string {return '/'.($id===$index?'':rawurlencode($id));}
function sps_page_route_menu_url(string $url,string $index): string {
    $parts=parse_url($url);
    if ($parts===false || isset($parts['host']) || isset($parts['scheme']) || !str_starts_with($url,'/') || str_starts_with($url,'//')) return $url;
    $pieces=explode('/',ltrim($parts['path'] ?? '','/'),2);$slug=rawurldecode($pieces[0]);
    if (!sps_page_slug_valid($slug)) return $url;
    $route=sps_page_route_resolve($slug);
    if ($route['current']===null || $route['current']===$slug) return $url;
    return rtrim(sps_page_route_path($route['current'],$index),'/').(isset($pieces[1])?'/'.$pieces[1]:'')
        .(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
}
function sps_page_redirect_address(string $id,string $index,string $suffix,array $params,bool $hasModule): ?string {
    if (!sps_page_slug_valid($id)) return null;
    $segments=$suffix===''?[]:explode('/',$suffix);
    foreach ($segments as $segment) if (!sps_page_slug_valid(rawurldecode($segment))) return null;
    if ($segments && !$hasModule) return null;
    $target=sps_page_route_path($id,$index);
    if ($segments) $target=rtrim($target,'/').'/'.implode('/',array_map(static fn($v)=>rawurlencode(rawurldecode($v)),$segments));
    $query=http_build_query($params,'','&',PHP_QUERY_RFC3986);
    if (strlen($query)>8192) return null;
    return $target.($query!==''?'?'.$query:'');
}
function sps_page_route_dispatch(string $path): bool {
    global $Config,$User;
    $pieces=explode('/',ltrim($path,'/'),2);$slug=rawurldecode($pieces[0]);
    if (!sps_page_slug_valid($slug)) return false;
    $route=sps_page_route_resolve($slug);
    if (!$route['known'] || $route['current']===$slug) return false;
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    header('Cache-Control: private, no-store');
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return true;}
    $id=$route['current'];$target=null;
    if ($id!==null && Page::exists($id)) {
        $page=new Page($id,$Config);
        if ($page->visibleTo($User)) $target=sps_page_redirect_address($id,$Config->indexPage,$pieces[1] ?? '',$_GET,$page->module!=='no/module');
    }
    if ($target!==null) header('Location: '.$target,true,301);
    else {http_response_code(404);if ($method==='GET') readfile(DR.'/templates/404.html');}
    return true;
}
