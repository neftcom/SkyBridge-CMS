<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/request-core.php';
$count=0;
function request_check($actual,$expected): void {
    global $count;
    if ($actual!==$expected) throw new LogicException('Request mismatch: '.var_export($actual,true).' expected '.var_export($expected,true));
    ++$count;
}
$nav=['REQUEST_METHOD'=>'GET','HTTP_ACCEPT'=>'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
    'HTTP_SEC_FETCH_MODE'=>'navigate','HTTP_SEC_FETCH_DEST'=>'document'];
request_check(cms_request_html_navigation($nav),true);
request_check(cms_request_html_navigation(['REQUEST_METHOD'=>'HEAD','HTTP_ACCEPT'=>'text/html']),true);
request_check(cms_request_html_navigation(['REQUEST_METHOD'=>'GET','HTTP_ACCEPT'=>'TEXT/HTML; q=0.5']),true);
foreach ([['REQUEST_METHOD'=>'POST'],['REQUEST_METHOD'=>'PUT'],['REQUEST_METHOD'=>'DELETE'],
    ['HTTP_ACCEPT'=>'application/json'],['HTTP_ACCEPT'=>'*/*'],['HTTP_ACCEPT'=>'text/html;q=0'],
    ['HTTP_ACCEPT'=>'text/html;q=garbage'],['HTTP_ACCEPT'=>['text/html']],
    ['HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'],['HTTP_SEC_FETCH_DEST'=>'empty'],
    ['HTTP_SEC_FETCH_DEST'=>'image'],['HTTP_SEC_FETCH_DEST'=>'iframe'],['HTTP_SEC_FETCH_MODE'=>'cors']] as $override)
    request_check(cms_request_html_navigation(array_replace($nav,$override)),false);
foreach (['/restricted','/missing','/news/article','/news/','/a.b','/de/seite','/%6dissing'] as $path) {
    request_check(cms_request_public_page_path($path),true);
    request_check(cms_request_home_target($path,$nav),'/');
}
foreach (['/','/files/private.pdf','/feeds/rss','/sitemap.xml','/robots.txt','/data/layout.json','/system/global.dat',
    '/docs/manual','/downloads/old.zip','/vid/core.php','/modules/ai-chat','/templates/old.css','/missing.js','/img.png',
    '/install/','/update/','/update/manifest.json','/api/v1','/pages/refer.html','/search','/account.php','/login-'.str_repeat('a',32),
    '/.well-known/acme-challenge/token','//evil.test','/a/%2e%2e/b','/a?return=https://evil.test','/a/%2fetc'] as $path)
    request_check(cms_request_public_page_path($path),false);
foreach (['/','//evil.test','/a?next=https://evil.test','/a/%0d%0a','/a/..'] as $path)
    request_check(cms_request_home_target($path,$nav),null);
request_check(cms_request_home_target('/restricted',array_replace($nav,['HTTP_REFERER'=>'https://evil.test/','HTTP_HOST'=>'evil.test'])), '/');
request_check(cms_request_home_target('/restricted',array_replace($nav,['REQUEST_METHOD'=>'POST'])),null);
foreach (['bloks','core','editor','files','history','module','modules','notifications','pages','setting','update'] as $name) {
    $script='/vid/'.$name.'.php';
    request_check(cms_request_admin_screen($script,$script,[],false),true);
    request_check(cms_request_admin_screen($script,$script,['download'=>'x'],true),false);
    request_check(cms_request_admin_screen($script,'/elsewhere',[],true),false);
}
foreach (['in','out','newpassword','upload','editor-draft','editor-format','file-picker','media-preview','backup-download','setup'] as $name) {
    $script='/vid/'.$name.'.php';request_check(cms_request_admin_screen($script,$script,[],true),false);
}
foreach (['agent-status','locale_export','reference_picker','ajax'] as $key)
    request_check(cms_request_admin_screen('/vid/update.php','/vid/update.php',[$key=>'1'],true),false);
foreach (['/vid/','/vid/index.php'] as $path) {
    request_check(cms_request_admin_screen('/vid/index.php',$path,[],false),false);
    request_check(cms_request_admin_screen('/vid/index.php',$path,[],true),true);
}
$session=['account_id'=>7,'created'=>900,'last'=>980];
request_check(cms_request_admin_cookie_stale('abc','abc',$session,1000,20),false);
request_check(cms_request_admin_cookie_stale('abc','abc',$session,1001,20),true);
request_check(cms_request_admin_cookie_stale('abc','new',[],1000,20),true);
request_check(cms_request_admin_cookie_stale('abc','abc',[],1000,20),true);
request_check(cms_request_admin_cookie_stale(null,'abc',[],1000,20),false);
request_check(cms_request_admin_cookie_stale('abc','abc',['account_id'=>7,'created'=>1000-86400,'last'=>999],1000,86400),true);
echo "PASS: $count navigation fallback checks\n";
