<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-query.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Invalid projected field model.');++$n;}
$public='c-'.str_repeat('a',32);$hidden='c-'.str_repeat('b',32);$other='c-'.str_repeat('c',32);
$fields=['link'=>['field_key'=>'link','field_type'=>'reference','value'=>$hidden],
    'links'=>['field_key'=>'links','field_type'=>'references','value'=>"$hidden\n$other\n$public"],
    'choice'=>['field_key'=>'choice','field_type'=>'choices','value'=>'a\nb','choice_labels'=>['Alpha','Beta']],
    'text'=>['field_key'=>'text','field_type'=>'text','value'=>'Text']];
$ids=[];$resolve=static function($id) use(&$ids,$hidden,$public) {
    $ids[]=$id;return $id===$hidden?null:['href'=>$id===$public?'/one':'/two','title'=>$id===$public?'First':'Second'];
};
$model=cms_content_project_fields($fields,'*',$resolve);
ck(!isset($model['link'])&&$model['links']['value']==="Second\nFirst");
ck($model['links']['links']===[['href'=>'/two','title'=>'Second'],['href'=>'/one','title'=>'First']]);
ck(!str_contains(json_encode($model),$hidden));
ck($model['choice']['value']==='Alpha, Beta'&&!isset($model['choice']['choice_labels']));
ck($ids===[$hidden,$hidden,$other,$public]);
$ids=[];$model=cms_content_project_fields($fields,'text',$resolve);
ck(array_keys($model)===['text']&&$ids===[]);
$ids=[];ck(cms_content_project_fields($fields,'-', $resolve)===[]&&$ids===[]);
ck(cms_content_project_fields($fields,'*',static fn($id)=>null)['text']['value']==='Text');
echo "PASS: $n field projection checks (authorized link resolver, hidden targets, order and choices).\n";
