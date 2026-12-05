<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/page-write.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Page writer check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true);return;}throw new RuntimeException('Invalid page write accepted.');}
$uid=str_repeat('a',32);
$input=['slug'=>'article','name'=>'Title','title'=>'Title','access'=>1,'published'=>1,'sitemap'=>1,'modified'=>0,'body_json'=>'{}'];
$create=cms_page_write_plan($uid,0,$input);
ck(str_starts_with($create['sql'],'INSERT INTO core_pages(')&&end($create['args'])===$uid);
ck(count($create['args'])===13&&str_contains($create['sql'],'max(position)'));
$update=cms_page_write_plan($uid,2,['body_json'=>'{"source_html":"Text"}','modified'=>10]);
ck($update['sql']==='UPDATE core_pages SET modified=?,revision=revision+1 WHERE uid=? AND revision=? AND document_subject=uid');
ck($update['args']===[10,$uid,2]&&$update['document']===['subject'=>$uid,'body'=>'{"source_html":"Text"}','create'=>false]);
$route=cms_page_write_plan($uid,3,['published'=>0,'slug'=>'new-page']);
ck($route['sql']==='UPDATE core_pages SET slug=?,published=?,revision=revision+1 WHERE uid=? AND revision=?');
ck($route['args']===['new-page',0,$uid,3]);
foreach([
    [],['uid'=>$uid],['revision'=>4],['position'=>1],['slug'=>'../test'],['slug'=>'a//b'],['slug'=>str_repeat('a',181)],
    ['access'=>3],['access'=>'1'],['published'=>true],['sitemap'=>-1],['modified'=>-1],['body_json'=>'{'],['name'=>null],['title'=>"a\0b"]
] as $bad) reject(fn()=>cms_page_write_plan($uid,2,$bad));
reject(fn()=>cms_page_write_plan('wrong',1,['published'=>1]));
reject(fn()=>cms_page_write_plan($uid,-1,['published'=>1]));
reject(fn()=>cms_page_write_plan($uid,0,['slug'=>'incomplete']));
// Actual PDO/SQLite scenarios are exercised by page-write-native.php.
echo "PASS: $n page write plan checks.\n";
