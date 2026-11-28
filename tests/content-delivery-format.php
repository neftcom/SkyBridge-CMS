<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/system/core/content-delivery-format.php';
$n=0;
function delivery_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Delivery format failed');++$n;}
function delivery_reject(callable $run): void {global $n;try {$run();} catch (InvalidArgumentException $e) {++$n;return;}throw new LogicException('Invalid delivery accepted');}
foreach(['pages','block-1','block-987654'] as $s) delivery_check(cms_delivery_source_id($s)===$s);
foreach(['','newstape','block-0','block-01','block--1','block-1/','block-9223372036854775808',[],null,1,"pages\n"] as $s)
    delivery_reject(fn()=>cms_delivery_source_id($s));
$u='https://example.test/?lang=en';
delivery_check(cms_delivery_text("  Title\n here  ","  A\t short  text ",$u)==="Title here\n\nA short text\n\n".$u);
delivery_check(cms_delivery_text('Title','',$u)==="Title\n\n".$u);
delivery_check(cms_delivery_text(str_repeat('я',241),str_repeat('😀',601),$u)===str_repeat('я',240)."\n\n".str_repeat('😀',600)."\n\n".$u);
foreach(['','http://example.test/','javascript:alert(1)',"https://example.test/\nother"] as $url)
    delivery_reject(fn()=>cms_delivery_text('Title','',$url));
delivery_reject(fn()=>cms_delivery_text("\xff",'',$u));
delivery_reject(fn()=>cms_delivery_text('Title',"\xff",$u));
echo "PASS $n delivery format checks\n";
