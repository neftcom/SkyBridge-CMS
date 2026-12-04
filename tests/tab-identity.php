<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/page-composition.php';
require dirname(__DIR__).'/system/page-routes.php';
$count=0;
function tab_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function tab_reject(callable $fn) {try{$fn();}catch(RuntimeException|InvalidArgumentException $e){tab_check(true,'Rejected invalid change');return;}throw new LogicException('Invalid tab accepted');}
$base=[['uid'=>str_repeat('a',32),'id'=>'first','title'=>'First','html'=>'<p>A</p>','blocks'=>[],'appearance'=>'standard'],
       ['uid'=>str_repeat('b',32),'id'=>'second','title'=>'Second','html'=>'<p>B</p>','blocks'=>[],'appearance'=>'standard']];
$old=sps_page_tabs_identify('sample',$base);
tab_check($old===$base,'Explicit identities preserved');
tab_reject(fn()=>sps_page_tabs_identify('sample',[['id'=>'missing']]));
tab_check($old[0]['uid']!==$old[1]['uid'],'Distinct identifiers');
$new=sps_page_tabs_assign('sample',[['id'=>'new-second'],['id'=>'first']],$old,[$old[1]['uid'],$old[0]['uid']]);
tab_check($new[0]['uid']===$old[1]['uid'],'Reorder and rename');
$blocks=sps_page_blocks_from_form(['tab_blocks'=>['[]','[]'],'tab_appearance'=>['standard','standard']],$new);
tab_check($blocks[0]['blocks']===[] && $blocks[1]['appearance']==='standard','Current generic composition follows identity');
tab_check(sps_page_tab_renames($old,$new)===['second'=>'new-second'],'Exact rename map');
tab_reject(fn()=>sps_page_tabs_assign('sample',[['id'=>'first']],$old,null));
tab_reject(fn()=>sps_page_blocks_from_form([],$new));
$fresh=sps_page_tabs_assign('sample',[['id'=>'third']],$old,['']);
tab_check(sps_page_tab_uid_valid($fresh[0]['uid'])&&!in_array($fresh[0]['uid'],array_column($old,'uid'),true),'New tab identity');
tab_reject(fn()=>sps_page_tabs_assign('sample',[['id'=>'a'],['id'=>'b']],$old,[$old[0]['uid'],$old[0]['uid']]));
tab_reject(fn()=>sps_page_tabs_assign('sample',[['id'=>'a']],$old,[str_repeat('f',32)]));
tab_reject(fn()=>sps_page_tabs_assign('sample',[['id'=>'a']],$old,[]));
$core=sps_page_tabs_identify('company',[['uid'=>str_repeat('c',32),'id'=>'services']]);
tab_check(sps_page_tabs_assign('company',[['id'=>'changed']],$core,[$core[0]['uid']])[0]['uid']===$core[0]['uid'],'Ordinary tab rename preserves identity');
tab_reject(fn()=>sps_page_blocks_validate(['people']));
tab_reject(fn()=>sps_page_tab_appearance('people-first'));
$origin='https://example.test';$map=['first'=>'second','second'=>'first'];
foreach (['/sample?tab=first'=>'/sample?tab=second','/sample?x=1&amp;tab=second#anchor'=>'/sample?x=1&amp;tab=first#anchor',
          'https://example.test/sample?tab=first&x=2'=>'https://example.test/sample?tab=second&x=2',
          '/sample?tab=first&tab=second'=>'/sample?tab=first&tab=second',
          '/sample?x=1&#38;tab=second#anchor'=>'/sample?x=1&#38;tab=first#anchor',
          '/sample?TAB=first'=>'/sample?TAB=first',
          '/sample?tab=other'=>'/sample?tab=other','/other?tab=first'=>'/other?tab=first',
          'https://other.test/sample?tab=first'=>'https://other.test/sample?tab=first'] as $from=>$to)
    tab_check(sps_page_relink_url($from,'sample','sample',$origin,$map)===$to,'Exact query link');
tab_check(sps_page_relink_url('/sample?tab=first','sample','renamed',$origin,$map)==='/renamed?tab=second','Page and tab rename together');
tab_check(sps_page_relink_html('<a href="/sample?tab=first">A</a>','sample','sample',$origin,$map)==='<a href="/sample?tab=second">A</a>','HTML href rewrite');
echo "PASS: $count tab identity, fixed routes, blocks, and direct link checks.\n";
