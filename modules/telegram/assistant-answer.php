<?php
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
require_once dirname(__DIR__,2).'/system/core/api.php';

// The supported Telegram client language, then the site's default, then
// the common English fallback. Do not select locale from cookies/webhook URL.
function sps_assistant_locale(?string $language=null): string {
    $lang=cms_language_tag($language);
    if(in_array($lang,CMS_LOCALE_IDS,true)) return $lang;
    $default=cms_language_settings()['default'];
    return in_array($default,CMS_LOCALE_IDS,true)?$default:'en';
}
function sps_assistant_text(string $key,string $locale): string {
    return cms_mt('telegram','reply_'.$key,'',$locale);
}
function sps_assistant_links(array $results,array $ids=[],?string $language=null): string {
    if (!$ids) $ids=array_keys($results);
    $lines=[];
    foreach ($ids as $i) if (isset($results[$i])) $lines[]='• '.$results[$i]['title']."\n".$results[$i]['url'];
    return $lines?"\n\n".sps_assistant_text('sources',sps_assistant_locale($language))."\n".implode("\n",$lines):'';
}
function sps_assistant_private_text(string $text): bool {
    if (preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu',$text)) return true;
    preg_match_all('/(?<![\p{L}\p{N}])(?:\+\d|8(?=[\s(-]))[\d\s().-]{8,25}\d(?![\p{L}\p{N}])/u',$text,$matches);
    foreach ($matches[0] as $phone) {
        $digits=preg_replace('/\D/','',$phone);
        if (strlen($digits)>=10 && strlen($digits)<=15) return true;
    }
    return false;
}
function sps_assistant_ai_answer(string $question,array $results,callable $model,?string $language=null): ?array {
    if (!$results) return null;
    $sources=[];
    foreach ($results as $i=>$item) $sources[]=['id'=>$i,'title'=>$item['title'],'text'=>$item['text'],'kind'=>$item['kind']];
    $system=sps_ai_prompt('assistant',$language ?? 'auto')['text'];
    $raw=$model([['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode(['question'=>$question,'materials'=>$sources],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]]);
    if (!is_string($raw) || strlen($raw)>16000) return null;
    try {$v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);} catch(JsonException $e) {return null;}
    if (!is_array($v) || count($v)!==3 || ($v['supported'] ?? null)!==true || !is_string($v['answer'] ?? null)
        || !preg_match('/^.{1,1200}$/usD',$v['answer']) || preg_match('~https?://|www\.|<[^>]+>|\]\s*\(|[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]~iu',$v['answer'])
        || !is_array($v['sources'] ?? null) || !array_is_list($v['sources']) || !$v['sources']) return null;
    $ids=[];
    foreach ($v['sources'] as $source) {
        if (!is_array($source) || count($source)!==2) return null;
        $id=$source['id'] ?? null;$evidence=$source['evidence'] ?? null;
        if (!is_int($id) || !isset($results[$id]) || isset($ids[$id])
            || !is_string($evidence) || !preg_match('/^.{12,400}$/usD',$evidence)
            || preg_match_all('/[\p{L}\p{N}]+/u',$evidence)<2
            || (!str_contains($results[$id]['title'],$evidence) && !str_contains($results[$id]['text'],$evidence))) return null;
        $ids[$id]=$id;
    }
    $answer=trim($v['answer']);
    return $answer===''?null:['answer'=>$answer,'sources'=>array_values($ids)];
}
