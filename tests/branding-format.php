<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/branding-format.php';
$n=0;
function branding_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function branding_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){branding_check(true,'rejected');return;}throw new LogicException('Invalid identity accepted');}
branding_check(cms_branding_path('','logo')==='','empty logo');
branding_check(cms_branding_path('/files/My logo.png','logo')==='/files/My%20logo.png','canonical local path');
branding_check(cms_branding_path('/files/icon.WEBP','icon')==='/files/icon.WEBP','icon format');
branding_check(cms_branding_path('/files/photo.jpg','logo')==='/files/photo.jpg','photo logo');
foreach(['https://example.test/a.png','//example.test/a.png','/data/a.png','/files/../a.png','/files/%2e%2e/a.png','/files/a%252f.png','/files/site%2fa.png','/files/site%5ca.png','/files/a.png?x=1','/files/a.png#x','/files/a.svg','/files/a.php','/files/a%00.png','/files/a%3f.png','/files/a%ZZ.png',[],null] as $path)
    branding_reject(fn()=>cms_branding_path($path,'logo'));
branding_reject(fn()=>cms_branding_path('/files/a.jpg','icon'));
branding_reject(fn()=>cms_branding_path('/files/a.png','unknown'));
branding_check(cms_branding_feed_id('')===null&&cms_branding_feed_id('42')===42&&cms_branding_feed_id(5)===5,'optional feed ID');
foreach([null,[],true,0,-1,'0','01',' 1','+1','1.0','1e2','9223372036854775808'] as $id)
    branding_reject(fn()=>cms_branding_feed_id($id));
$post=['complete'=>'1','logo_path'=>'','icon_path'=>'','rss_block_id'=>'','json_block_id'=>'','revision'=>'1'];
branding_check(cms_branding_input($post)===['logo_path'=>'','icon_path'=>'','revision'=>1,'rss_block_id'=>null,'json_block_id'=>null],'neutral defaults');
branding_reject(fn()=>cms_branding_input(array_replace($post,['logo_path'=>'/files/logo.png'])));
$chosen=array_replace($post,['logo_path'=>'/files/logo.png','icon_path'=>'/files/icon.webp','rss_block_id'=>'8','confirm_public'=>'1']);
branding_check(cms_branding_input($chosen)['rss_block_id']===8,'explicit publication');
foreach([['complete'=>0],['revision'=>'0'],['revision'=>true],['revision'=>[]],['revision'=>'01'],['json_block_id'=>'other']] as $bad)
    branding_reject(fn()=>cms_branding_input(array_replace($post,$bad)));
echo "PASS: $n branding format and confirmation checks.\n";
