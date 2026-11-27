<?php
// Uses the same temporary CMS fixture and helpers as the publication regression.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/modules/news-digest/actions.php';
require_once $source.'/modules/contact-inbox/delivery.php';

$feed='https://journal.example.org/rss';
$article='https://journal.example.org/paper';
$slug='quality';
$settings=['sources'=>$feed,'topics'=>[
    ['id'=>$slug,'name'=>'Качество','criteria'=>'Контроль качества материалов'],
    ['id'=>'monitoring','name'=>'Мониторинг','criteria'=>'Мониторинг объектов']]];
// Generic editorial fixtures intentionally test the downstream AI pipeline, not the default company keyword list.
sps_digest_save_policy(['sections'=>array_keys(sps_digest_sections_labels()),'include_words'=>'','exclude_words'=>'']);
check(sps_digest_read()['sort_order']==='relevance','legacy queue preference defaults to relevance');
sps_digest_settings($settings+['sort_order'=>'oldest']);
check(sps_digest_read()['sort_order']==='oldest','queue preference saved');
sps_digest_settings($settings);
check(sps_digest_read()['sort_order']==='oldest','legacy form preserves preference');
try {sps_digest_settings($settings+['sort_order'=>[]]);throw new LogicException('invalid sorting accepted');}
catch (InvalidArgumentException $expected) {}
check(sps_digest_read()['sort_order']==='oldest','invalid preference leaves state unchanged');
sps_digest_settings($settings+['sort_order'=>'relevance']);
$rss='<rss><channel><item><link>'.$article.'#section</link><title>Новый метод контроля</title><description>Полевое исследование.</description></item></channel></rss>';
$atom='<feed xmlns="http://www.w3.org/2005/Atom"><entry><link rel="alternate" href="'.$article.'"/><title>Заметка</title></entry></feed>';
$rdf='<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://purl.org/rss/1.0/"><item><title>Заметка</title><link>'.$article.'</link></item></rdf:RDF>';
foreach ([$atom,$rdf] as $xml) check(sps_digest_parse($xml,$feed)[0]['url']===$article,'Atom/RDF entry');
check(sps_digest_refresh($feed,fn()=>$rss)===1 && sps_digest_refresh($feed,fn()=>$atom)===0,'feed duplicate');
$cid=hash('sha256',$article);
check(sps_digest_catalogs(sps_digest_read())===[],'pending item hidden');
$score=static function($messages) use($slug) {
    $request=json_decode($messages[1]['content'],true);
    check(isset($request['topics'][$slug]) && $request['excerpt']==='Полевое исследование.','configured criteria and excerpt');
    return json_encode(['summary'=>'Описание для редактора','matches'=>[['topic'=>$slug,'score'=>94,'reason'=>'Есть полевое исследование.','evidence'=>'Полевое исследование.']]]);
};
check(sps_digest_score_next($score)==='Новый метод контроля' && sps_digest_score_next($score)===null,'rate once');
check(!in_array('https://example.test/news/topics',urls(),true),'rating alone does not publish');
try {sps_digest_moderate($cid,'publish',[$slug],'До согласования');throw new LogicException('Unapproved catalog accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'согласуйте'),'catalog approval gate');}
$draft=static fn()=>json_encode(['title'=>'Метод контроля','summary'=>'Полевое исследование.',
    'paragraphs'=>['В источнике описано полевое исследование.'],'phrase'=>'метод контроля','seo_title'=>'Метод контроля',
    'description'=>'Полевое исследование.'],JSON_UNESCAPED_UNICODE);
check(sps_digest_draft_next($draft)==='Новый метод контроля','prepare draft');
$candidate=sps_digest_ready_candidate($cid);
$approval=['candidate_approved'=>'1','rss_candidate_revision'=>sps_digest_candidate_revision($candidate)];


$file=DR.'/data/modules/newstape/list.dat';
$rows=static fn()=>file($file,FILE_IGNORE_NEW_LINES);
$target=explode('^',$rows()[0]);$ref=sps_news_ref($target);
$links=json_encode([['ref'=>$ref],['url'=>$article,'title'=>'Журнал'],['ref'=>$ref]]);
$fields[0]='related-story';
try {sps_news_save(null,$fields[0],implode('^',$fields),'История',$links,$cid);throw new LogicException('Unapproved news accepted');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'согласование'),'explicit approval gate');}
sps_news_save(null,$fields[0],implode('^',$fields),'История',$links,$cid,$approval);
sps_digest_moderate($cid,'publish',[$slug,'monitoring'],'Заметка редактора');
check(count(sps_digest_catalogs(sps_digest_read()))===2 && str_contains(sps_digest_catalog_html('news',$slug,sps_digest_read()),'Заметка редактора'),'moderated catalogs');
$catalogState=sps_digest_read();
check(sps_digest_catalogs($catalogState,[])===[],'topic flags without publication receipt are not public');
$receipt=sps_digest_published_news();
$articleFile=sps_data_path('modules/newstape/txt-'.$receipt[$cid].'.dat');
rename($articleFile,$articleFile.'.old');
try {check(sps_digest_catalogs($catalogState,$receipt)===[],'missing publication body suppresses stale catalog entry');}
finally {rename($articleFile.'.old',$articleFile);}
check(in_array('https://example.test/news/topics/quality',urls(),true),'catalog sitemap');
sps_digest_moderate($cid,'return');
check(!in_array('https://example.test/news/topics/quality',urls(),true),'withdraw catalog');

$lines=$rows();$story=explode('^',end($lines));
check(count(sps_news_related($story))===2 && $story[15]===$cid,'ordered deduplicated links with provenance');
$old=$target[0];$target[0]='renamed-target';$target[1]='Новое название';
sps_news_save($old,$target[0],implode('^',$target),'Описание');
$html=sps_news_related_html($story,sps_news_index($rows()),'news');
check(str_contains($html,'?id-news=renamed-target') && strpos($html,'Новое название')<strpos($html,'Журнал'),'link follows rename');
try {
    $fields[0]='duplicate-story';sps_news_save(null,$fields[0],implode('^',$fields),'Еще один',$links,$cid);
    throw new LogicException('duplicate conversion accepted');
} catch(RuntimeException $e) {check(str_contains($e->getMessage(),'уже создана'),'duplicate from RSS');}

putenv('SPS_MAX_BOT_TOKEN=fixture');
$maxApi=static function($method,$route,$body=null) {
    return match ($route) {
        '/chats/-77'=>['ok'=>true,'result'=>['chat_id'=>-77,'status'=>'active','type'=>'channel']],
        '/chats/-77/members/me'=>['ok'=>true,'result'=>['is_admin'=>true,'permissions'=>['write']]],
        '/messages?chat_id=-77','/messages?user_id=11&disable_link_preview=true'=>['ok'=>true,'result'=>['message'=>['body'=>['mid'=>'msg-1']]]],
        default=>throw new LogicException('Unexpected MAX API route '.$route)
    };
};
check(sps_max_connected('-77',$maxApi)==='-77','MAX channel permissions');
check(sps_max_send('user:11','Письмо',false,$maxApi)['result']['message_id']==='msg-1','direct MAX message');
sps_tg_write(sps_tg_dir('max').'/settings.dat',['channel'=>'-77','auto'=>true]);
$posts=0;
$maxTransport=static function($method,$params) use (&$posts,$maxApi) {
    ++$posts;check(str_contains($params['text'],'/news?id-news=test-record'),'MAX news permalink');
    return sps_max_send($params['chat_id'],$params['text'],true,$maxApi);
};
sps_tg_publish($id,$maxTransport,'max');sps_tg_publish($id,$maxTransport,'max');
check($posts===1 && sps_tg_settings()['channel']==='-1005678','independent channel receipts');

$before=explode('^',array_values(array_filter($rows(),static fn($l)=>str_starts_with($l,$id.'^')))[0]);
$before[0]='renamed-after-posting';sps_news_save($id,$before[0],implode('^',$before),'Текст');
check(sps_tg_publish($before[0],$maxTransport,'max')==='Уже опубликовано.' && $posts===1,'no repost after renaming news');
$email='office@example.test';
sps_contact_configure(['enabled'=>array_fill_keys(['mail','telegram','max'],'on'),
    'to'=>['telegram'=>'-88','max'=>'user:11'],
    'public_url'=>['telegram'=>'https://t.me/example','max'=>'https://max.ru/example']],$email,
    fn()=>['ok'=>true,'result'=>['id'=>-88,'type'=>'group']],fn()=>['ok'=>true,'result'=>['user_id'=>7]]);
check(sps_contact_choose(sps_contact_settings(),'telegram')==='telegram' && sps_contact_choose(sps_contact_settings(),'invalid')==='','contact choice');
check(str_contains(sps_contact_public_links(),'https://max.ru/example') && !str_contains(sps_contact_public_links(),'user:11'),'private/public recipients');
$record=sps_contact_record(str_repeat('А',1800).'Конец','sender@example.test',sps_contact_settings(),$email);
$rid=bin2hex(random_bytes(16));$path=sps_contact_dir().'/'.$rid.'.dat';sps_tg_write($path,$record);
$deliveries=['mail'=>[],'telegram'=>[],'max'=>[]];
$transport=static function($key,$to,$text,$reply) use (&$deliveries,$email) {
    check($to===['mail'=>$email,'telegram'=>'-88','max'=>'user:11'][$key] && $reply==='sender@example.test','address routing');
    $deliveries[$key][]=$text;
    if ($key==='max' && count($deliveries[$key])===1) throw new RuntimeException('lost acknowledgement');
    return !($key==='mail' && count($deliveries[$key])===1);
};
check(!sps_contact_process($rid,$email,'retry','',$transport),'partial delivery kept');
$r=sps_contact_read($path,$email);
check($r['targets']['mail']['state']==='failed' && $r['targets']['telegram']['state']==='sent' && $r['targets']['max']['state']==='sending','independent states');
check(!sps_contact_process($rid,$email,'retry','',$transport) && count($deliveries['max'])===1 && count($deliveries['telegram'])===2,'selective retry');
sps_contact_read($path,$email,$revision);
check(sps_contact_process($rid,$email,'found','max',$transport,$revision) && !file_exists($path),'reconcile and finish');
check(implode('',$deliveries['max'])===$record['body'] && implode('',$deliveries['telegram'])===$record['body'],'whole text without duplicates');
file_put_contents($path,"Имя: Архив\nОбратный email: old@example.test\n\nСообщение");
$legacy=sps_contact_read($path,$email);
check(array_keys($legacy['targets'])===['mail'] && $legacy['reply']==='old@example.test','legacy pending mail');
// A lost delivery response followed by a second ambiguous attempt has the
// same part number. Its revision must still be different.
$id=bin2hex(random_bytes(16));$file=sps_contact_dir().'/'.$id.'.dat';
$onlyMax=sps_contact_record(str_repeat('a',1800).'end','sender@example.test',['max'=>['enabled'=>true,'to'=>'user:11']],$email);
sps_contact_enqueue(sps_contact_dir(),$id,$onlyMax);
$attempts=0;$unknown=static function() use (&$attempts) {++$attempts;throw new RuntimeException('Lost receipt');};
check(!sps_contact_process($id,$email,'retry','',$unknown),'uncertain delivery');
$first=sps_contact_read($file,$email,$oldRevision);
check(!sps_contact_process($id,$email,'missing','max',$unknown,$oldRevision),'uncertain repeat');
$second=sps_contact_read($file,$email,$newRevision);
check($first['targets']['max']['next']===0 && $second['targets']['max']['next']===0 && $oldRevision!==$newRevision,'attempt identity changes');
foreach (['found','missing','handled','retry'] as $action) {
    try {sps_contact_process($id,$email,$action,'max',$unknown,$oldRevision);throw new LogicException('Stale decision accepted');}
    catch (DomainException $expected) {check(true,'stale '.$action.' rejected');}
}
check($attempts===2 && hash_file('sha256',$file)===$newRevision,'no stale transmission or deletion');
check(sps_contact_process($id,$email,'found','max',static fn()=>true,$newRevision),'current confirmation');
check(!file_exists($file),'delivery removed only after completion');
foreach (['{','[]','broken',json_encode(array_replace($onlyMax,['targets'=>['unknown'=>['to'=>'x','next'=>0,'state'=>'ready']]])),
    json_encode(array_replace($onlyMax,['targets'=>['max'=>['to'=>'user:11','next'=>3,'state'=>'sending']]]))] as $broken) {
    file_put_contents($file,$broken);
    try {sps_contact_process($id,$email,'retry','',$unknown);throw new LogicException('Corrupt receipt accepted');}
    catch (RuntimeException|JsonException $expected) {check(true,'corrupt receipt refused');}
    check(file_get_contents($file)===$broken,'corrupt receipt preserved');
}
unlink($file);
echo "OK: related links, RSS/Atom/RDF, AI review, thematic catalogs, MAX, multichannel contacts.\n";
