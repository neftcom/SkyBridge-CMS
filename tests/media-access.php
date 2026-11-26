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
put_media('pages/list.dat',json_encode(['index','news','experts','company','documents','laboratory','contacts']));
foreach (['news'=>'newstape','experts'=>'experts','company'=>'','documents'=>'documents','laboratory'=>'','contacts'=>''] as $id=>$module) page_media($id,$module);
$news=array_fill(0,13,'');
$news[0]='one';$news[1]='Title';$news[3]='/files/news/document.pdf';$news[5]='/files/news/cover.png';
$news[6]='/files/news/source.pdf';$news[12]=rawurlencode(json_encode(['/files/news/extra.pdf']));
put_media('modules/newstape/list.dat',implode('^',$news)."\n");
put_media('modules/newstape/txt-one.dat','<a href="https://example.test/files/news/inline.pdf">File</a>');
put_media('modules/documents/list.dat',"doc^Document^/files/documents/lab.pdf^laboratory^\norg^Company^/files/documents/company.pdf^company^\n");
$docs=rawurlencode(json_encode([['file'=>'/files/experts/secret.pdf','visible'=>false],['file'=>'/files/experts/public.pdf','visible'=>true]]));
put_media('modules/experts/list.dat','person^Name^^/files/experts/photo.jpg^^^^'.$docs."\n");
put_media('modules/experts/cfg-person.dat','fixture');
put_media('modules/experts/prev-person.dat','<p>Profile</p>');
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
page_media('company','',true,'<!-- <img src="/files/editor/page/comment.png"> --><p data-href="/files/editor/page/attribute.pdf">Text</p><script>var x = \'<img src="/files/editor/page/script.png">\';</script><a href="/files/editor/page/actual.pdf">Real</a><img src=/files/editor/page/plain.png>');
$paths=['editor/page/comment.png','editor/page/attribute.pdf','editor/page/script.png','editor/page/actual.pdf','editor/page/plain.png','documents/safety.pdf','paper/old.pdf'];
$batch=sps_media_access_many($site,$paths);
foreach($paths as $path) check_media($batch[$path]===sps_media_access($site,$path),'Batch equals individual authorization');
foreach(array_slice($paths,0,3) as $path) check_media(!$batch[$path]['allowed'],'Non-link text not authorization');
check_media($batch['editor/page/actual.pdf']['allowed'] && $batch['editor/page/plain.png']['allowed'],'Actual links');
page_media('company','',true,'<a href="/files/documents/safety.pdf">Closed</a>');
check_media(!allowed_media('documents/safety.pdf'),'Inline mention does not reopen hidden license');
page_media('laboratory','',true);
check_media(allowed_media('documents/lab.pdf'),'Active group');
put_media('pages/list.dat',json_encode(['index','news','experts','company','documents','contacts']));
check_media(!allowed_media('documents/lab.pdf'),'Orphan page configuration cannot authorize document');
check_media(sps_media_access_many($site,[])===[],'Empty batch');
// An irrelevant record with an unavailable body must not cause metadata-only
// lookups to touch that body. Matching records still require a live body.
$indexPath=$site.'/data/modules/newstape/list.dat';
$beforeLazy=file_get_contents($indexPath);
$lazyBody=$site.'/data/modules/newstape/txt-lazy.dat';
$lazyRow="lazy^Lazy^^/files/news/lazy.pdf";
$beforeLazyPage=file_get_contents($site.'/data/pages/cfg_news.dat');
try {
    page_media('news','newstape',true);
    file_put_contents($indexPath,$beforeLazy.(str_ends_with($beforeLazy,"\n")?'':"\n").$lazyRow."\n");
    symlink($site.'/data/modules/newstape/txt-one.dat',$lazyBody);
    check_media(allowed_media('paper/old.pdf'),'Unrelated metadata does not probe an irrelevant body');
    try {sps_media_access($site,'news/lazy.pdf');throw new LogicException('Linked matching body accepted');}
    catch(RuntimeException $expected) {check_media(true,'Matching linked body rejected');}
    unlink($lazyBody);
    check_media(!allowed_media('news/lazy.pdf'),'Missing matching body remains closed');
    file_put_contents($lazyBody,'<p>Live</p>');
    check_media(allowed_media('news/lazy.pdf'),'Fresh call sees completed record');
} finally {if (is_link($lazyBody)||is_file($lazyBody)) unlink($lazyBody);file_put_contents($indexPath,$beforeLazy);file_put_contents($site.'/data/pages/cfg_news.dat',$beforeLazyPage);clearstatcache(true);}
check_media(sps_document_group(['1708754825','Title','url'])==='expertise','Shared legacy document group');
check_media(!sps_document_group_public('unknown',static fn($id)=>true),'Unknown group is closed');
// Old news aliases and their canonical paths must share authorization.
$old='news/news_123.pdf';$canonical='news/news_123__'.str_repeat('a',32).'.pdf';
put_media('media/'.$canonical,'fixture');
put_media('modules/newstape/media-aliases.json',json_encode(['schema'=>'sps.media.aliases','version'=>1,'aliases'=>[$old=>$canonical]]));
check_media(sps_media_ref_path('/files/news/a.pdf?variant=card#part')==='news/a.pdf','View parameters are not filename');
check_media(sps_media_ref_path('/files/news/a%3Fb.pdf')==='','Encoded filename delimiter refused');
page_media('news','newstape',true);
$news[3]='/files/'.$old;
put_media('modules/newstape/list.dat',implode('^',$news)."\n");
$batch=sps_media_access_many($site,[$old,$canonical]);
check_media($batch[$old]['allowed']&&$batch[$canonical]===$batch[$old],'Alias and canonical share live metadata');
page_media('news','newstape',false);
check_media(!allowed_media($old)&&!allowed_media($canonical),'Hidden metadata closes alias and target');
page_media('news','newstape',true);
unlink($site.'/data/modules/newstape/txt-one.dat');
check_media(!allowed_media($canonical),'Orphan metadata cannot authorize attachment');
$news[3]='';put_media('modules/newstape/list.dat',implode('^',$news)."\n");
put_media('modules/newstape/txt-one.dat','<a href="/files/'.$old.'?download=1">File</a>');
check_media(allowed_media($canonical),'Alias in actual public body resolves canonical path');
put_media('media/'.$old,'old real file');
check_media(allowed_media($old)&&!allowed_media($canonical),'Real file shadows alias without widening rights');
unlink($site.'/data/media/'.$old);
page_media('experts','experts',true);
check_media(allowed_media('experts/public.pdf'),'Complete expert record');
unlink($site.'/data/modules/experts/prev-person.dat');
check_media(!allowed_media('experts/public.pdf'),'Incomplete expert record cannot authorize credential');
// Common index contract applies even without loading the System class.
check_media(!class_exists('System',false),'No CMS bootstrap');
$original=file_get_contents($site.'/data/modules/newstape/list.dat');
foreach (["one^Title\none^Other\n","../bad^Title\n","one^Title\n\n"] as $broken) {
    put_media('modules/newstape/list.dat',$broken);
    try {allowed_media('news/document.pdf');throw new LogicException('Corrupt index accepted');}
    catch(RuntimeException $expected) {check_media(true,'Corrupt editorial index rejected');}
}
put_media('modules/newstape/list.dat',$original);
$map=null;
check_media(sps_media_alias_target($site,$old,$map)===$canonical && is_array($map),'Alias map lazy read');
put_media('modules/newstape/media-aliases.json','{}');
check_media(sps_media_alias_target($site,$old,$map)===$canonical,'Explicit snapshot reused');
check_media(sps_media_alias_target($site,$old)===$old,'Fresh call reads current aliases');
// Exercise publication/catalog removal and restoration together with the live
// media ACL. Fixtures are created directly; editing HTML is covered separately.
require_once dirname(__DIR__).'/system/admin-row-mutations.php';
$site.='/lifecycle';mkdir($site,0700);
put_media('pages/list.dat',json_encode(['index','news','jobs','scientific','events','documents','company','experts','reviews']));
foreach (['index'=>'sps-expert.home','news'=>'newstape','jobs'=>'jobs','scientific'=>'scientific','events'=>'events','documents'=>'documents','company'=>'no/module','experts'=>'experts','reviews'=>'gratitude'] as $pageId=>$module) page_media($pageId,$module);
put_media('modules/advantages/list.dat',"visible^Visible^/files/advantages/visible.png^\nclosed^Closed^^hidden^\n");
$newsRow=array_fill(0,16,'');$newsRow[0]='fixture';$newsRow[1]='News';$newsRow[3]='/files/news/main.pdf';$newsRow[4]='/files/news/movie.mp4';$newsRow[14]=str_repeat('a',32);
$scienceRow=['fixture','Science','','/files/scientific/main.pdf','/files/scientific/movie.mp4',''];
$credentials=rawurlencode(json_encode([['file'=>'/files/experts/secret.pdf','visible'=>false]]));
$cases=[
    'newstape'=>[implode('^',$newsRow),['txt-fixture.dat'=>'<a href="/files/editor/news/inline.pdf">News file</a>'],['news/main.pdf','news/movie.mp4','editor/news/inline.pdf']],
    'jobs'=>['fixture^Work^/files/jobs/movie.mp4^/files/jobs/cover.png',['txt-fixture.dat'=>'<a href="/files/editor/jobs/inline.pdf">Work file</a>'],['jobs/movie.mp4','jobs/cover.png','editor/jobs/inline.pdf']],
    'scientific'=>[implode('^',$scienceRow),['txt-fixture.dat'=>'<p>Science</p>'],['scientific/main.pdf','scientific/movie.mp4']],
    'events'=>['fixture',['cfg_fixture.dat'=>'<?php' . "\n" . '$link_file="/files/events/main.pdf";' . "\n" . '$link_source="/files/events/source.pdf";' . "\n?>",'content_fixture.dat'=>'<a href="/files/editor/events/inline.pdf">Event file</a>'],['events/main.pdf','events/source.pdf','editor/events/inline.pdf']],
    'documents'=>['fixture^Document^/files/documents/main.pdf^company^',['txt-fixture.dat'=>'<p><a href="/files/editor/page/doc.pdf">Description</a></p><ul><li data-competence="closed"><a href="/files/editor/page/closed.pdf">Hidden</a></li></ul>'],['documents/main.pdf','editor/page/doc.pdf']],
    'experts'=>['fixture^Expert^^/files/experts/portrait.jpg^^^^'.$credentials,['cfg-fixture.dat'=>'profile','prev-fixture.dat'=>'<p><a href="/files/editor/page/bio.pdf">Biography file</a><a href="/files/experts/secret.pdf">Hidden credential</a></p>'],['experts/portrait.jpg','editor/page/bio.pdf']],
    'advantages'=>['fixture^Competence^/files/advantages/card.png^',[],['advantages/card.png']],
    'gratitude'=>['fixture^Review^/files/gratitude/card.png^/files/gratitude/main.pdf',[],['gratitude/card.png','gratitude/main.pdf']]
];
function lifecycle_access(array $paths,bool $visible,string $label): void {
    global $site;
    $decisions=sps_media_access_many($site,$paths);
    foreach ($paths as $path) check_media($decisions[$path]===['allowed'=>$visible,'controlled'=>true],$label.' '.$path);
}
function lifecycle_reject(callable $operation,string $label): void {
    try {$operation();}catch(RuntimeException|InvalidArgumentException $expected){check_media(true,$label);return;}
    throw new LogicException('Accepted invalid operation: '.$label);
}
foreach ($cases as $kind=>[$row,$files,$paths]) {
    $dir=$site.'/data/modules/'.$kind;
    $rows=$kind==='advantages'?['visible^Visible^/files/advantages/visible.png^','closed^Closed^^hidden^',$row]:[$row];
    $pos=count($rows)-1;$index=$dir.'/list.dat';
    put_media('modules/'.$kind.'/list.dat',sps_content_index_bytes($rows));
    foreach($files as $name=>$body) put_media('modules/'.$kind.'/'.$name,$body);
    foreach($paths as $path) put_media('media/'.$path,'file fixture');
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        lifecycle_access($paths,true,$kind.' published');
        $before=file_get_contents($index);
        $revision=sps_admin_row_revision($kind,$dir,'dell',$rows,$pos);
        if ($files) {
            $name=array_key_first($files);file_put_contents($dir.'/'.$name,'parallel edit');
            lifecycle_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',['row'=>$pos,'revision'=>$revision]),$kind.' stale delete');
            check_media(file_get_contents($index)===$before&&file_get_contents($dir.'/'.$name)==='parallel edit',$kind.' conflict leaves data intact');
            file_put_contents($dir.'/'.$name,$files[$name]);
        } else lifecycle_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',['row'=>$pos,'revision'=>'stale']),$kind.' stale delete');
        if (in_array($kind,['documents','advantages'],true)) {
            foreach(['hidden','public'] as $visibility) {
                [, $liveRows]=sps_content_index_read($index);
                sps_admin_row_apply($kind,$dir,'visibility',['row'=>$pos,'revision'=>sps_admin_row_revision($kind,$dir,'visibility',$liveRows,$pos),'content_visibility'=>$visibility]);
                lifecycle_access($paths,$visibility==='public',$kind.' '.$visibility);
            }
            [, $rows]=sps_content_index_read($index);$before=file_get_contents($index);
            $revision=sps_admin_row_revision($kind,$dir,'dell',$rows,$pos);
        }
        sps_admin_row_apply($kind,$dir,'dell',['row'=>$pos,'revision'=>$revision]);
        lifecycle_access($paths,false,$kind.' deleted');
        foreach($files as $name=>$body)check_media(!file_exists($dir.'/'.$name),$kind.' removed body');
        $entries=sps_content_trash_entries($kind,$dir);check_media(count($entries['entries'])===1&&!$entries['errors'],$kind.' trash entry');
        $entry=$entries['entries'][0];
        lifecycle_reject(fn()=>sps_content_trash_restore($kind,$dir,$entry['token'],'stale'),$kind.' stale restore');
        check_media(sps_content_trash_restore($kind,$dir,$entry['token'],$entry['revision'])==='fixture',$kind.' restored');
        check_media(file_get_contents($index)===$before,$kind.' index roundtrip');
        foreach($files as $name=>$body)check_media(file_get_contents($dir.'/'.$name)===$body,$kind.' exact body roundtrip');
        lifecycle_access($paths,true,$kind.' restored access');
        foreach($paths as $path)check_media(file_get_contents($site.'/data/media/'.$path)==='file fixture',$kind.' media retained');
        check_media(sps_content_trash_entries($kind,$dir)['entries']===[],$kind.' consumed trash');
    } finally {fclose($lock);}
}
check_media(!allowed_media('editor/page/closed.pdf'),'Hidden competence in document description stays closed');
check_media(!allowed_media('experts/secret.pdf'),'Biography cannot reopen a hidden credential');
page_media('experts','experts',false);
check_media(!allowed_media('editor/page/bio.pdf'),'Hidden expert page closes inline attachment');
page_media('experts','experts');
check_media(allowed_media('editor/page/bio.pdf'),'Expert reactivation reflected immediately');
page_media('company','no/module',false);page_media('documents','documents',false);
check_media(!allowed_media('editor/page/doc.pdf'),'All document owners hidden');
page_media('company','no/module');
check_media(allowed_media('editor/page/doc.pdf'),'Document group reactivated');
put_media('modules/documents/txt-fixture.dat','<a href="/files/editor/page/duplicate-title.pdf">Document</a>');
check_media(!allowed_media('editor/page/duplicate-title.pdf'),'Description identical to title is not rendered');
check_media(!allowed_media('editor/page/doc.pdf'),'Replaced description no longer authorizes old file');
check_media(!allowed_media('editor/page/closed.pdf'),'Closed reference stays closed');
echo "OK: $count media access checks.\n";
