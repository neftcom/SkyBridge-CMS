<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/page-composition.php';
$n=0;
function composition_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function composition_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException $e){composition_check(true,'invalid composition rejected');return;}throw new LogicException('Invalid composition accepted');}
$record=['composition_version'=>1,'page_view'=>'tabs','page_blocks'=>[],'source_html'=>'<p>Original</p>','page_tabs'=>[
    ['uid'=>str_repeat('a',32),'id'=>'first','title'=>'First','html'=>'<p>First</p>','blocks'=>[],'appearance'=>'standard'],
    ['uid'=>str_repeat('b',32),'id'=>'second','title'=>'Second','html'=>'<p>Second</p>','blocks'=>[],'appearance'=>'standard']
]];
$tabs=cms_page_authored_tabs($record);
composition_check($tabs===$record['page_tabs'],'explicit authored tabs');
composition_check(cms_page_authored_tabs(array_replace($record,['page_view'=>'simple']))===[],'simple page hides tabs');
$next=sps_page_tabs_assign('any-page',[
    ['id'=>'second-new','title'=>'Second','html'=>'<p>Second</p>'],
    ['id'=>'first','title'=>'First','html'=>'<p>First</p>'],
    ['id'=>'new','title'=>'New','html'=>'']
],$tabs,[str_repeat('b',32),str_repeat('a',32),'']);
composition_check($next[0]['uid']===$tabs[1]['uid']&&$next[1]['uid']===$tabs[0]['uid'],'move and rename keep identity');
composition_check(sps_page_tab_uid_valid($next[2]['uid']),'fresh UID');
composition_check(sps_page_tab_renames($tabs,$next)===['second'=>'second-new'],'exact rename mapping');
$next=sps_page_blocks_from_form(['tab_blocks'=>['[]','[]','[]'],'tab_appearance'=>['standard','standard','standard']],$next,$tabs);
$updated=array_replace($record,['page_tabs'=>$next]);
composition_check(cms_page_authored_tabs($updated)===$next,'current composition');
foreach(['people','unknown-document-layout','pub-news','../../config'] as $name)composition_reject(fn()=>sps_page_blocks_validate([$name]));
composition_reject(fn()=>sps_page_tabs_assign('x',$tabs,$tabs,[str_repeat('b',32),str_repeat('b',32)]));
composition_reject(fn()=>sps_page_tabs_assign('x',$tabs,$tabs,[str_repeat('c',32),'']));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['page_tabs'=>[$tabs[0],$tabs[0]]])));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['page_tabs'=>[]])));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['composition_version'=>99])));
composition_check($record['source_html']==='<p>Original</p>','source independent of tabs');
echo "PASS: $n neutral page composition and identity checks.\n";
