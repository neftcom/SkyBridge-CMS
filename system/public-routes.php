<?php
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/site-profile.php';

// Exact static aliases, separate from the CMS and its sessions.
function sps_public_asset_aliases(): array {
    $aliases=[
        '/favicon.svg'=>'templates/sps-expert/assets/images/favicon.svg',
        '/sps-favicon-1.png'=>'templates/sps-expert/assets/images/sps-favicon-1.png',
        '/pages/401.html'=>'templates/401.html','/pages/403.html'=>'templates/403.html',
        '/pages/404.html'=>'templates/404.html','/pages/500.html'=>'templates/500.html',
        '/pages/refer.html'=>'templates/refer.html'
    ];
    foreach (['arrow.svg','blok.svg','bpage.svg','delete.svg','dir.png','dir.svg','done.svg','exit.svg','favicon.ico','file.svg',
        'img.svg','indexmodule.svg','link.svg','module.svg','noimgtemplate.png','page.svg','panel.css',
        'style.min.css','user.svg','menu/bloks.svg','menu/extension.svg','menu/files.svg',
        'menu/home.svg','menu/pages.svg','menu/public.svg','menu/setting.svg','menu/users.svg','menu/web.svg'] as $asset) {
        $aliases['/vid/include/'.$asset]='templates/admin/assets/'.$asset;
    }
    // Share identical legacy publication images without changing saved URLs.
    $aliases['/modules/jobs/default.jpg']='modules/newstape/default.jpg';
    $aliases['/modules/scientific/default.jpg']='templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp';
    foreach (['jobs','scientific'] as $module)
        $aliases['/modules/'.$module.'/youtube.png']='modules/newstape/youtube.png';
    // WOFF retains all six existing faces. Old font URLs still resolve to a
    // real font with the correct MIME type, not a renamed TTF or EOT payload.
    foreach (['Black','Bold','ExtraBold','Medium','Regular','SemiBold'] as $weight) {
        $font='font/Gilroy-'.$weight;$target='templates/sps-expert/assets/'.$font.'.woff';
        foreach (['eot','ttf'] as $extension) {
            $aliases['/templates/sps-expert/assets/'.$font.'.'.$extension]=$target;
            $aliases['/modules/sps-expert/'.$font.'.'.$extension]=$target;
        }
        $aliases['/modules/sps-expert/'.$font.'.woff']=$target;
    }
    // Two old forms used the same script and the same contact service.
    foreach (['/modules/sps-expert.home/main.js','/modules/sps-expert.contacts/main.js',
              '/templates/sps-expert/legacy-contacts/main.js'] as $url)
        $aliases[$url]='templates/sps-expert/legacy-home/main.js';
    $aliases['/modules/newstape/photo.js']='modules/site-editor/photo.js';
    return $aliases;
}
function sps_public_legacy_route(string $root,string $path): bool {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $allowed=in_array($method,['GET','HEAD'],true);
    $decoded=rawurldecode($path);
    if ($decoded==='/expert' || str_starts_with($decoded,'/expert/')) {
        if (!$allowed) {header('Allow: GET, HEAD');http_response_code(405);return true;}
        require_once $root.'/modules/experts/legacy-routes.php';
        try {$target=sps_expert_legacy_target($root,$path);}catch(Throwable $e){$target=null;}
        if ($target!==null) header('Location: '.$target,true,301);
        else {http_response_code(404);header('Content-Type: text/html; charset=utf-8');if ($method==='GET') readfile($root.'/templates/404.html');}
        return true;
    }
    $aliases=sps_public_asset_aliases();
    $file=null;$verification=false;
    if (sps_site_is_generic($root) && in_array($path,['/favicon.svg','/sps-favicon-1.png','/googleb144fea6f243ba4f.html','/yandex_54633c2abb85851b.html'],true)) {
        http_response_code(404);return true;
    }
    if (isset($aliases[$path])) $file=$root.'/'.$aliases[$path];
    elseif (in_array($path,['/googleb144fea6f243ba4f.html','/yandex_54633c2abb85851b.html'],true)) {
        $verification=true;
        try {$file=sps_data_path('config/site-files/'.basename($path),$root);}catch(Throwable $e){http_response_code(404);return true;}
    } elseif ($decoded==='/pages' || str_starts_with($decoded,'/pages/') || preg_match('~^/vid/include/.*\.(?:css|js|svg|png|ico)$~iD',$decoded)) {
        http_response_code(404);return true;
    } else return false;
    if (!$allowed) {header('Allow: GET, HEAD');http_response_code(405);return true;}
    if (!is_file($file) || is_link($file) || realpath($file)!==$file) {http_response_code(404);return true;}
    $types=['html'=>'text/html; charset=utf-8','svg'=>'image/svg+xml','png'=>'image/png',
        'ico'=>'image/x-icon','jpg'=>'image/jpeg','webp'=>'image/webp','woff'=>'font/woff',
        'css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8'];
    $type=$types[strtolower(pathinfo($file,PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: '.$type);header('X-Content-Type-Options: nosniff');
    if ($verification) {
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: no-cache');
    } else header('Cache-Control: public, max-age=3600');
    header('Content-Length: '.filesize($file));
    if ($method==='GET') readfile($file);
    return true;
}
