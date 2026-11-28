<?php
require_once __DIR__.'/article.php';
require_once __DIR__.'/model-client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
require_once dirname(__DIR__,2).'/system/ai/illustrations.php';

function sps_article_suggest($source,$title,$kind,$model='sps_editor_model',?string $language=null) {
    if (!is_string($source) || !is_string($title) || strlen($source)>1000000 || strlen($title)>8000 || !preg_match('//u',$source.$title)) throw new RuntimeException('Проверьте размер и кодировку материала.');
    if (!in_array($kind,['newstape','scientific','jobs','page'],true)) throw new RuntimeException('Неизвестный тип материала.');
    if (preg_match('~<(?:script|style|iframe|html)\b|<\?~i',$source)) throw new RuntimeException('Для шаблонов с исполняемым кодом используйте ручное оформление.');
    $text=sps_article_plain($source);
    if ($text==='') throw new RuntimeException('Сначала добавьте текст статьи.');
    $blocks=sps_article_positions($source);$outline=[];
    foreach ($blocks as $i=>$b) {
        $cuts=[];
        foreach ($b['breaks'] as $j=>$pos) {
            $excerpt=sps_article_plain(substr($source,$pos,$b['end']-$pos));
            preg_match('/^.{0,36}/us',$excerpt,$m);
            $cuts[$j]=$m[0] ?? '';
        }
        $outline[]=['block'=>$i,'text'=>$b['text'],'cuts'=>$cuts,'paragraph'=>$b['p'],'joinsPrevious'=>$b['joins_previous']];
    }
    $prompt=sps_ai_prompt($kind,$language);
    $request=['kind'=>$kind,'title'=>$title,'article'=>$text,'blocks'=>$outline];
    $options=sps_ai_illustrations($kind);
    if ($options) $request['illustrations']=sps_ai_illustration_input($options);
    $response=$model([['role'=>'system','content'=>$prompt['text']],['role'=>'user','content'=>json_encode($request,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]]);
    $limits=['title'=>240,'summary'=>600,'phrase'=>160,'seo_title'=>180,'description'=>360];
    $out=sps_ai_result_object($response,array_merge(array_keys($limits),['ops']),$options?['illustration_id']:[]);
    $illustration=sps_ai_illustration_pick($kind,$options,array_key_exists('illustration_id',$out)?$out['illustration_id']:'',$title);
    $suggestions=[];
    foreach ($limits as $field=>$limit) {
        $suggestions[$field]=sps_ai_result_text($out[$field],$limit);
        if (str_contains($suggestions[$field],'^') || str_contains($suggestions[$field],'<||>'))
            throw new RuntimeException('ИИ вернул разделитель записи.');
    }
    $ops=$out['ops'];
    if (!is_array($ops) || !array_is_list($ops) || count($ops)>min(200,max(0,count($blocks)*4)))
        throw new RuntimeException('Недопустимое число операций оформления.');
    $seen=[];$ranges=[];$last=-1;
    foreach ($ops as $op) {
        if (!is_array($op) || !is_int($op['block'] ?? null) || $op['block']<$last)
            throw new RuntimeException('Неверный порядок операций.');
        $last=$op['block'];$type=$op['type'] ?? '';
        $keys=match($type) {
            'heading'=>['type','block','label'],'paragraph'=>['type','block','cut'],
            'list'=>['type','block','end'],default=>[]
        };
        if (!$keys || count($op)!==count($keys) || array_diff($keys,array_keys($op)))
            throw new RuntimeException('Неизвестные поля операции.');
        if ($type==='heading') sps_ai_result_text($op['label'],160,false);
        if ($type==='paragraph' && !is_int($op['cut'])) throw new RuntimeException('Недопустимая граница абзаца.');
        if ($type==='list' && !is_int($op['end'])) throw new RuntimeException('Недопустимая граница списка.');
        $key=$type.':'.$last.':'.($op['cut'] ?? '');
        if (isset($seen[$key])) throw new RuntimeException('Повтор операции.');
        $seen[$key]=true;
        if ($type==='list') $ranges[]=[$last,$op['end']];
    }
    $checked=sps_article_checked_ops($ops,$blocks);
    foreach ($checked as $op) foreach ($ranges as [$start,$end]) {
        if (($op['type']==='heading' && $op['block']>$start && $op['block']<=$end)
            || ($op['type']==='paragraph' && $op['block']>=$start && $op['block']<=$end))
            throw new RuntimeException('Операция нарушает границы списка.');
    }
    return ['fields'=>$suggestions,'hash'=>sps_article_hash($source),'ops'=>$checked,'illustration'=>$illustration,
        'prompt'=>['id'=>$kind,'revision'=>$prompt['revision'],'language'=>$prompt['language']]];
}
