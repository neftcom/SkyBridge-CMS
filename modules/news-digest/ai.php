<?php
require_once __DIR__.'/model.php';
require_once dirname(__DIR__).'/site-editor/model-client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';

function sps_digest_profile(array $topics,array $prompt): string {
    return hash('sha256',serialize([$topics,$prompt['revision']]));
}
function sps_digest_ai($topics,$item,$transport=null,$prompt=null) {
    if (!$topics) throw new RuntimeException('Сначала добавьте тему.');
    if (!sps_digest_ai_allowed($item)) throw new RuntimeException('Этот источник доступен только для ручного ознакомления.');
    $prompt ??= sps_ai_prompt('digest');
    $messages=[['role'=>'system','content'=>$prompt['text']],
        ['role'=>'user','content'=>json_encode(['topics'=>$topics,'title'=>$item['title'],'excerpt'=>$item['excerpt']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
    if (strlen($messages[1]['content'])>120000) throw new RuntimeException('Слишком большой набор критериев отбора.');
    $raw=($transport ?? 'sps_editor_model')($messages);
    $result=sps_ai_result_object($raw,['summary','matches']);
    $summary=sps_ai_result_text($result['summary'],1100,false);
    if (!is_array($result['matches']) || !array_is_list($result['matches']) || count($result['matches'])>count($topics))
        throw new RuntimeException('Недопустимый список тем.');
    $matches=[];
    foreach ($result['matches'] as $m) {
        if (!is_array($m) || count($m)!==3 || array_diff(['topic','score','reason'],array_keys($m))
            || !is_string($m['topic'] ?? null) || !isset($topics[$m['topic']]) || isset($matches[$m['topic']])
            || !is_int($m['score'] ?? null) || $m['score']<60 || $m['score']>100)
            throw new RuntimeException('Модель вернула недопустимую тему или оценку.');
        $matches[$m['topic']]=['score'=>$m['score'],'reason'=>sps_ai_result_text($m['reason'],420,false)];
    }
    uasort($matches,static fn($a,$b)=>$b['score']<=>$a['score']);
    return ['summary'=>$summary,'matches'=>$matches,'profile'=>sps_digest_profile($topics,$prompt),'prompt_revision'=>$prompt['revision']];
}
