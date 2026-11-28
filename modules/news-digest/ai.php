<?php
require_once __DIR__.'/model.php';
require_once __DIR__.'/relevance.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/model-client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';

function sps_digest_profile(array $topics,array $prompt,?array $state=null): string {
    return hash('sha256',serialize(['source-evidence-v3',$topics,$prompt['revision'],sps_digest_policy_revision($state ?? [])]));
}
function sps_digest_ai($topics,$item,$transport=null,$prompt=null,?array $state=null) {
    if (!$topics) throw new RuntimeException('Сначала добавьте тему.');
    if (!sps_digest_ai_allowed($item)) throw new RuntimeException('Этот источник доступен только для ручного ознакомления.');
    $prompt ??= sps_ai_prompt('digest');
    if ($state!==null && sps_digest_filter_reason($item,$state)!=='') throw new RuntimeException('Материал исключен настройками поиска.');
    $source=sps_digest_selection_input($item);
    $context=sps_digest_source_context($item);
    $disabled=array_values(array_intersect_key(sps_digest_sections_labels(),array_filter(sps_digest_policy($state ?? [])['sections'],static fn($v)=>!$v)));
    $messages=[['role'=>'system','content'=>$prompt['text']."\nНе предлагай материалы, основной предмет которых входит в отключенные разделы. При таком предмете верни matches=[]."],
        ['role'=>'user','content'=>json_encode(['topics'=>$topics,'disabled_sections'=>$disabled,'source_context'=>$context]+$source,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
    if (strlen($messages[1]['content'])>120000) throw new RuntimeException('Слишком большой набор критериев отбора.');
    $raw=($transport ?? static fn(array $m)=>cms_ai_model('news-digest','selection',$m))($messages);
    $result=sps_ai_result_object($raw,['summary','matches']);
    $summary=sps_ai_result_text($result['summary'],1100,false);
    if (!is_array($result['matches']) || !array_is_list($result['matches']) || count($result['matches'])>count($topics))
        throw new RuntimeException('Недопустимый список тем.');
    $matches=[];$excluded=[];$seen=[];
    foreach ($result['matches'] as $m) {
        if (!is_array($m) || count($m)!==4 || array_diff(['topic','score','reason','evidence'],array_keys($m))
            || !is_string($m['topic'] ?? null) || !isset($topics[$m['topic']]) || isset($seen[$m['topic']])
            || !is_int($m['score'] ?? null) || $m['score']<60 || $m['score']>100)
            throw new RuntimeException('Модель вернула недопустимую тему или оценку.');
        $id=$m['topic'];$seen[$id]=true;
        $reason=sps_ai_result_text($m['reason'],420,false);
        $evidence=sps_ai_result_text($m['evidence'],500,false);
        if ($m['score']<SPS_DIGEST_MIN_RELEVANCE) {
            $excluded[$id]='Оценка ниже порога '.SPS_DIGEST_MIN_RELEVANCE.'/100.';continue;
        }
        if (!sps_digest_evidence_supported($source,$evidence)) {
            $excluded[$id]='Нет проверяемого дословного подтверждения в источнике.';continue;
        }
        $matches[$id]=['score'=>$m['score'],'reason'=>$reason,'evidence'=>$evidence];
    }
    uasort($matches,static fn($a,$b)=>$b['score']<=>$a['score']);
    return ['summary'=>$summary,'matches'=>$matches,'excluded'=>$excluded,'profile'=>sps_digest_profile($topics,$prompt,$state),'prompt_revision'=>$prompt['revision']];
}
