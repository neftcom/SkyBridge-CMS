<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/page-routes.php';
$count=0;
function route_check($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function route_reject(callable $fn) {try{$fn();}catch(RuntimeException|InvalidArgumentException $e){route_check(true,'Rejected');return;}throw new LogicException('Unexpected success');}
$state=['schema'=>'sps.page-routes','version'=>1,'pages'=>[]];$list=['index','company','alpha','other'];
$legacy=sps_page_route_resolve('alpha',null,$state,$list);
route_check($legacy['current']==='alpha' && sps_page_uid_valid($legacy['uid']),'Legacy identity');
$plan=sps_page_route_plan($state,$list,'alpha','beta');$state=$plan['state'];$list=$plan['list'];$uid=$plan['uid'];
route_check($uid===$legacy['uid'] && $list===['index','company','beta','other'],'Stable identity and order');
$plan=sps_page_route_plan($state,$list,'beta','gamma');$state=$plan['state'];$list=$plan['list'];
foreach(['alpha','beta','gamma'] as $name)route_check(sps_page_route_resolve($name,null,$state,$list)===['known'=>true,'uid'=>$uid,'current'=>'gamma'],'Flat alias');
route_reject(fn()=>sps_page_route_plan($state,$list,null,'alpha'));
route_reject(fn()=>sps_page_route_plan($state,$list,'other','beta'));
route_reject(fn()=>sps_page_route_plan($state,$list,'company','new-company'));
foreach(['files','data','system','vid','news-rss.xml','foo.php','../bad','company'] as $bad)route_reject(fn()=>sps_page_route_plan($state,$list,null,$bad));
$plan=sps_page_route_plan($state,$list,'gamma','alpha');$state=$plan['state'];$list=$plan['list'];
route_check(sps_page_route_resolve('gamma',null,$state,$list)['current']==='alpha','Rename back');
$plan=sps_page_route_plan($state,$list,'alpha',null);$state=$plan['state'];$list=$plan['list'];
route_check(sps_page_route_resolve('beta',null,$state,$list)['current']===null,'Tombstone');
route_reject(fn()=>sps_page_route_plan($state,$list,null,'alpha'));
route_check(!sps_page_route_resolve('unknown',null,$state,$list)['known'],'Unknown route');
route_check(sps_page_redirect_address('gamma','index','',['tab'=>'a','item-news'=>2],false)==='/gamma?tab=a&item-news=2','Query preserved');
route_check(sps_page_redirect_address('gamma','index','item-1',['q'=>"a\r\nb"],true)==='/gamma/item-1?q=a%0D%0Ab','Encoded query');
route_check(sps_page_redirect_address('gamma','index','%2e%2e',[],true)===null,'Traversal refused');
route_check(sps_page_redirect_address('gamma','index','item',[],false)===null,'No invented subroute');
route_check(sps_page_redirect_address('gamma','index','',['q'=>str_repeat('x',8193)],false)===null,'Query size');
echo "PASS: $count page route planning checks.\n";
