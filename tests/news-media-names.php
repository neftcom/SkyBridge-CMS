<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/modules/newstape/upload-owner.php';
require_once dirname(__DIR__).'/system/storage/media-aliases.php';
$site=sys_get_temp_dir().'/sps-media-names-'.bin2hex(random_bytes(8));
mkdir($site.'/data/media/news',0700,true);
mkdir($site.'/data/modules/newstape',0700,true);
$dir=$site.'/data/media/news';
function erase_names($dir) {
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {
        if ($f->isDir() && !$f->isLink()) erase_names($f->getPathname());else unlink($f->getPathname());
    }
    rmdir($dir);
}
register_shutdown_function(static fn()=>erase_names($site));
$count=0;
function check_names($ok,$name) {global $count;if (!$ok) throw new LogicException($name);++$count;}
$a=str_repeat('a',32);$b=str_repeat('b',32);$hash=hash('sha256','file');
$first=sps_news_upload_plan($dir,'example.news',$a,'pdf',$hash);
check_names($first===['name'=>'news_example-news__'.$a.'.pdf','exists'=>false],'dot ID normalization');
file_put_contents($dir.'/'.$first['name'],'file');
$second=sps_news_upload_plan($dir,'example.news',$a,'txt',hash('sha256','notes'));
check_names($second['name']==='news_example-news__'.$a.'_2.txt','shared sequence');
file_put_contents($dir.'/'.$second['name'],'notes');
$third=sps_news_upload_plan($dir,'renamed',$a,'pdf',hash('sha256','another'));
check_names($third['name']==='news_example-news__'.$a.'_3.pdf','stable prefix after rename');
file_put_contents($dir.'/'.$third['name'],'another');unlink($dir.'/'.$first['name']);
check_names(sps_news_upload_plan($dir,'renamed',$a,'pdf',hash('sha256','another'))===['name'=>$third['name'],'exists'=>true],'deduplication across holes');
check_names(sps_news_upload_plan($dir,'example-news_2',$b,'pdf',hash('sha256','another'))===['name'=>'news_example-news_2__'.$b.'.pdf','exists'=>false],'separate owner');
check_names(sps_news_upload_plan($dir,'renamed',$a,'pdf',$hash)['name']==='news_example-news__'.$a.'_4.pdf','no reuse of sequence below max');
$old='news/news_123.pdf';$new='news/'.$third['name'];
$map=['schema'=>'sps.media.aliases','version'=>1,'aliases'=>[$old=>$new]];
$mapPath=$site.'/data/modules/newstape/media-aliases.json';
file_put_contents($mapPath,json_encode($map,JSON_THROW_ON_ERROR));
check_names(sps_media_alias_target($site,$old)===$new,'migration alias');
file_put_contents($site.'/data/media/'.$old,'old');
check_names(sps_media_alias_target($site,$old)===$old,'real file takes priority');unlink($site.'/data/media/'.$old);
$map['aliases'][$old]='../private/key.pdf';file_put_contents($mapPath,json_encode($map));
check_names(sps_media_alias_target($site,$old)===$old,'reject traversal');
$map['aliases'][$old]=$new;$map['aliases'][$new]=$old;file_put_contents($mapPath,json_encode($map));
check_names(sps_media_alias_target($site,$old)===$old,'reject chains');
$map['aliases']=[$old=>$new];file_put_contents($mapPath,json_encode($map));unlink($dir.'/'.$third['name']);
check_names(sps_media_alias_target($site,$old)===$old,'missing target');
echo "OK: $count news filename and compatibility checks.\n";
