<?php
// Independent CLI test of the actual pure library evidence contract.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/modules/text-library/ai-evidence.php';
$n=0;
function ok(bool $v,string $why): void {global $n;if(!$v)throw new RuntimeException($why);++$n;}
function refused(callable $f): void {try {$f();}catch(InvalidArgumentException|DomainException $e){ok(true,'rejected');return;}throw new RuntimeException('Unexpected acceptance');}
foreach(['я','漢','🙂',"e\u{0301}"] as $char) {
    for($i=7994;$i<=8006;++$i) {
        $text=str_repeat('a',$i).$char.str_repeat('Б',4010).$char;
        $page=1;$end=0;$joined='';
        do {$w=mod_text_library__ai_window($text,$page++);ok($w['start']===$end&&$w['end']>$end&&preg_match('//u',$w['text'])===1,'UTF-8 window boundary');$end=$w['end'];$joined.=$w['text'];}while($page<=$w['pages']);
        ok($joined===$text&&$end===strlen($text),'lossless paged text');
        refused(fn()=>mod_text_library__ai_window($text,$page));
    }
}
$reading=static fn(int $id,int $ed,int $rev,string $text,string $kind='translation')=>['section'=>['id'=>$id,'revision'=>3,'label'=>'Passage '.$id],'edition'=>['id'=>$ed,'revision'=>$rev,'title'=>'Edition '.$ed,'language'=>'ru','kind'=>$kind],'entry_revision'=>2,'citation'=>'E'.$ed.':'.$rev.'/S'.$id.':3/M2','relation'=>'partial','text'=>$text,'files'=>[['secret'=>'not included']]];
$r=[$reading(9,2,5,'Проверяемая цитата. Другой текст.'),$reading(10,3,1,'', 'witness'),$reading(11,4,1,'Unapproved'),$reading(12,5,2,'Stale grant')];
$g=[2=>['revision'=>5,'generation'=>str_repeat('a',32)],3=>['revision'=>1,'generation'=>str_repeat('b',32)],5=>['revision'=>1,'generation'=>str_repeat('c',32)]];
$o=mod_text_library__ai_options($r,$g);ok(array_keys($o)===[9],'grant, revision and text filter');
$t=['work'=>1,'edition'=>2,'section'=>9,'section_revision'=>3,'edition_revision'=>5,'entry_revision'=>2];
$c=mod_text_library__ai_context($t,1,$o,[9],1,$r);ok(count($c['materials'])===1&&!str_contains(json_encode($c),'secret'),'selected text only');
$v=mod_text_library__ai_validate(['supported'=>true,'answer'=>'Ответ','sources'=>[['id'=>9,'evidence'=>'Другой текст.']]],$c);
$q=$v['sources'][0];ok(substr($r[0]['text'],$q['quote_start'],$q['quote_end']-$q['quote_start'])===$q['evidence'],'exact byte anchor');
ok($q['edition_revision']===5&&$q['section_revision']===3&&$q['entry_revision']===2,'revision-bound citation');
foreach([[],[10],[11],[12],[9,9],['09'],['9999999999999999999999']] as $selection)refused(fn()=>mod_text_library__ai_selection($selection,$o));
foreach([['id'=>9,'evidence'=>'fabricated'],['id'=>11,'evidence'=>'Unapproved'],['id'=>'9','evidence'=>'Другой текст.'],['id'=>9,'evidence'=>''],['id'=>9,'evidence'=>'   ']] as $bad)refused(fn()=>mod_text_library__ai_validate(['supported'=>true,'answer'=>'Ответ','sources'=>[$bad]],$c));
refused(fn()=>mod_text_library__ai_validate(['supported'=>true,'answer'=>'Ответ','sources'=>[]],$c));
refused(fn()=>mod_text_library__ai_validate(['supported'=>false,'answer'=>'Unsupported but invented','sources'=>[]],$c));
ok(mod_text_library__ai_validate(['supported'=>false,'answer'=>'','sources'=>[]],$c)['supported']===false,'insufficient evidence');
$g[2]['generation']=str_repeat('d',32);$next=mod_text_library__ai_context($t,1,mod_text_library__ai_options($r,$g),[9],1,$r);ok($next['hash']!==$c['hash'],'new rights generation invalidates request');
$changed=$r;$changed[0]['text']='Changed';refused(fn()=>mod_text_library__ai_context($t,1,$o,[9],1,$changed));
refused(fn()=>mod_text_library__ai_context($t,1,$o,[9],2,$r));
echo "PASS: $n library AI evidence checks.\n";
