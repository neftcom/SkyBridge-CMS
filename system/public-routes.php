<?php
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage/file-transport.php';
require_once __DIR__.'/site-profile.php';
require_once __DIR__.'/core/webmcp/public-search.php';

// Exact static aliases, separate from the CMS and its sessions.
function sps_public_asset_aliases(): array {
    $aliases=[
        cms_webmcp_public_search_asset()=>'system/core/webmcp/public-search.js',
    ];
    foreach (['arrow.svg','blok.svg','bpage.svg','delete.svg','dir.svg','done.svg','exit.svg','file.svg',
        'img.svg','indexmodule.svg','link.svg','module.svg','page.svg','panel.css',
        'style.min.css','user.svg','menu/bloks.svg','menu/extension.svg','menu/files.svg',
        'menu/home.svg','menu/pages.svg','menu/public.svg','menu/setting.svg','menu/users.svg','menu/web.svg'] as $asset) {
        $aliases['/vid/include/'.$asset]='templates/admin/assets/'.$asset;
    }
    return $aliases;
}
function sps_public_legacy_route(string $root,string $path): bool {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $allowed=in_array($method,['GET','HEAD'],true);
    $decoded=rawurldecode($path);
    if ($path==='/pages/refer.html') {
        if (!$allowed) {header('Allow: GET, HEAD');http_response_code(405);return true;}
        header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
        if ($method==='GET') require $root.'/templates/refer.php';
        return true;
    }
    $aliases=sps_public_asset_aliases();
    $file=null;
    if (isset($aliases[$path])) $file=$root.'/'.$aliases[$path];
    else if ($decoded==='/pages' || str_starts_with($decoded,'/pages/') || preg_match('~^/vid/include/.*\\.(?:css|js|svg|png|ico)$~iD',$decoded)) {
        http_response_code(404);return true;
    } else return false;
    if (!$allowed) {header('Allow: GET, HEAD');http_response_code(405);return true;}
    $types=['html'=>'text/html; charset=utf-8','svg'=>'image/svg+xml',
        'css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8'];
    $type=$types[strtolower(pathinfo($file,PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    if (!cms_file_http_serve_regular($file,['Content-Type'=>$type,'X-Content-Type-Options'=>'nosniff',
        'Cache-Control'=>'public, max-age=3600'],$method)) http_response_code(404);
    return true;
}
