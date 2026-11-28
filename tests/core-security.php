<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/security.php';
$n=0;
function security_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Security check '.($n+1));++$n;}
$origin='https://example.test';
foreach ([
    ['HTTP_ORIGIN'=>'https://EXAMPLE.test:443'],
    ['HTTP_REFERER'=>'https://example.test/vid/core.php?view=a%20b'],
    ['HTTP_SEC_FETCH_SITE'=>'same-origin'],
    ['HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'same-origin']
] as $headers) security_check(cms_security_same_origin($headers,$origin));
foreach ([[],['HTTP_ORIGIN'=>'null'],['HTTP_ORIGIN'=>'https://child.example.test'],
    ['HTTP_ORIGIN'=>'https://example.test:444'],['HTTP_ORIGIN'=>'http://example.test'],
    ['HTTP_ORIGIN'=>'https://example.test/'],['HTTP_ORIGIN'=>'https://example.test@evil.test'],
    ['HTTP_ORIGIN'=>[]],['HTTP_REFERER'=>'https://evil.test/?https://example.test'],
    ['HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'same-site'],
    ['HTTP_ORIGIN'=>$origin,'HTTP_SEC_FETCH_SITE'=>'cross-site'],
    ['HTTP_ORIGIN'=>'https://evil.test','HTTP_SEC_FETCH_SITE'=>'same-origin'],
    ['HTTP_REFERER'=>'https://evil.test','HTTP_SEC_FETCH_SITE'=>'same-origin'],
    ['HTTP_SEC_FETCH_SITE'=>'none']
] as $headers) security_check(!cms_security_same_origin($headers,$origin));
security_check(cms_security_origin('https://[0:0:0:0:0:0:0:1]:443')==='https://[::1]');
foreach (['https://bad..test','https://%65xample.test','https://-bad.test','https://example.test:0','https://example.test:65536','https://user@example.test','file:///tmp/x'] as $bad)
    security_check(cms_security_origin($bad)===null);
security_check(cms_security_admin_cookie(true)==='__Host-cms_admin');
security_check(cms_security_admin_cookie(false)!==cms_security_admin_cookie(true));
security_check(cms_security_login_cookie(true)==='__Host-cms_admin_login');
$t=str_repeat('a',64);
security_check(cms_security_token_match($t,$t));
foreach ([null,[],str_repeat('b',64),substr($t,1)] as $bad) security_check(!cms_security_token_match($t,$bad));
security_check(!cms_security_token_match('bad','bad'));
$now=100000;$s=['created'=>$now-100,'last'=>$now-30];
security_check(cms_security_session_time($s,$now,60));
security_check(!cms_security_session_time($s,$now,29));
security_check(!cms_security_session_time(['last'=>$now],$now,60));
security_check(!cms_security_session_time(['created'=>$now-86400,'last'=>$now],$now,86400));
security_check(!cms_security_session_time(['created'=>$now+1,'last'=>$now],$now,60));
security_check(!cms_security_session_time(['created'=>$now,'last'=>$now+1],$now,60));
security_check(!cms_security_session_time(['created'=>(string)$now,'last'=>$now],$now,60));
foreach (['/','/files/a%20b.pdf','/files/%D0%B0.pdf','/vid/core.php','/x/a..b'] as $path) security_check(cms_security_request_path($path));
foreach (['/%2fetc','/a/%5Cz','/a/..','/a/%2E%2e/b','/a/./b','/a/%00','/a/%0a','/a/%7f','/a/%ff','/a/%','/a//b','/a/%252f','/a/%252e%252e/b','/a/%255c','/a/%2500','/a/%25252e%25252e/b'] as $path) security_check(!cms_security_request_path($path));
echo "PASS: $n core security checks.\n";
