<?php
// The emergency renderer has no bootstrap, database, session or asset dependency.
const CMS_ERROR_TEXT=[
    'ru'=>['Некорректный запрос','Требуется вход','Доступ запрещен','Страница не найдена','Метод не поддерживается','Слишком много запросов','Ошибка сервера','Сервис временно недоступен','На главную страницу','Поиск по сайту','Найти','Адрес мог измениться или материал больше не опубликован.'],
    'en'=>['Bad request','Authentication required','Access denied','Page not found','Method not allowed','Too many requests','Server error','Service temporarily unavailable','Home','Search the site','Search','The address may have changed or the material is no longer published.'],
    'de'=>['Ungültige Anfrage','Anmeldung erforderlich','Zugriff verweigert','Seite nicht gefunden','Methode nicht erlaubt','Zu viele Anfragen','Serverfehler','Dienst vorübergehend nicht verfügbar','Startseite','Website durchsuchen','Suchen','Die Adresse hat sich möglicherweise geändert oder der Inhalt ist nicht mehr veröffentlicht.'],
    'fr'=>['Requête incorrecte','Authentification requise','Accès refusé','Page introuvable','Méthode non autorisée','Trop de requêtes','Erreur du serveur','Service temporairement indisponible','Accueil','Rechercher sur le site','Rechercher','L’adresse a pu changer ou le contenu n’est plus publié.'],
    'it'=>['Richiesta non valida','Autenticazione richiesta','Accesso negato','Pagina non trovata','Metodo non consentito','Troppe richieste','Errore del server','Servizio temporaneamente non disponibile','Pagina iniziale','Cerca nel sito','Cerca','L’indirizzo potrebbe essere cambiato o il contenuto non è più pubblicato.'],
    'be'=>['Некарэктны запыт','Патрабуецца ўваход','Доступ забаронены','Старонка не знойдзена','Метад не падтрымліваецца','Занадта шмат запытаў','Памылка сервера','Сэрвіс часова недаступны','На галоўную старонку','Пошук па сайце','Знайсці','Адрас мог змяніцца або матэрыял больш не апублікаваны.']
];
const CMS_ERROR_STATUS=[400=>0,401=>1,403=>2,404=>3,405=>4,429=>5,500=>6,503=>7];
function cms_error_locale($explicit,$cookie,$preferred,$accept): string {
    foreach([$explicit,$cookie,$preferred] as $lang) if (is_string($lang)&&isset(CMS_ERROR_TEXT[$lang])) return $lang;
    $best='ru';$weight=0.0;
    if (is_string($accept)) foreach(explode(',',$accept) as $part) {
        if (!preg_match('/^\s*([a-z]{2})(?:-[a-z0-9]{2,8})*(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/iD',$part,$m)) continue;
        $lang=strtolower($m[1]);$q=isset($m[2])?(float)$m[2]:1.0;
        if (isset(CMS_ERROR_TEXT[$lang])&&$q>$weight) {$best=$lang;$weight=$q;}
    }
    return $best;
}
function cms_error_status($value): int {
    // REDIRECT_STATUS comes from the web server, never a request parameter.
    return is_string($value)&&preg_match('/^[45]\d\d$/D',$value)&&isset(CMS_ERROR_STATUS[(int)$value])?(int)$value:404;
}
function cms_error_html(int $code,string $lang): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    if (!isset(CMS_ERROR_STATUS[$code])) $code=404;
    if (!isset(CMS_ERROR_TEXT[$lang])) $lang='ru';
    $t=CMS_ERROR_TEXT[$lang];$title=$h($t[CMS_ERROR_STATUS[$code]]);
    $html='<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,follow"><title>'.$code.' · '.$title.'</title><style>body{font:1rem/1.5 system-ui,sans-serif;margin:clamp(1rem,6vw,4rem);max-width:48rem;color:#222}input,button{font:inherit;max-width:100%;box-sizing:border-box}label{display:block;margin-bottom:.5rem}a{color:#24569a}</style></head><body><main><h1>'.$code.' · '.$title.'</h1>';
    if ($code===404) $html.='<p>'.$h($t[11]).'</p><form role="search" action="/search" method="get"><label>'.$h($t[9]).' <input name="q" type="search" maxlength="120" required></label><input type="hidden" name="lang" value="'.$lang.'"><button>'.$h($t[10]).'</button></form>';
    return $html.'<p><a href="/?lang='.$lang.'">'.$h($t[8]).'</a></p></main></body></html>';
}
function cms_error_page(int $code): void {
    if (!isset(CMS_ERROR_STATUS[$code])) $code=404;
    $explicit=$_GET['lang']??null;
    // Apache may retain the original query only in REDIRECT_QUERY_STRING.
    if ($explicit===null&&isset($_SERVER['REDIRECT_STATUS'])&&is_string($_SERVER['REDIRECT_QUERY_STRING']??null)
        &&preg_match('/(?:^|&)lang=([a-z]{2})(?:&|$)/D',$_SERVER['REDIRECT_QUERY_STRING'],$m)) $explicit=$m[1];
    $lang=cms_error_locale($explicit,$_COOKIE['cms_lang']??null,$GLOBALS['cms_host']['locale']??null,$_SERVER['HTTP_ACCEPT_LANGUAGE']??null);
    http_response_code($code);
    if (!headers_sent()) {
        header_remove('X-Powered-By');
        header('Content-Type: text/html; charset=utf-8');header('Content-Language: '.$lang);
        header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, follow');
        header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'');
        header('Vary: Accept-Language, Cookie',false);
    }
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo cms_error_html($code,$lang);
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) cms_error_page(cms_error_status($_SERVER['REDIRECT_STATUS']??null));
