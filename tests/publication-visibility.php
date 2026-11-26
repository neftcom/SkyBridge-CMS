<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/sps-public-visibility-'.bin2hex(random_bytes(8)));
require dirname(__DIR__).'/modules/site-editor/article.php';
require dirname(__DIR__).'/system/storage/media-access.php';
$count=0;
function check_pub_visibility($ok,$label) {global $count;if(!$ok)throw new LogicException($label);++$count;}
function clean_pub_visibility($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())clean_pub_visibility($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
function put_pub_visibility($file,$body) {$path=DR.'/data/'.$file;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,$body);}
mkdir(DR,0700);
try {
    put_pub_visibility('modules/advantages/list.dat',"one^Visible^/files/advantages/one.png^\ntwo^Hidden^/files/advantages/two.png^hidden^\n");
    $html='<p>Historical independent context</p><ul><li data-competence="one">Visible service <a href="/files/news/a.pdf">A</a></li><li data-competence="two">Hidden service <a href="/files/news/b.pdf">B</a></li></ul>';
    $article=sps_article_empty($html);
    $original=sps_article_bytes($article);
    $view=sps_article_public_view($article);
    check_pub_visibility(str_contains($view['html'],'Visible service')&&!str_contains($view['html'],'Hidden service'),'Hidden binding removed');
    check_pub_visibility(str_contains($view['teaser'],'Visible service')&&!str_contains($view['teaser'],'Hidden service'),'Derived teaser matches view');
    check_pub_visibility(str_contains($view['html'],'Historical independent context'),'Unrelated content untouched');
    check_pub_visibility(!str_contains($view['html'],'data-competence'),'Internal binding removed');
    check_pub_visibility(sps_article_bytes($article)===$original,'Original article unchanged');
    $lean=sps_article_public_view($article,null,false);
    check_pub_visibility($lean===['html'=>$view['html'],'summary'=>$view['summary']],'Feed and search skip unused teaser');
    $article['summary']='Independent authored summary';
    $view=sps_article_public_view($article);
    check_pub_visibility($view['teaser']===$article['summary']&&$view['summary']===$article['summary'],'Explicit summary preserved');
    $article['summary']='';
    $article['layout']=[['type'=>'heading','block'=>0,'label'=>'Heading']];
    check_pub_visibility(str_starts_with(sps_article_public_view($article)['html'],'<h3>Heading</h3>'),'Layout applied before filtering');
    put_pub_visibility('pages/list.dat','["news"]');
    put_pub_visibility('pages/cfg_news.dat','News<||>News<||><||><||>1<||>newstape<||>0<||>def/template<||>1');
    put_pub_visibility('pages/page_news.dat','');
    put_pub_visibility('modules/newstape/list.dat',"record^Title^\n");
    put_pub_visibility('modules/newstape/txt-record.dat',sps_article_bytes($article));
    $rights=sps_media_access_many(DR,['news/a.pdf','news/b.pdf']);
    check_pub_visibility($rights['news/a.pdf']['allowed']&&!$rights['news/b.pdf']['allowed'],'Media ACL matches rendered text');
    put_pub_visibility('modules/advantages/list.dat',"one^Visible^/files/advantages/one.png^\ntwo^Hidden^/files/advantages/two.png^\n");
    $view=sps_article_public_view($article);
    check_pub_visibility(str_contains($view['html'],'Hidden service')&&str_contains($view['teaser'],'Hidden service'),'Reactivation reflected immediately');
    check_pub_visibility(sps_media_access(DR,'news/b.pdf')['allowed'],'Reactivated binding authorizes file');
    check_pub_visibility(file_get_contents(DR.'/data/modules/newstape/txt-record.dat')===sps_article_bytes($article),'No public read modifies data');
    echo "PASS: $count public article, teaser and media visibility checks.\n";
} finally {clean_pub_visibility(DR);}
