<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/request-core.php';
$count=0;
function request_check($actual,$expected): void {
    global $count;
    if ($actual!==$expected) throw new LogicException('Request mismatch: '.var_export($actual,true));
    ++$count;
}
foreach ([
    ['/', ['path'=>'/','query'=>'']],
    ['/news?id=one&x=%2B', ['path'=>'/news','query'=>'id=one&x=%2B']],
    ['/events/one/', ['path'=>'/events/one/','query'=>'']],
    ['/files/a%20b.pdf', ['path'=>'/files/a%20b.pdf','query'=>'']],
    ['/search?q=a?b', ['path'=>'/search','query'=>'q=a?b']],
    ['/robots.txt', ['path'=>'/robots.txt','query'=>'']],
] as [$input,$expected]) request_check(sps_request_target($input),$expected);
foreach ([null,[], '', 'news','http://example.test/news','//example.test/news',"/bad\r\nX:1",'/bad path','/bad#frag',"/\\example.test"] as $input)
    request_check(sps_request_target($input),null);
foreach ([
    ['/','1','index'],['/news?id=one&amp;x=two',1,'index'],['/news?id=one&amp;x=two',2,'index'],
    ['/events/a/','1','index'],['/news/','1','news'],['/a/b/c',2,'index'],['/?x=1',1,'index'],
    ['/news?url=/a/b',2,'index'],['/company/',2,'index'],['/news?','1','index'],
] as [$uri,$rule,$index]) {
    // Exact parity with the previous index.php route splitting algorithm.
    $old=explode('/',$rule==1?explode('?',$uri,2)[0]:$uri);
    if ($old[1]==='') $old[1]=$index;
    $module=[];for($i=2,$n=count($old);$i<$n;++$i)$module[]=$old[$i];
    request_check(sps_request_page_parts($uri,$rule,$index),[
        'parts'=>$old,'module'=>'/'.implode('/',$module),'trailing'=>end($old)==='']);
}
request_check(sps_request_page_parts('/news',0,'index'),null);
request_check(sps_request_page_parts('news',1,'index'),null);
$home='index';
foreach ([
    ['/','/',1,200],['/index','/index',1,404],['/index?x=1','/index',1,404],
    ['/index/','/index/',1,301],['/item/','/item/',2,404],['/item/','/item/',0,200],
    ['/item?x=1','/item',1,200]
] as [$uri,$path,$rule,$want])
    request_check(cms_request_page_status(sps_request_page_parts($uri,1,$home),$path,$home,$rule),$want);
$normal=sps_request_page_parts('/item',1,$home);$nested=sps_request_page_parts('/item/extra',1,$home);
request_check(cms_request_page_allowed($normal,'/item','no/module',true,true,false),true);
request_check(cms_request_page_allowed($nested,'/item/extra','no/module',true,true,false),false);
request_check(cms_request_page_allowed($nested,'/item/extra','fixture',true,true,false),true);
request_check(cms_request_page_allowed($normal,'/item','no/module',false,true,false),false);
request_check(cms_request_page_allowed($normal,'/item','no/module',true,false,false),false);
request_check(cms_request_page_allowed($normal,'/item','no/module',true,true,true),false);
request_check(cms_request_page_allowed(sps_request_page_parts('/',1,$home),'/','no/module',true,true,true),true);
echo "PASS: $count request-core checks\n";
