<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/page-document.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Document check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|JsonException $e){ck(true);return;}throw new LogicException('Invalid document accepted.');}
$encode=static fn(array $r): string=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
$doc=cms_page_document_new('<p>Исходный текст &amp; source</p>');
ck(cms_page_document_decode($encode($doc))===$doc);
ck(cms_page_authored_tabs($doc)===[]);
$tab=['uid'=>str_repeat('a',32),'id'=>'first','title'=>'Первая','html'=>'<p>Tab</p>','blocks'=>[],'appearance'=>'standard'];
$other=array_replace($tab,['uid'=>str_repeat('b',32),'id'=>'second','title'=>'Second','html'=>'<p>Other</p>']);
$doc['page_tabs']=[$tab,$other];$doc['summary']='Summary';
$doc['seo']=['phrase'=>'phrase','title'=>'SEO','description'=>'description'];
$doc['history_id']=str_repeat('c',32);$doc['history_version']='20261204-110000-123456-abcdef12';
$doc['page_tabs_source_hash']=str_repeat('d',64);
ck(cms_page_document_decode($encode($doc))===$doc);
ck(cms_page_authored_tabs($doc)===[]);
ck(cms_page_authored_tabs(array_replace($doc,['page_view'=>'tabs']))===[$tab,$other]);
ck(cms_page_document_changed_html($doc,null)===['source'=>$doc['source_html'],'tab:'.$tab['uid']=>$tab['html'],'tab:'.$other['uid']=>$other['html']]);
ck(cms_page_document_changed_html($doc,$doc)===[]);
$next=array_replace($doc,['page_tabs'=>[array_replace($other,['id'=>'renamed']),$tab],'summary'=>'New','page_view'=>'tabs']);
ck(cms_page_document_changed_html($next,$doc)===[]);
$next['page_tabs'][0]['html']='<p>New</p>';
ck(cms_page_document_changed_html($next,$doc)===['tab:'.$other['uid']=>'<p>New</p>']);
$next['source_html']='new source';
ck(cms_page_document_changed_html($next,$doc)===['source'=>'new source','tab:'.$other['uid']=>'<p>New</p>']);
foreach(['<p>old</p>','{}','[]','null','{"schema":"other"}','{"schema":"sps.article","version":1}'] as $bad)
    rejected(fn()=>cms_page_document_decode($bad));
foreach([
    ['schema'=>'other'],['version'=>2],['source_html'=>[]],['summary'=>"bad\0text"],['seo'=>[]],
    ['seo'=>['title'=>'x','phrase'=>'x']],['seo'=>['title'=>'x','phrase'=>'x','description'=>null]],
    ['composition_version'=>2],['page_view'=>'unknown'],['page_blocks'=>['fake']],
    ['page_tabs'=>null],['page_tabs'=>[$tab,$tab]],['page_tabs'=>[array_diff_key($tab,['uid'=>true])]],
    ['page_tabs'=>[array_replace($tab,['html'=>null])]],['page_tabs'=>[array_replace($tab,['appearance'=>'other'])]],
    ['page_tabs'=>[array_replace($tab,['blocks'=>['fake']])]],['page_tabs'=>[$tab+['extra'=>1]]],
    ['page_view'=>'tabs','page_tabs'=>[]],['page_tabs_source_hash'=>'bad'],['history_id'=>'bad'],
    ['history_version'=>'bad'],['unknown'=>[]],['layout'=>['wrong']]
] as $bad) rejected(fn()=>cms_page_document_decode($encode(array_replace($doc,$bad))));
foreach(['composition_version','page_view','page_blocks','seo','history_version'] as $key)
    rejected(fn()=>cms_page_document_decode($encode(array_diff_key($doc,[$key=>true]))));
foreach(['layout','page_blocks','page_tabs'] as $field)
    rejected(fn()=>cms_page_document_decode($encode(array_replace($doc,[$field=>(object)[]]))));
ck(cms_page_document_decode($encode($next))===$next);
// Counts depend on actual request/storage resources, not a 100-tab cap.
$many=$doc;$many['page_view']='tabs';$many['page_tabs']=[];
for($i=0;$i<125;$i++) $many['page_tabs'][]=array_replace($tab,['uid'=>str_pad(dechex($i+1),32,'0',STR_PAD_LEFT),'id'=>'tab-'.$i]);
ck(count(cms_page_authored_tabs(cms_page_document_decode($encode($many))))===125);
echo "PASS: $n current page document, inactive tabs, SEO, history and changed text checks.\n";
