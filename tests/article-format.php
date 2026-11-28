<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-format-'.bin2hex(random_bytes(8)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR); });
function check(bool $ok,string $label): void {if(!$ok)throw new LogicException($label);}
require_once $source.'/system/core/site-editor/formatting.php';
$body='<p>СП 91.13330.2012. Измерено 2,75 МПа.</p><p>Крепь <a href="/example">ствола</a>.</p>'
    .'<p>Формула x<sup>2</sup> + y<sub>1</sub>.</p><table><tr><td>15,4</td></tr></table><figure><img src="/files/example.png"><figcaption>Рис. 1</figcaption></figure>';
$ops=[['type'=>'heading','block'=>0,'label'=>'Задача'],['type'=>'paragraph','block'=>0,'cut'=>0],['type'=>'list','block'=>1,'end'=>2]];
$mock=static function ($messages) use($ops) {
    $input=json_decode($messages[1]['content'],true,512,JSON_THROW_ON_ERROR);
    check($input['kind']==='page' && count($input['blocks'])===3 && !str_contains($input['article'],'href='),'text-only model input');
    check(!str_contains($input['blocks'][0]['cuts'][0],'<'),'sentence boundary context is plain text');
    return json_encode(['title'=>'Проверка крепи','summary'=>'Анонс','phrase'=>'расчет крепи','seo_title'=>'Крепь ствола','description'=>'Расчет и результат.','ops'=>$ops]);
};
$proposal=sps_article_suggest($body,'Материал','page',$mock);
$plan=['hash'=>$proposal['hash'],'ops'=>$proposal['ops']];
$post=['article_layout'=>json_encode($plan),'article_summary'=>'Анонс','article_description'=>'Описание ^ с отдельным полем'];
$doc=sps_article_from_form($body,$post);
$expected='<h3>Задача</h3>'.str_replace([' Измерено','<p>Крепь','.</p><p>Формула','.</p><table>'],[' </p><p>Измерено','<ul><li><p>Крепь','.</p></li><li><p>Формула','.</p></li></ul><table>'],$body);
check(sps_article_html($doc)===$expected && $doc['source_html']===$body,'byte-preserving formatting');
$partial=$plan;$partial['ops']=[$ops[0]];
check(sps_article_html(sps_article_from_form($body,['article_layout'=>json_encode($partial)]))==='<h3>Задача</h3>'.$body,'accept only one suggestion');
try {sps_article_from_form($body.' дополнение',$post);throw new LogicException('stale plan accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'изменился'),'stale source validation');}
$path=DR.'/fixture.dat';
sps_article_atomic($path,sps_article_bytes($doc));
check(sps_article_html(sps_article_read($path))===$expected,'document read');
try {sps_article_from_form($body,['article_revision'=>'old'],sps_article_read($path));throw new LogicException('stale edit accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'другой вкладке'),'revision check');}
echo "PASS: page formatting, exact source, partial acceptance and stale edits.\n";
