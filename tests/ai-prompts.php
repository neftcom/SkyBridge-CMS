<?php
// Isolated tests: never call a real provider or edit the site's actual data.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-prompts-'.bin2hex(random_bytes(8)));
require_once $source.'/system/ai/prompts.php';
require_once $source.'/modules/site-editor/formatting.php';
require_once $source.'/modules/news-digest/actions.php';

function check($ok,$message) {if (!$ok) throw new LogicException($message);}
function reject($fn,$message) {
    try {$fn();} catch (RuntimeException|InvalidArgumentException|DomainException $e) {return;}
    throw new LogicException('Accepted invalid input: '.$message);
}
function clean($dir) {
    if (!is_dir($dir) || is_link($dir)) return;
    foreach (new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) clean($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}
mkdir(DR,0700);
register_shutdown_function(static function(){clean(DR);});
$seen=[];
foreach (sps_ai_prompt_registry() as $id=>$def) {
    [$definition,$dir,$file,$override]=sps_ai_prompt_paths($id);
    if (!is_dir($dir)) mkdir($dir,0700,true);
    copy($source.'/data/modules/'.$def['module'].'/prompts/'.$id.'.txt',$file);
    $p=sps_ai_prompt($id);
    check(strlen($p['standard'])>1000 && str_contains($p['text'],'ОБЯЗАТЕЛЬНЫЕ ПРАВИЛА'),'detailed default '.$id);
    check(strlen($p['revision'])===64 && !isset($seen[$p['revision']]),'distinct revision '.$id);
    $seen[$p['revision']]=true;
}
reject(fn()=>sps_ai_prompt('../invalid'),'unknown path');
$p=sps_ai_prompt('jobs');
$q=sps_ai_prompt_save('jobs','Особое внимание к методике.',$p['revision']);
check($p['revision']!==$q['revision'] && str_contains($q['text'],'Особое внимание к методике.'),'custom prompt');
check(str_ends_with($q['text'],sps_ai_prompt_contract('article')),'mandatory contract remains');
reject(fn()=>sps_ai_prompt_save('jobs','Stale',$p['revision']),'stale edit');
reject(fn()=>sps_ai_prompt_save('jobs',str_repeat('x',8001),$q['revision']),'too long');
check(sps_ai_prompt_save('jobs',null,$q['revision'],true)['revision']===$p['revision'],'restore defaults');
$sourceHtml='<p>Исследована крепь. Измерено 2,75 МПа.</p><p>Второй этап.</p><p>Третий этап.</p><table><tr><td>15,4</td></tr></table>';
$valid=['title'=>'Крепь','summary'=>'Измерено 2,75 МПа.','phrase'=>'крепь ствола','seo_title'=>'Измерения','description'=>'Результаты измерений','ops'=>[]];
foreach (['newstape','scientific','jobs','page'] as $id) {
    $result=sps_article_suggest($sourceHtml,'Материал',$id,static function($messages) use($id,$valid) {
        check($messages[0]['role']==='system' && $messages[0]['content']===sps_ai_prompt($id)['text'],'profile actually dispatched');
        $data=json_decode($messages[1]['content'],true,512,JSON_THROW_ON_ERROR);
        check($data['kind']===$id && str_contains($data['article'],'2,75 МПа') && !str_contains($data['article'],'<table>'),'untrusted text only');
        check(($id==='page')===!isset($data['illustrations']),'catalog scoped to publications');
        return json_encode($valid,JSON_THROW_ON_ERROR);
    });
    check($result['hash']===sps_article_hash($sourceHtml) && $result['prompt']['id']===$id && $result['ops']===[],'valid proposal');
}
$proposals=[
    ['title'=>'<script>alert(1)</script>'],
    ['summary'=>str_repeat('x',601)],
    ['title'=>'Bad^row'],
    ['ops'=>[['type'=>'heading','block'=>99,'label'=>'Ошибка']]],
    ['ops'=>[['type'=>'heading','block'=>1,'label'=>'A'],['type'=>'heading','block'=>1,'label'=>'B']]],
    ['ops'=>[['type'=>'list','block'=>0,'end'=>2],['type'=>'heading','block'=>1,'label'=>'Внутри списка']]],
    ['ops'=>[['type'=>'paragraph','block'=>0,'cut'=>[]]]],
    ['unknown'=>'field']
];
foreach ($proposals as $bad) {
    reject(fn()=>sps_article_suggest($sourceHtml,'Материал','jobs',fn()=>json_encode(array_replace($valid,$bad),JSON_THROW_ON_ERROR)),'invalid article proposal');
}
reject(fn()=>sps_article_suggest($sourceHtml,'Материал','jobs',fn()=>'{bad json}'),'bad JSON');
$plan=$valid;$plan['ops']=[['type'=>'heading','block'=>0,'label'=>'Методика'],['type'=>'paragraph','block'=>0,'cut'=>0]];
$result=sps_article_suggest($sourceHtml,'Материал','jobs',fn()=>json_encode($plan,JSON_THROW_ON_ERROR));
$record=sps_article_from_form($sourceHtml,['article_layout'=>json_encode(['hash'=>$result['hash'],'ops'=>$result['ops']],JSON_THROW_ON_ERROR)]);
check($record['source_html']===$sourceHtml && str_contains(sps_article_html($record),'<h3>Методика</h3>') && str_contains(sps_article_html($record),'<table><tr><td>15,4</td></tr></table>'),'preserved source');
$topics=['one'=>['name'=>'Первая тема','criteria'=>'Крепь'],'two'=>['name'=>'Вторая тема','criteria'=>'Расчеты']];
$item=['url'=>'https://example.org/a','title'=>'Расчет крепи шахтного ствола','excerpt'=>'Расчет устойчивости крепи методом конечных элементов.','source_text'=>'Предложен метод расчета крепи шахтных стволов.'];
$good=['summary'=>'Описаны расчеты крепи.','matches'=>[
    ['topic'=>'one','score'=>85,'reason'=>'Крепь шахтного ствола','evidence'=>'Расчет крепи шахтного ствола'],
    ['topic'=>'two','score'=>94,'reason'=>'Расчет методом конечных элементов','evidence'=>'Расчет устойчивости крепи методом конечных элементов.']
]];
$transport=fn()=>json_encode($good,JSON_THROW_ON_ERROR);
$d=sps_digest_ai($topics,$item,$transport);
check(array_keys($d['matches'])===['two','one'],'ranked result');
foreach ([
    [['topic'=>'unknown','score'=>90,'reason'=>'Нет','evidence'=>$item['title']]],
    [['topic'=>'one','score'=>59,'reason'=>'Слабое совпадение','evidence'=>$item['title']]],
    [['topic'=>'one','score'=>'90','reason'=>'Неверный тип','evidence'=>$item['title']]],
    [['topic'=>'one','score'=>90,'reason'=>'','evidence'=>$item['title']]],
    [['topic'=>'one','score'=>90,'reason'=>'Нет подтверждения']],
    [['topic'=>'one','score'=>90,'reason'=>'A','evidence'=>$item['title']],['topic'=>'one','score'=>85,'reason'=>'B','evidence'=>$item['title']]]
] as $bad) reject(fn()=>sps_digest_ai($topics,$item,fn()=>json_encode(['summary'=>'Анонс','matches'=>$bad],JSON_THROW_ON_ERROR)),'invalid digest match');
check(sps_digest_ai($topics,$item,fn()=>'{"summary":"Недостаточно сведений.","matches":[]}')['matches']===[],'no match is valid');
$low=$good;$low['matches'][0]['score']=84;
$filtered=sps_digest_ai($topics,$item,fn()=>json_encode($low,JSON_THROW_ON_ERROR));
check(array_keys($filtered['matches'])===['two'] && isset($filtered['excluded']['one']),'weak score filtered in PHP');
$invented=$good;$invented['matches'][0]['evidence']='Несуществующая цитата про устойчивость карьера';
$filtered=sps_digest_ai($topics,$item,fn()=>json_encode($invented,JSON_THROW_ON_ERROR));
check(array_keys($filtered['matches'])===['two'] && isset($filtered['excluded']['one']),'invented evidence filtered in PHP');
$sourceOnly=$good;$sourceOnly['matches'][0]['evidence']=$item['source_text'];
$filtered=sps_digest_ai($topics,$item,function($messages) use($sourceOnly,$item) {
    check(json_decode($messages[1]['content'],true)['source_text']===$item['source_text'],'available source passed to scoring');
    return json_encode($sourceOnly,JSON_THROW_ON_ERROR);
});
check(isset($filtered['matches']['one']),'evidence from available source text');
$id=hash('sha256',$item['url']);
sps_digest_change(static function(&$state) use($topics,$item,$id) {
    $state['topics']=$topics;
    $state['items']=[$id=>$item+['published'=>[],'dismissed'=>false,'review'=>null]];
});
check(sps_digest_score_next($transport)===$item['title'] && sps_digest_score_next($transport)===null,'one review per revision');
$p=sps_ai_prompt('digest');
$q=sps_ai_prompt_save('digest','Учитывай только явные результаты.',$p['revision']);
check(sps_digest_score_next($transport)===$item['title'],'rescore after prompt update');
check(sps_digest_read()['items'][$id]['review']['prompt_revision']===$q['revision'],'record prompt revision');
reject(fn()=>sps_digest_moderate($id,'publish',['one'],'Заметка'),'catalog without approved news');
$newsDir=sps_module_data('newstape');
if (!is_dir($newsDir)) mkdir($newsDir,0700,true);
$row=array_fill(0,16,'');$row[0]='approved-fixture';$row[15]=$id;
file_put_contents($newsDir.'/list.dat',implode('^',$row)."\n");
sps_digest_moderate($id,'publish',['one'],'Заметка');
sps_ai_prompt_save('digest',null,$q['revision'],true);
check(sps_digest_score_next($transport)===null && sps_digest_read()['items'][$id]['published']===['one'],'published records stay untouched');
echo "OK: six detailed profiles, dispatch, revisions, rejection of malformed output, original source and RSS moderation.\n";
