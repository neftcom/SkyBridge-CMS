<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/error.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
foreach(CMS_LOCALE_IDS as $lang) {
    $text=cms_error_text($lang);
    ck(count($text)===12&&!in_array('', $text,true),'complete dictionary '.$lang);
    foreach(CMS_ERROR_STATUS as $code=>$key) {
        $html=cms_error_html($code,$lang);
        ck(str_contains($html,'<html lang="'.$lang.'">')&&str_contains($html,'<title>'.$code.' · '.htmlspecialchars($text[$key],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</title>'),'localized title and status');
        ck(str_contains($html,'href="/?lang='.$lang.'"')&&str_contains($html,'noindex,follow'),'language retained, no index');
        ck(!str_contains($html,'<script')&&!str_contains($html,'<link')&&!str_contains($html,'<img'),'no external dependency');
        ck(str_contains($html,'action="/search"')===($code===404),'search only on 404');
        if ($code===404) ck(str_contains($html,'name="lang" value="'.$lang.'"')&&str_contains($html,'maxlength="120"'),'localized search contract');
    }
}
foreach([
 ['de','fr','it','en','de'],[null,'be','ru','en','be'],[null,null,'it','fr','it'],
 [null,null,null,'es-MX,fr-FR;q=0.8,de;q=0.9','de'],[null,null,null,'EN-US,en;q=0.9','en'],
 [[],null,null,'it;q=0,be;q=0.5','be'],['bad',[],null,'fr;q=1.1,de;q=0.6','de'],
 [null,null,null,'en;q=0,ru;q=0.1','ru'],[null,null,null,'xx, *;q=0.5','ru'],
 ['"><script>alert(1)</script>',null,null,null,'ru'],[null,null,null,'fr;q=0.5,it;q=0.5','fr']
] as [$explicit,$cookie,$preferred,$accept,$expected]) ck(cms_error_locale($explicit,$cookie,$preferred,$accept)===$expected,'language precedence');
ck(cms_accept_language(['zh-hant'=>true,'zh'=>true,'en'=>true],'zh-Hant-TW,en;q=0.8')==='zh-hant','regional language range');
ck(cms_accept_language(['fil'=>true,'en'=>true],'fil-PH,en;q=0.8')==='fil','three-letter language range');
ck(cms_accept_language(['en'=>true],'en;q=0')===null,'zero quality ignored');
foreach([
    [['en'=>true,'de'=>true],'en-US,en;q=0,de;q=0.8','de'],
    [['en'=>true,'de'=>true],'EN;q=0,de;q=0.8,EN-us','de'],
    [['en'=>true,'de'=>true],'en-US,en;q=0',''],
    [['en-us'=>true,'en'=>true,'de'=>true],'en;q=0,en-US,de;q=0.8','en-us'],
    [['en-us'=>true,'de'=>true],'en-US-x,en;q=0,de;q=0.8','de'],
    [['en-us'=>true,'en'=>true,'de'=>true],'en-US;q=0,en;q=0.9,de;q=0.8','en'],
    [['en'=>true,'de'=>true],'en,en;q=0,de;q=0.8','de'],
    [['en'=>true,'de'=>true],'en;q=0,en,de;q=0.8','de'],
    [['zh'=>true,'zh-hant'=>true,'de'=>true],'zh-Hant-TW,zh-hant;q=0,zh;q=0,de;q=0.8','de'],
    [['zh'=>true,'zh-hant'=>true],'zh-Hant-TW,zh-hant;q=0','zh'],
    [['en'=>true,'de'=>true],'en-US,de;q=0.8','en'],
    [['en'=>true,'de'=>true],'en;q=0.8,de;q=0.8','en']
] as [$langs,$header,$expected]) ck(cms_accept_language($langs,$header)===($expected===''?null:$expected),'language exclusion '.$header);
foreach([
    [['lang'=>'de'],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/data/x?lang=fr'],'de'],
    [[],['REDIRECT_STATUS'=>'404','REDIRECT_QUERY_STRING'=>'lang=it','REQUEST_URI'=>'/x?lang=fr'],'it'],
    [[],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/data/x?lang=de&token=private'],'de'],
    [[],['REDIRECT_STATUS'=>'404','REDIRECT_QUERY_STRING'=>'','REQUEST_URI'=>'/x?lang=%66r'],'fr'],
    [[],['REDIRECT_STATUS'=>'404','REDIRECT_QUERY_STRING'=>'q=a','REQUEST_URI'=>'/x?lang=it'],'it'],
    [[],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/data/x?lang=de&lang=be'],'be'],
    [[],['REQUEST_URI'=>'/error.php?lang=de'],null],
    [['lang'=>[]],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/x?lang=de'],[]],
    [[],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/data/x?q=lang=de'],null]
] as [$query,$server,$expected]) ck(cms_error_request_language($query,$server)===$expected,'original request language extraction');
ck(cms_error_locale(cms_error_request_language([],['REDIRECT_STATUS'=>'403','REQUEST_URI'=>'/x?lang=%3Cscript%3E']),null,null,'fr')==='fr','invalid original query cannot select a catalog');
foreach(array_keys(CMS_ERROR_STATUS) as $code) ck(cms_error_status((string)$code)===$code,'server error code');
foreach([null,200,'200','301','418','500x',' 500',[], '500;header'] as $bad) ck(cms_error_status($bad)===404,'invalid redirect status');
$html=cms_error_html(999,'"><script>');ck(str_contains($html,'<html lang="ru">')&&str_contains($html,'<title>404 ·')&&!str_contains($html,'<script>'),'unrecognized code/language safe');
$_SERVER['REQUEST_METHOD']='HEAD';ob_start();cms_error_page(503);ck(ob_get_clean()===''&&http_response_code()===503,'HEAD has status without body');
$_SERVER['REQUEST_METHOD']='GET';$_GET=['lang'=>'de'];ob_start();cms_error_page(500);$html=ob_get_clean();ck(http_response_code()===500&&str_contains($html,'Serverfehler'),'application error retains requested status');
$root=dirname(__DIR__);foreach([401,403,404,500] as $code) ck(!file_exists($root.'/templates/'.$code.'.html'),'static error file removed');
foreach(array_keys(CMS_ERROR_STATUS) as $code) ck(str_contains(file_get_contents($root.'/.htaccess'),'ErrorDocument '.$code.' /error.php'),'Apache route');
ck(!function_exists('cms_db')&&!function_exists('cms_locale')&&session_status()===PHP_SESSION_NONE,'no bootstrap or session dependency');
echo "PASS: $n independent multilingual error page checks.\n";
