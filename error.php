<?php
// The emergency renderer has no bootstrap, database, session or asset dependency.
require_once __DIR__.'/system/core/dictionary.php';
const CMS_ERROR_IDS=[538,539,540,541,542,543,544,545,546,547,440,548];
function cms_error_text(string $lang): array {
    $rows=cms_locale_rows(CMS_LOCALE_DIR,$lang);$out=[];
    foreach(CMS_ERROR_IDS as $id) {
        if (($rows[$id-1]??'')==='') throw new RuntimeException('Error translation unavailable.');
        $out[]=$rows[$id-1];
    }
    return $out;
}
const CMS_ERROR_STATUS=[400=>0,401=>1,403=>2,404=>3,405=>4,429=>5,500=>6,503=>7];
function cms_error_locale($explicit,$cookie,$preferred,$accept): string {
    foreach([$explicit,$cookie,$preferred] as $lang) if (is_string($lang)&&isset(cms_locale_names()[$lang])) return $lang;
    return cms_accept_language(cms_locale_names(),$accept)??'ru';
}
function cms_error_status($value): int {
    // REDIRECT_STATUS comes from the web server, never a request parameter.
    return is_string($value)&&preg_match('/^[45]\d\d$/D',$value)&&isset(CMS_ERROR_STATUS[(int)$value])?(int)$value:404;
}
function cms_error_html(int $code,string $lang,?string &$renderedLanguage=null): string {
    $renderedLanguage=null;
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    if (!isset(CMS_ERROR_STATUS[$code])) $code=404;
    if (!isset(cms_locale_names()[$lang])) $lang='ru';
    $t=null;
    foreach(cms_locale_fallback_chain($lang) as $candidate) {
        try {$t=cms_error_text($candidate);$lang=$candidate;break;} catch(Throwable) {}
    }
    if ($t===null) return '<!doctype html><meta charset="utf-8"><title>'.$code.'</title><h1>'.$code.'</h1>';
    $renderedLanguage=$lang;
    $title=$h($t[CMS_ERROR_STATUS[$code]]);
    $html='<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,follow"><title>'.$code.' · '.$title.'</title><style>body{font:1rem/1.5 system-ui,sans-serif;margin:clamp(1rem,6vw,4rem);max-width:48rem;color:#222}input,button{font:inherit;max-width:100%;box-sizing:border-box}label{display:block;margin-bottom:.5rem}a{color:#24569a}</style></head><body><main><h1>'.$code.' · '.$title.'</h1>';
    if ($code===404) $html.='<p>'.$h($t[11]).'</p><form role="search" action="/search" method="get"><label>'.$h($t[9]).' <input name="q" type="search" maxlength="120" required></label><input type="hidden" name="lang" value="'.$lang.'"><button>'.$h($t[10]).'</button></form>';
    return $html.'<p><a href="/?lang='.$lang.'">'.$h($t[8]).'</a></p></main></body></html>';
}
// A server-generated error can lose its query during the internal redirect.
// Consult only the request language; neither URI nor query controls the status.
function cms_error_request_language(array $query,array $server): mixed {
    if (array_key_exists('lang',$query)) return $query['lang'];
    if (!isset($server['REDIRECT_STATUS'])) return null;
    $uri=$server['REQUEST_URI']??null;
    $original=is_string($uri)?strstr($uri,'?'):false;
    foreach([$server['REDIRECT_QUERY_STRING']??null,$original===false?null:substr($original,1)] as $raw) {
        if (!is_string($raw)) continue;
        // Decode exact scalar lang parameters only; normal catalog validation
        // below rejects unknown or malformed values. Last scalar wins.
        if (preg_match_all('/(?:^|&)lang=([^&]*)/D',$raw,$m)) return urldecode(end($m[1]));
    }
    return null;
}
function cms_error_page(int $code): void {
    if (!isset(CMS_ERROR_STATUS[$code])) $code=404;
    $explicit=cms_error_request_language($_GET,$_SERVER);
    $lang=cms_error_locale($explicit,$_COOKIE['cms_lang']??null,$GLOBALS['cms_host']['locale']??null,$_SERVER['HTTP_ACCEPT_LANGUAGE']??null);
    $renderedLanguage=null;$html=cms_error_html($code,$lang,$renderedLanguage);
    http_response_code($code);
    if (!headers_sent()) {
        header_remove('X-Powered-By');
        header('Content-Type: text/html; charset=utf-8');
        if ($renderedLanguage!==null) header('Content-Language: '.$renderedLanguage); else header_remove('Content-Language');
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, follow');
        header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'');
        header('Vary: Accept-Language, Cookie',false);
    }
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo $html;
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) cms_error_page(cms_error_status($_SERVER['REDIRECT_STATUS']??null));
