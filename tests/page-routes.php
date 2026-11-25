<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/page-routes.php';
require dirname(__DIR__).'/modules/site-editor/article.php';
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
route_reject(fn()=>sps_page_list_plan($list,'company','new-company'));
foreach(['files','data','system','vid','news-rss.xml','foo.php','../bad','company'] as $bad)route_reject(fn()=>sps_page_list_plan($list,null,$bad));
route_check(sps_page_list_plan($list,'gamma',null)===['index','company','other'],'Deletion');
route_reject(fn()=>sps_page_list_plan($list,'company',null));
route_reject(fn()=>sps_page_list_plan($list,'index',null));
route_reject(fn()=>sps_page_list_plan($list,'other',null,'other'));
$origin='https://example.test';
foreach (['/alpha','/alpha?tab=a&amp;x=1#s','/alpha/item','https://example.test/alpha#s','/%61lpha'] as $url)
    route_check(str_contains(sps_page_relink_url($url,'alpha','beta',$origin),'/beta'),'Exact local link');
foreach (['/alphabet','https://else.test/alpha','//example.test/alpha','/files/alpha','alpha','https://example.test:443/alpha'] as $url)
    route_check(sps_page_relink_url($url,'alpha','beta',$origin)===$url,'Unrelated link unchanged');
$html='<p>alpha <a title="href= /alpha" href="/alpha?tab=a&amp;x=1#s">A</a><a href="/alphabet">B</a></p><!-- <a href="/alpha">C</a> -->';
$expected=str_replace('href="/alpha?tab','href="/beta?tab',$html);
route_check(sps_page_relink_html($html,'alpha','beta',$origin)===$expected,'Only href changed');
$route=sps_article_empty($html);$route['page_tabs']=[['id'=>'a','html'=>'<a href="/alpha">A</a>']];
$route['page_tabs_source_hash']=sps_article_hash($html);
$result=sps_article_decode(sps_page_relink_record(sps_article_bytes($route),'alpha','beta',$origin));
route_check($result['source_html']===$expected&&$result['page_tabs'][0]['html']==='<a href="/beta">A</a>','Article and tabs');
route_check($result['page_tabs_source_hash']===sps_article_hash($expected),'Source hash maintained');
$menu="page<||>alpha<||>A<||>\r\nhttp<||>/alpha?tab=a<||>B<||>\npage<||>alphabet<||>C";
route_check(sps_page_relink_menu($menu,'alpha','beta',$origin)==="page<||>beta<||>A<||>\r\nhttp<||>/beta?tab=a<||>B<||>\npage<||>alphabet<||>C",'Menu format preserved');
$root=sys_get_temp_dir().'/sps-page-read-'.bin2hex(random_bytes(8));
mkdir($root.'/data/pages',0700,true);$dir=$root.'/data/pages';
try {
    file_put_contents($dir.'/list.dat','["alpha","beta"]');
    file_put_contents($dir.'/cfg_alpha.dat',$row);file_put_contents($dir.'/page_alpha.dat','body');
    $routes=sps_page_route_list($root);
    define('DR',$root);
    require_once dirname(__DIR__).'/system/classes/Page.dat';
    $Config=(object)['indexPage'=>'alpha','header'=>'Test','slogan'=>''];
    $User=(object)['authorized'=>false,'preferences'=>0];
    $page=Page::find('alpha',$Config,$routes);
    route_check($page!==null&&$page->show==='1'&&$page->uid===$uid&&$page->isIndexPage(),'Page uses checked metadata');
    route_check(Page::find('beta',$Config,$routes)===null&&!Page::exists('beta'),'Missing page rejected by class');
    $meta=sps_page_read_metadata('alpha',$root,$routes);
    route_check($meta['public']&&$meta['uid']===$uid&&$meta['fields'][5]==='no/module','Legacy public metadata');
    route_check(sps_page_read_metadata('beta',$root,$routes)===null,'Missing page is not public');
    route_check(sps_page_read_metadata('../alpha',$root,$routes)===null,'Invalid address denied');
    file_put_contents($dir.'/cfg_alpha.dat',$row.'<||>hidden');
    route_check(sps_page_read_metadata('alpha',$root,$routes)['public']===false,'Visibility change immediately reflected');
    file_put_contents($dir.'/cfg_alpha.dat',str_replace('<||>1<||>no/module','<||>2<||>no/module',$row));
    route_check(sps_page_read_metadata('alpha',$root,$routes)['public']===false,'Restricted access');
    file_put_contents($dir.'/cfg_alpha.dat','broken');
    route_check(sps_page_read_metadata('alpha',$root,$routes)===null,'Truncated metadata');
    file_put_contents($dir.'/cfg_alpha.dat',$row.'<||><||>bad-uid');
    route_check(sps_page_read_metadata('alpha',$root,$routes)===null,'Invalid UID');
    file_put_contents($dir.'/cfg_alpha.dat',$row);
    unlink($dir.'/page_alpha.dat');symlink($dir.'/cfg_alpha.dat',$dir.'/page_alpha.dat');
    route_check(sps_page_read_metadata('alpha',$root,$routes)===null,'Symlink body denied');
    unlink($dir.'/page_alpha.dat');file_put_contents($dir.'/page_alpha.dat','body');
    mkdir($root.'/data/navigation');
    $menuPath=$root.'/data/navigation/links_gorizont.dat';
    file_put_contents($menuPath,"page<||>alpha<||>Alpha\npage<||>beta<||>Beta\nhttp<||>/beta?tab=x<||>Beta tab\nhttp<||>https://external.example/<||>External\n");
    $render=static function() use($page) {ob_start();$page->get_menu();return ob_get_clean();};
    try {
        $menuHtml=$render();
        route_check(str_contains($menuHtml,'aria-current="page"')&&str_contains($menuHtml,'External')&&!str_contains($menuHtml,'Beta'),'Missing local route not advertised');
        file_put_contents($dir.'/page_beta.dat','body');file_put_contents($dir.'/cfg_beta.dat',$row.'<||>hidden');
        route_check(Page::exists('beta')&&!Page::menuPageVisible('beta',$routes)&&!str_contains($render(),'Beta'),'Hidden local links omitted');
        file_put_contents($dir.'/cfg_beta.dat',str_replace('<||>1<||>no/module','<||>2<||>no/module',$row));
        route_check(!str_contains($render(),'Beta'),'Restricted page hidden for guest');
        $User=(object)['authorized'=>true,'preferences'=>1];
        route_check(str_contains($render(),'Beta tab')&&Page::menuPageVisible('beta',$routes),'Authorized user sees allowed links');
        $User=(object)['authorized'=>false,'preferences'=>0];
        file_put_contents($dir.'/cfg_beta.dat',$row);
        route_check(str_contains($render(),'Beta tab'),'Public change reflected in menu');
        file_put_contents($dir.'/cfg_beta.dat','broken');
        route_check(Page::find('beta')===null&&!str_contains($render(),'Beta'),'Corrupt indexed route omitted');
    } finally {unlink($menuPath);rmdir($root.'/data/navigation');}
    file_put_contents($dir.'/list.dat','["beta"]');
    route_check(sps_page_read_metadata('alpha',$root)===null,'Removed route immediately absent');
    file_put_contents($dir.'/list.dat','["alpha","alpha"]');
    route_reject(fn()=>sps_page_read_metadata('alpha',$root));
} finally {
    foreach(glob($dir.'/*')?:[] as $file) unlink($file);
    rmdir($dir);rmdir($root.'/data');rmdir($root);
}
echo "PASS: $count simplified page identity, link and metadata checks.\n";
