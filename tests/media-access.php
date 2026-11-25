<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/system/storage/media-access.php';
$site=sys_get_temp_dir().'/sps-media-'.bin2hex(random_bytes(8));
mkdir($site,0700);
function cleanup_media($dir) {
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {
        if ($f->isDir() && !$f->isLink()) cleanup_media($f->getPathname()); else unlink($f->getPathname());
    }
    rmdir($dir);
}
register_shutdown_function(static fn()=>cleanup_media($site));
function put_media($name,$value) {
    global $site;
    $path=$site.'/data/'.$name;
    if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
    file_put_contents($path,$value);
}
function check_media($ok,$label) {global $count;if (!$ok) throw new LogicException($label);++$count;}
function page_media($id,$module,$visible=true,$body='') {
    put_media('pages/cfg_'.$id.'.dat',implode('<||>',[$id,$id,'','',$visible?'1':'0',$module,'0','def/template','1']));
    put_media('pages/page_'.$id.'.dat',$body);
}
function allowed_media($path) {global $site;return sps_media_access($site,$path)['allowed'];}
$count=0;
putenv('SPS_SITE_URL=https://example.test');
put_media('pages/list.dat',json_encode(['news','experts','company','documents','laboratory','contacts']));
foreach (['news'=>'newstape','experts'=>'experts','company'=>'','documents'=>'documents','laboratory'=>'','contacts'=>''] as $id=>$module) page_media($id,$module);
$news=array_fill(0,13,'');
$news[0]='one';$news[1]='Title';$news[3]='/files/news/document.pdf';$news[5]='/files/news/cover.png';
$news[6]='/files/news/source.pdf';$news[12]=rawurlencode(json_encode(['/files/news/extra.pdf']));
put_media('modules/newstape/list.dat',implode('^',$news)."\n");
put_media('modules/newstape/txt-one.dat','<a href="https://example.test/files/news/inline.pdf">File</a>');
put_media('modules/documents/list.dat',"doc^Document^/files/documents/lab.pdf^laboratory^\norg^Company^/files/documents/company.pdf^company^\n");
$docs=rawurlencode(json_encode([['file'=>'/files/experts/secret.pdf','visible'=>false],['file'=>'/files/experts/public.pdf','visible'=>true]]));
put_media('modules/experts/list.dat','person^Name^^/files/experts/photo.jpg^^^^'.$docs."\n");
check_media(sps_media_ref_path('/files/news/a%20b.pdf')==='news/a b.pdf','encoded path');
check_media(sps_media_ref_path('https://example.test/files/news/a.pdf')==='news/a.pdf','same origin URL');
check_media(sps_media_ref_path('https://elsewhere.test/files/news/a.pdf')==='','foreign origin');
check_media(sps_media_ref_path('/files/news/%2e%2e/a.pdf')==='','traversal');
check_media(allowed_media('news/document.pdf'),'news attachment');
check_media(allowed_media('news/cover.png'),'news cover');
check_media(allowed_media('news/source.pdf'),'news source download');
check_media(allowed_media('news/extra.pdf'),'multiple attachments');
check_media(allowed_media('news/inline.pdf'),'body reference');
check_media(!allowed_media('news/orphan.pdf'),'unpublished upload');
check_media(!allowed_media('editor/page/orphan.png'),'unreferenced editor upload');
page_media('company','',true,'<img src="/files/editor/page/visible.png">');
check_media(allowed_media('editor/page/visible.png'),'public page editor image');
page_media('company','',false,'<img src="/files/editor/page/visible.png">');
check_media(!allowed_media('editor/page/visible.png'),'hidden page editor image');
page_media('company','',true);
put_media('modules/newstape/txt-one.dat','<a href="https://example.test/files/news/inline.pdf">File</a><img src="/files/editor/jobs/shared.png">');
check_media(allowed_media('editor/jobs/shared.png'),'editor file explicitly used by public publication');
check_media(allowed_media('experts/photo.jpg'),'expert portrait');
check_media(allowed_media('experts/public.pdf'),'public expert credential');
check_media(!allowed_media('experts/secret.pdf'),'hidden credential');
check_media(allowed_media('documents/lab.pdf'),'lab document');
check_media(allowed_media('documents/company.pdf'),'company document');
put_media('modules/documents/list.dat',"doc^Document^/files/documents/lab.pdf^laboratory^\norg^Company^/files/documents/company.pdf^company^\nclosed^License^/files/documents/safety.pdf^company^hidden^\n");
put_media('modules/advantages/list.dat',"active^Active^/files/advantages/icon1.webp^\nclosed^Inactive^/files/advantages/icon4.webp^hidden^\n");
page_media('index','sps-expert.home');
check_media(!allowed_media('documents/safety.pdf'),'inactive document is not downloadable');
check_media(!allowed_media('advantages/icon4.webp'),'inactive competence image is not public');
check_media(allowed_media('advantages/icon1.webp'),'legacy active competence image remains public');
check_media(sps_content_visibility_marker('documents',['id','name','url','company','hidden'])==='hidden','old edit cannot unhide a document');
check_media(sps_content_visibility_marker('advantages',['id','title','image','hidden'],'public')==='','explicit reactivation');
try {sps_content_visibility_marker('documents',[],'unknown');throw new LogicException('invalid visibility accepted');}
catch (InvalidArgumentException $error) {check_media(true,'invalid visibility rejected');}
page_media('news','newstape',false);
check_media(!allowed_media('news/document.pdf'),'hidden news attachment');
check_media(!allowed_media('news/source.pdf'),'hidden news source download');
check_media(!allowed_media('news/inline.pdf'),'hidden article body');
check_media(!allowed_media('editor/jobs/shared.png'),'hidden publication editor image');
page_media('laboratory','',false);
check_media(!allowed_media('documents/lab.pdf'),'hidden laboratory document');
page_media('experts','experts',false);
check_media(!allowed_media('experts/public.pdf'),'hidden expert section');
page_media('company','',false);
check_media(allowed_media('documents/company.pdf'),'another public section references company document');
page_media('documents','documents',false);
check_media(!allowed_media('documents/company.pdf'),'all company references hidden');
check_media(allowed_media('paper/old.pdf'),'legacy generic media');
check_media(sps_media_access($site,'news/orphan.pdf')['controlled'],'controlled resource');
echo "OK: $count media access checks.\n";
