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
