<?php
require_once __DIR__.'/core/security.php';
/** Shared, side-effect-free request parsing; legacy module values remain compatible. */
function sps_request_target($target): ?array {
    if (!is_string($target) || !str_starts_with($target,'/') || str_starts_with($target,'//')
        || preg_match('~[\x00-\x20\x7f\\\\#]~',$target)) return null;
    $parts=explode('?',$target,2);
    if (!cms_security_request_path($parts[0])) return null;
    return ['path'=>$parts[0],'query'=>$parts[1]??''];
}

// REQUEST_URI is the historic HTML-escaped constant used by installed modules.
// Keep its values, including the uriRule=2 behavior, until all consumers migrate.
function sps_request_page_parts(string $legacyUri,$rule,string $index): ?array {
    if ($rule==1) $legacyUri=explode('?',$legacyUri,2)[0];
    elseif ($rule!=2) return null;
    $parts=explode('/',$legacyUri);
    if (count($parts)<2 || $parts[0]!=='') return null;
    if ($parts[1]==='') $parts[1]=$index;
    return ['parts'=>$parts,'module'=>'/'.implode('/',array_slice($parts,2)),
        'trailing'=>$parts[array_key_last($parts)]===''];
}

// Public routing policy is independent of page rendering and installed extensions.
function cms_request_page_status(array $route,string $path,string $home,$slashRule): int {
    if (!empty($route['trailing'])) {
        if ($slashRule==1) return 301;
        if ($slashRule==2) return 404;
    }
    // Query parameters must not turn a noncanonical homepage alias into a page.
    return $path==='/'.$home?404:200;
}
function cms_request_page_allowed(array $route,string $path,string $module,bool $visible,bool $sectionAllowed,bool $hostBound): bool {
    return $visible&&$sectionAllowed&&(!$hostBound||$path==='/')&&
        ($module!=='no/module'||!isset($route['parts'][2]));
}

// A home redirect is a presentation decision, never an authorization decision.
// Fetch/XHR, downloads, HEAD probes without HTML negotiation and unsafe methods
// retain the original HTTP response. Prefer Fetch Metadata when supplied.
function cms_request_html_navigation(array $server): bool {
    if (!in_array($server['REQUEST_METHOD']??'GET',['GET','HEAD'],true)||isset($server['HTTP_X_REQUESTED_WITH'])) return false;
    if (isset($server['HTTP_SEC_FETCH_MODE'])&&$server['HTTP_SEC_FETCH_MODE']!=='navigate') return false;
    if (isset($server['HTTP_SEC_FETCH_DEST'])&&$server['HTTP_SEC_FETCH_DEST']!=='document') return false;
    $accept=$server['HTTP_ACCEPT']??'';
    if (!is_string($accept)) return false;
    foreach (explode(',',$accept) as $range) {
        $parts=array_map('trim',explode(';',$range));
        if (!in_array(strtolower(array_shift($parts)),['text/html','application/xhtml+xml'],true)) continue;
        $quality=1.0;
        foreach ($parts as $parameter) {
            if (preg_match('/^q\s*=/i',$parameter)) {
                if (!preg_match('/^q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/iD',$parameter,$m)) {$quality=0;break;}
                $quality=(float)$m[1];
            }
        }
        if ($quality>0) return true;
    }
    return false;
}
function cms_request_public_page_path(string $path): bool {
    $target=sps_request_target($path);
    if ($target===null||$target['path']!==$path||$path==='/') return false;
    $decoded=rawurldecode($path);
    $first=strtolower(explode('/',substr($decoded,1),2)[0]);
    // These are protocol, storage or system routes, not CMS documents.
    if ($first===''||str_starts_with($first,'.')||in_array($first,['files','data','system','install','update','vid','modules','templates','docs','downloads','tests','bin','vendor','pages','search','feeds','api','version'],true)) return false;
    if (preg_match('/^login-[a-f0-9]{32}$/D',$first)) return false;
    return !preg_match('~(?:^|/)[^/]*\.(?:php[0-9]*|phtml|phar|dat|ini|lock|sql|sqlite3|html?|js|mjs|css|json|xml|txt|svg|png|jpe?g|gif|webp|ico|pdf|zip|gz|tgz|woff2?|ttf|map|mp[34])(?:/|$)~i',$decoded);
}
function cms_request_admin_cookie_stale($cookie,string $sessionId,array $session,int $now,int $idle): bool {
    return is_string($cookie)&&$cookie!==''&&($sessionId!==$cookie||$session===[]||
        (isset($session['account_id'])&&!cms_security_session_time($session,$now,$idle)));
}
function cms_request_admin_screen(string $script,string $path,array $query,bool $expired): bool {
    // Exports, AJAX and dedicated login/recovery/action endpoints stay outside
    // this list. Do not redirect from a fresh visit to the admin login entry.
    if (array_intersect_key($query,array_flip(['agent-status','locale_export','reference_picker','download','ajax']))) return false;
    if ($script==='/vid/index.php') return $expired&&in_array($path,['/vid/','/vid/index.php'],true);
    return $path===$script&&in_array($script,['/vid/bloks.php','/vid/core.php','/vid/editor.php','/vid/files.php','/vid/history.php','/vid/module.php','/vid/modules.php','/vid/notifications.php','/vid/pages.php','/vid/setting.php','/vid/update.php'],true);
}
function cms_request_home_target(string $path,array $server): ?string {
    $target=sps_request_target($path);
    if ($target===null||$target['path']!==$path||$path==='/'||!cms_request_html_navigation($server)) return null;
    return '/'; // No Referer, Host, return URL or query from the rejected page.
}
function cms_request_redirect_home(string $path,array $server): bool {
    $target=cms_request_home_target($path,$server);
    if ($target===null||headers_sent()) return false;
    header('Cache-Control: private, no-store');
    header('Vary: Accept, Sec-Fetch-Mode, Sec-Fetch-Dest, X-Requested-With',false);
    header('Referrer-Policy: no-referrer');
    header('Location: '.$target,true,302);
    return true;
}
