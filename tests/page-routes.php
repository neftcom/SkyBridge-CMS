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
route_check(sps_site_page_path('news','news')==='/' && sps_site_page_path('news','index')==='/news','Canonical homepage path');
foreach ([
    ['/news/','index','id-news=one&x=%2B','/news?id-news=one&x=%2B'],
    ['/news/','news','id-news=one','/?id-news=one'],
    ['/events/one/','index','','/events/one'],
    ['//news//','index','a=1&a=2','/news?a=1&a=2'],
    ['/news/','index',"bad\r\nX:1",'/news'],
    ["/\\outside.test/",'index','',null]
] as [$path,$index,$query,$target]) route_check(sps_page_slash_target($path,$index,$query)===$target,'Safe trailing slash target');
route_check(sps_publication_relink_url('/?id-news=old',['news'],'news','old','new',$origin,'news')==='/?id-news=new','Homepage publication rename');
route_check(sps_publication_relink_url('/?id-news=old',['news'],'news','old','new',$origin,'index')==='/?id-news=old','Unrelated homepage untouched');

foreach ([
    '/news?id-news=old'=>'/news?id-news=new',
    '/news?x=1&amp;id-news=old#anchor'=>'/news?x=1&amp;id-news=new#anchor',
    '/news?%69d-news=%6Fld&#38;x=1'=>'/news?%69d-news=new&#38;x=1',
    'https://sps-expert.com/news?id-news=old'=>'https://sps-expert.com/news?id-news=new',
    'https://example.test/news?id-news=old'=>'https://example.test/news?id-news=new',
    '/news?id-news=old&%69d-news=other'=>'/news?id-news=old&%69d-news=other',
    '/news?id-news=old&+id-news=other'=>'/news?id-news=old&+id-news=other',
    '/news?id-news=old&id-news%00=other'=>'/news?id-news=old&id-news%00=other',
    '/news?id-news=old&id-news%5B%5D=other'=>'/news?id-news=old&id-news%5B%5D=other',
    '/news?id-news=older'=>'/news?id-news=older',
    '/news?id-jobs=old'=>'/news?id-jobs=old',
    '/news/topics?id-news=old'=>'/news/topics?id-news=old',
    '/other?id-news=old'=>'/other?id-news=old',
    'https://else.test/news?id-news=old'=>'https://else.test/news?id-news=old',
    '//example.test/news?id-news=old'=>'//example.test/news?id-news=old'
] as $url=>$wanted) route_check(sps_publication_relink_url($url,['news'],'news','old','new',$origin)===$wanted,'Publication URL '.$url);
route_check(sps_publication_relink_url('/events/old#date',['events'],'events','old','new',$origin)==='/events/new#date','Event address');
route_check(sps_publication_relink_url('/events/older',['events'],'events','old','new',$origin)==='/events/older','Unrelated event');
$resolve=static fn($url)=>sps_publication_relink_url($url,['news'],'news','old','new',$origin);
$markup='<a href="/news?id-news=old" data-href="/news?id-news=old">Text</a><!-- <a href="/news?id-news=old">Comment</a> --><template><a href="/news?id-news=old">Template</a></template>';
route_check(sps_relink_html($markup,$resolve)===str_replace('<a href="/news?id-news=old" data-href','<a href="/news?id-news=new" data-href',$markup),'Only live anchor attribute changes');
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


// Cross-section link migration: exercise the actual checked indexes, locks
// and optimistic multi-file writer on a fresh disposable tree.
$n=0; function cross_check($ok,$label) {global $n;if(!$ok)throw new LogicException($label);++$n;}
function cross_reject($run,$label){try{$run();}catch(RuntimeException|InvalidArgumentException $e){cross_check(true,$label);return;}throw new LogicException('Not rejected: '.$label);}
function cross_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())cross_clean($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/navigation');mkdir(DR.'/data/modules');mkdir(DR.'/data/history');
putenv('SPS_SITE_URL=https://example.test');
$root=DR.'/data';$before='<p><a href="/alpha?tab=first&amp;x=1#s">Read</a> <a href="https://external.example/alpha">External</a></p><!-- <a href="/alpha">Comment</a> -->';
$after=str_replace('/alpha?tab=first','/beta?tab=second',$before);
$prefixes=['documents'=>'txt-','events'=>'content_','experts'=>'prev-','jobs'=>'txt-','newstape'=>'txt-','scientific'=>'txt-'];
$fixtures=[];$indexes=[];$locks=[];
try {
    foreach($prefixes as $module=>$prefix) {
        $dir=$root.'/modules/'.$module;mkdir($dir);$index=$dir.'/list.dat';
        $indexes[$index]=$module==='events'?"one\r\n":"one^Title\r\n";
        file_put_contents($index,$indexes[$index]);
        $file=$dir.'/'.$prefix.'one.dat';$fixtures[$file]=$before;file_put_contents($file,$before);
        file_put_contents($dir.'/'.$prefix.'orphan.dat',$before);
    }
    $page=$root.'/pages/page_other.dat';$article=sps_article_empty($before);
    $article['layout']=[['type'=>'heading','block'=>0,'label'=>'Heading']];
    $article['page_tabs']=[['id'=>'first','html'=>$before]];$article['page_tabs_source_hash']=sps_article_hash($before);
    $fixtures[$page]=sps_article_bytes($article);file_put_contents($page,$fixtures[$page]);
    $source=$root.'/pages/page_alpha.dat';file_put_contents($source,$before);
    $menu=$root.'/navigation/links_gorizont.dat';$fixtures[$menu]="page<||>alpha<||>A<||>\r\nhttp<||>/alpha?tab=first<||>Tab<||>\n";file_put_contents($menu,$fixtures[$menu]);
    $html=$root.'/navigation/html_test.dat';$fixtures[$html]=$before;file_put_contents($html,$before);
    $snapshot=$root.'/history/fixture.dat';file_put_contents($snapshot,$before);
    $pageLock=sps_storage_lock($root.'/pages/write.lock',true);
    try {
        [$files,$expected]=sps_page_relink_files(['alpha','other'],'alpha','beta',$locks,['first'=>'second']);
        cross_check(count($files)===count($fixtures),'all current editable bodies and navigation included');
        cross_check($expected===$fixtures || count(array_diff_assoc($expected,$fixtures))===0 && count($expected)===count($fixtures),'exact optimistic original bytes');
        foreach($fixtures as $path=>$original) {
            cross_check(file_get_contents($path)===$original,'plan is read-only');
            cross_check(isset($files[$path]),'planned: '.basename($path));
        }
        foreach($prefixes as $kind=>$prefix)cross_check($files[$root.'/modules/'.$kind.'/'.$prefix.'one.dat']===$after,'correct rewrite '.$kind);
        cross_check($files[$html]===$after,'navigation HTML');
        cross_check($files[$menu]==="page<||>beta<||>A<||>\r\nhttp<||>/beta?tab=second<||>Tab<||>\n",'menu format');
        $rewritten=sps_article_decode($files[$page]);
        cross_check($rewritten['source_html']===$after&&$rewritten['page_tabs'][0]['html']===$after,'JSON source and tab');
        cross_check($rewritten['layout']===$article['layout']&&str_starts_with(sps_article_html($rewritten),'<h3>Heading</h3>'),'layout preserved');
        cross_check($rewritten['page_tabs_source_hash']===sps_article_hash($after),'source hash');
        cross_check(count($locks)===7,'all seven section locks');
        foreach(array_keys($prefixes) as $kind){$f=fopen($root.'/modules/'.$kind.'/write.lock','c');cross_check(!flock($f,LOCK_EX|LOCK_NB),'held lock '.$kind);fclose($f);}
        $target=$root.'/modules/experts/prev-one.dat';file_put_contents($target,'parallel edit');
        cross_reject(fn()=>sps_storage_write_batch($files,$expected),'stale edit rejected');
        foreach($fixtures as $path=>$original)cross_check(file_get_contents($path)===($path===$target?'parallel edit':$original),'no partial write');
        file_put_contents($target,$before);sps_storage_write_batch($files,$expected);
        foreach($files as $path=>$bytes)cross_check(file_get_contents($path)===$bytes,'exact installed bytes');
        foreach($indexes as $path=>$bytes)cross_check(file_get_contents($path)===$bytes,'index unchanged');
        foreach($prefixes as $kind=>$prefix)cross_check(file_get_contents($root.'/modules/'.$kind.'/'.$prefix.'orphan.dat')===$before,'orphan untouched');
        cross_check(file_get_contents($source)===$before&&file_get_contents($snapshot)===$before,'source and historical snapshot untouched');
    } finally {foreach(array_reverse($locks) as $lock)fclose($lock);$locks=[];fclose($pageLock);}
    $index=$root.'/modules/documents/list.dat';$original=$indexes[$index];
    foreach(["one^Title\none^Duplicate\n","one^Title\n\n","../bad^Title\n"] as $bad){
        file_put_contents($index,$bad);$locks=[];
        try{cross_reject(function()use(&$locks){sps_page_relink_files(['alpha','other'],'alpha','beta',$locks);},'malformed index');}
        finally{foreach(array_reverse($locks) as $lock)fclose($lock);}
        cross_check(file_get_contents($index)===$bad,'bad source untouched');
    }
    file_put_contents($index,$original);
    $target=$root.'/modules/experts/prev-one.dat';unlink($target);symlink($source,$target);$locks=[];
    try{cross_reject(function()use(&$locks){sps_page_relink_files(['alpha','other'],'alpha','beta',$locks);},'linked body refused');}
    finally{foreach(array_reverse($locks) as $lock)fclose($lock);}
    cross_check(file_get_contents($source)===$before,'linked target unchanged');
    unlink($target);
    $locks=[];try{cross_reject(function()use(&$locks){sps_page_relink_files(['alpha','other'],'alpha','beta',$locks);},'missing body refused');}
    finally{foreach(array_reverse($locks) as $lock)fclose($lock);}
    $map=['first'=>'second'];$origin='https://example.test';
    foreach(['/alpha?%74ab=first'=>'/beta?%74ab=second','/alpha?x=1&amp;tab=first#anchor'=>'/beta?x=1&amp;tab=second#anchor','/alpha?tab=first&#38;x=1'=>'/beta?tab=second&#38;x=1','/alpha?tab=first&#x26;x=1#anchor'=>'/beta?tab=second&#x26;x=1#anchor','/alpha?tab=first&%74ab=other'=>'/alpha?tab=first&%74ab=other','/alpha?tab=first&tab%5B%5D=other'=>'/alpha?tab=first&tab%5B%5D=other','/alpha?tab=first&tab'=>'/alpha?tab=first&tab','/alpha?tab=first&tab=other'=>'/alpha?tab=first&tab=other','/alpha?TAB=first'=>'/beta?TAB=first','/alpha?other=first#tab=first'=>'/beta?other=first#tab=first','https://external.example/alpha?tab=first'=>'https://external.example/alpha?tab=first'] as $url=>$expected)cross_check(sps_page_relink_url($url,'alpha','beta',$origin,$map)===$expected,'URL '.$url);
    echo "PASS: $n cross-section relink, checked index, lock and optimistic batch checks.\n";
} finally {cross_clean(DR);}
