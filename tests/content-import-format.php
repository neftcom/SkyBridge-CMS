<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-import.php';
$n=0;
function import_format_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Import format mismatch');++$n;}
function import_format_reject(callable $fn): void {global $n;try {$fn();}catch(InvalidArgumentException $e){++$n;return;}throw new LogicException('Invalid import accepted');}
import_format_check(cms_content_import_hash(str_repeat('a',64))===str_repeat('a',64));
foreach(['',str_repeat('a',63),str_repeat('A',64),str_repeat('g',64),str_repeat('a',64)."\n",null,[],123] as $v) import_format_reject(fn()=>cms_content_import_hash($v));
import_format_check(cms_content_import_body(['<script>alert(1)</script> & "text"'])==='<p>&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;text&quot;</p>');
import_format_check(cms_content_import_body(['',' First ','  ','第二'])==="<p>First</p>\n<p>第二</p>");
import_format_check(cms_content_import_body([])==='');
foreach([null,'x',['a'=>'x'],[[]],["\x00"],["\xff"],[123],[str_repeat('&',800001)], [str_repeat('a',2000000),str_repeat('b',2000000)]] as $v) import_format_reject(fn()=>cms_content_import_body($v));
echo "PASS $n isolated import format checks\n";
