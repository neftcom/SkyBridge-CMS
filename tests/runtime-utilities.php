<?php
if (PHP_SAPI!=='cli') exit;
$pure=in_array('--pure',$argv,true);
require dirname(__DIR__).($pure?'/system/core/runtime-utilities.php':'/system/function.dat');
$n=0;
function utility_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
utility_check(!function_exists('cipherPass'),'historical hash helper absent');
utility_check(random(0)===''&&preg_match('/^[A-Za-z0-9]{64}$/D',random(64))===1,'random alphabet and length');
utility_check(sbstrm('абвгд',1,2)==='бв...','Unicode slice');
utility_check(sbstrm('абвгд',3,2)==='гд','tail not truncated');
utility_check(specfilter("a\rb\nc\0d\ve")==='abcde','single line');
utility_check(convert_size(0)==='0 b'&&convert_size(1024)==='1 Kb'&&convert_size(1536)==='1.5 Kb','binary display');
utility_check(numDec(11,['a','b','c'])==='c'&&numDec(21,['a','b','c'])==='a'&&numDec(24,['a','b','c'])==='b','plural rules');
utility_check(human_time(0)==='0 секунд'&&human_time(3600)==='1 час','duration');
utility_check(Rdate('F Y',strtotime('2026-01-01 UTC'))==='Января 2026','single date rendering');
utility_check(dirname7('/a/b/c',2)==='/a','native dirname');
utility_check(!addmail("a@example.test\r\nBcc: b@example.test",'Subject','Body'),'header injection rejected without transport');
if (!$pure) {
    utility_check(!filefputs(__FILE__,'x','w+'),'code write refused');
    utility_check(!delldir(dirname(__DIR__)),'repository removal refused');
}
echo "PASS: $n shared runtime utility checks.\n";
