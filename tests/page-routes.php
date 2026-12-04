<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/page-routes.php';
require dirname(__DIR__).'/system/core/site-editor/article.php';
$count=0;
function route_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function route_reject(callable $fn) {try{$fn();}catch(RuntimeException|InvalidArgumentException $e){route_check(true,'Rejected');return;}throw new LogicException('Unexpected success');}
$row='A<||>A<||><||><||>1<||>no/module<||>0<||>def/template<||>1';
$uid=sps_page_uid('alpha',$row);
route_check(strlen($uid)===32,'Legacy identity');
route_check(sps_page_uid('beta',sps_page_with_uid($row,$uid))===$uid,'Identity survives rename');
route_check(explode('<||>',sps_page_with_uid($row.'<||>hidden',$uid))[9]==='hidden','Visibility preserved');
$list=['index','company','alpha','other'];
$list=sps_page_list_plan($list,'alpha','beta');
route_check($list===['index','company','beta','other'],'Order preserved');
$list=sps_page_list_plan($list,'beta','gamma');
route_check(!in_array('alpha',$list,true)&&!in_array('beta',$list,true),'No old address registry');
$route=sps_page_list_plan($list,null,'alpha');
route_check(in_array('alpha',$route,true),'Old name can be used again');
route_reject(fn()=>sps_page_list_plan($list,'other','gamma'));
route_check(sps_page_list_plan($list,'company','new-company')===['index','new-company','gamma','other'],'Ordinary page rename');
foreach(['files','data','system','vid','news-rss.xml','foo.php','../bad','company'] as $bad)route_reject(fn()=>sps_page_list_plan($list,null,$bad));
route_check(sps_page_list_plan($list,'gamma',null)===['index','company','other'],'Deletion');
route_check(sps_page_list_plan($list,'company',null)===['index','gamma','other'],'Ordinary page deletion');
route_reject(fn()=>sps_page_list_plan($list,'index',null));
route_reject(fn()=>sps_page_list_plan($list,'other',null,'other'));
$origin='https://example.test';
route_check(sps_site_page_path('news','news')==='/' && sps_site_page_path('news','index')==='/news','Canonical homepage path');
foreach ([
    ['/news/','index','id-news=one&x=%2B','/news?id-news=one&x=%2B'],
    ['/news/','news','id-news=one','/?id-news=one'],
    ['/events/one/','index','','/events/one'],
    ['//news//','index','a=1&a=2','/news?a=1&a=2'],
    ['/news/','index',"bad\r\nX:1",'/news'],
    ["/\\outside.test/",'index','',null]
] as [$path,$index,$query,$target]) route_check(sps_page_slash_target($path,$index,$query)===$target,'Safe trailing slash target');
foreach (['/alpha','/alpha?tab=a&amp;x=1#s','/alpha/item','https://example.test/alpha#s','/%61lpha'] as $url)
    route_check(str_contains(sps_page_relink_url($url,'alpha','beta',$origin),'/beta'),'Exact local link');
foreach (['/alphabet','https://else.test/alpha','//example.test/alpha','/files/alpha','alpha','https://example.test:443/alpha'] as $url)
    route_check(sps_page_relink_url($url,'alpha','beta',$origin)===$url,'Unrelated link unchanged');
$html='<p>alpha <a title="href= /alpha" href="/alpha?tab=a&amp;x=1#s">A</a><a href="/alphabet">B</a></p><!-- <a href="/alpha">C</a> -->';
$expected=str_replace('href="/alpha?tab','href="/beta?tab',$html);
route_check(sps_page_relink_html($html,'alpha','beta',$origin)===$expected,'Only href changed');
$route=sps_article_empty($html);$route['page_tabs']=[['uid'=>str_repeat('a',32),'id'=>'a','title'=>'Tab','html'=>'<a href="/alpha">A</a>','blocks'=>[],'appearance'=>'standard']];
$route['page_tabs_source_hash']=sps_article_hash($html);
$result=sps_article_decode(sps_page_relink_record(sps_article_bytes($route),'alpha','beta',$origin));
route_check($result['source_html']===$expected&&$result['page_tabs'][0]['html']==='<a href="/beta">A</a>','Article and tabs');
route_check($result['page_tabs_source_hash']===sps_article_hash($expected),'Source hash maintained');
$menu="page<||>alpha<||>A<||>\r\nhttp<||>/alpha?tab=a<||>B<||>\npage<||>alphabet<||>C";
route_check(sps_page_relink_menu($menu,'alpha','beta',$origin)==="page<||>beta<||>A<||>\r\nhttp<||>/beta?tab=a<||>B<||>\npage<||>alphabet<||>C",'Menu format preserved');
echo "PASS: $count stable page identity and link rewrite checks.\n";
