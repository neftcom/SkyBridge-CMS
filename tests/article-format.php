<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/editorial.php';
require_once $source.'/modules/site-editor/formatting.php';
$body='<p>СП 91.13330.2012. Измерено 2,75 МПа.</p><p>Крепь <a href="/jobs">ствола</a>.</p>'
    .'<p>Формула x<sup>2</sup> + y<sub>1</sub>.</p><table><tr><td>15,4</td></tr></table><figure><img src="/files/example.png"><figcaption>Рис. 1</figcaption></figure>';
$ops=[['type'=>'heading','block'=>0,'label'=>'Задача'],['type'=>'paragraph','block'=>0,'cut'=>0],['type'=>'list','block'=>1,'end'=>2]];
$mock=static function ($messages) use($ops) {
    $input=json_decode($messages[1]['content'],true,512,JSON_THROW_ON_ERROR);
    check($input['kind']==='jobs' && count($input['blocks'])===3 && !str_contains($input['article'],'href='),'text-only model input');
    check(!str_contains($input['blocks'][0]['cuts'][0],'<'),'sentence boundary context is plain text');
    return json_encode(['title'=>'Проверка крепи','summary'=>'Анонс','phrase'=>'расчет крепи','seo_title'=>'Крепь ствола','description'=>'Расчет и результат.','ops'=>$ops]);
};
$proposal=sps_article_suggest($body,'Материал','jobs',$mock);
$plan=['hash'=>$proposal['hash'],'ops'=>$proposal['ops']];
$post=['article_layout'=>json_encode($plan),'article_summary'=>'Анонс','article_description'=>'Описание ^ с отдельным полем'];
$doc=sps_article_from_form($body,$post);
$expected='<h3>Задача</h3>'.str_replace([' Измерено','<p>Крепь','.</p><p>Формула','.</p><table>'],[' </p><p>Измерено','<ul><li><p>Крепь','.</p></li><li><p>Формула','.</p></li></ul><table>'],$body);
check(sps_article_html($doc)===$expected && $doc['source_html']===$body,'byte-preserving formatting');
$partial=$plan;$partial['ops']=[$ops[0]];
check(sps_article_html(sps_article_from_form($body,['article_layout'=>json_encode($partial)]))==='<h3>Задача</h3>'.$body,'accept only one suggestion');
try {sps_article_from_form($body.' дополнение',$post);throw new LogicException('stale plan accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'изменился'),'stale source validation');}
$dir=DR.'/data/storage/module.jobs';
$legacy=$dir.'/txt-legacy-test.dat';file_put_contents($legacy,$body);
check(sps_article_read($legacy)===sps_article_empty($body),'legacy article body');
sps_article_atomic($legacy,sps_article_bytes($doc));
check(sps_article_html(sps_article_read($legacy))===$expected,'document read after migration');
check(sps_article_from_form($body,[],sps_article_read($legacy))===$doc,'older form retaining metadata');
$edited=sps_article_from_form($body.'!',[],sps_article_read($legacy));check(!$edited['layout'] && $edited['summary']==='Анонс','manual changes invalidate only layout');
try {sps_article_from_form($body,['article_revision'=>'old'],sps_article_read($legacy));throw new LogicException('stale edit accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'другой вкладке'),'revision check');}
$path=$dir.'/txt-test-format.dat';sps_article_save_row($dir,'test-format',null,'test-format^Отчет',sps_article_bytes($doc));
sps_article_save_row($dir,'format-renamed','test-format','format-renamed^Отчет',sps_article_bytes($doc));
check(!is_file($path) && sps_article_read($dir.'/txt-format-renamed.dat')===$doc,'renaming a structured body');
echo "OK: formatting, exact source, partial acceptance, stale edits, legacy migration, rename.\n";
