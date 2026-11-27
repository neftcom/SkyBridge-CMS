<?php
require_once __DIR__.'/ai.php';
require_once dirname(__DIR__,2).'/system/ai/illustrations.php';

function sps_digest_evidence(array $item): string {
    return hash('sha256',json_encode([$item['url'],$item['title'],$item['excerpt'],$item['source_text'] ?? '',$item['date'] ?? '',$item['review'] ?? null,$item['permission_revision'] ?? ''],JSON_THROW_ON_ERROR));
}
function sps_digest_draft_ai(array $item,$transport=null,$prompt=null): array {
    if (!sps_digest_ai_allowed($item)) throw new RuntimeException('Этот источник доступен только для ручного ознакомления.');
    $manual=sps_digest_manual($item);
    if (!$manual && !sps_digest_review_supported($item)) throw new RuntimeException('Материал не прошел строгий тематический отбор.');
    $prompt ??= sps_ai_prompt('digest-draft');
    $input=sps_digest_selection_input($item)+[
        'date'=>$item['date'] ?? '', 'source_url'=>$item['url'],'matches'=>$manual?[]:($item['review']['matches'] ?? []),'editor_selected'=>$manual,
        'source_context'=>sps_digest_source_context($item)];
    $options=sps_ai_illustrations('newstape');
    if ($options) $input['illustrations']=sps_ai_illustration_input($options);
    $raw=($transport ?? 'sps_editor_model')([['role'=>'system','content'=>$prompt['text']],
        ['role'=>'user','content'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]]);
    $limits=['title'=>240,'summary'=>600,'phrase'=>160,'seo_title'=>180,'description'=>360];
    $out=sps_ai_result_object($raw,array_merge(array_keys($limits),['paragraphs']),$options?['illustration_id']:[]);
    $coverTitle=strtolower(parse_url($item['source'] ?? '',PHP_URL_HOST) ?? '')==='regulation.gov.ru'?'Проект '.$item['title']:$item['title'];
    $illustration=sps_ai_illustration_pick('newstape',$options,array_key_exists('illustration_id',$out)?$out['illustration_id']:'',$coverTitle);
    $draft=[];
    foreach ($limits as $field=>$limit) {
        $draft[$field]=sps_ai_result_text($out[$field],$limit,false);
        if (str_contains($draft[$field],'^') || str_contains($draft[$field],'<||>'))
            throw new RuntimeException('Недопустимый разделитель в черновике.');
    }
    if (!is_array($out['paragraphs']) || !array_is_list($out['paragraphs']) || count($out['paragraphs'])<1 || count($out['paragraphs'])>12)
        throw new RuntimeException('Проверьте структуру черновика.');
    $draft['paragraphs']=array_map(static fn($p)=>sps_ai_result_text($p,1200,false),$out['paragraphs']);
    $draft['illustration_id']=$illustration['id'] ?? '';
    $draft['evidence']=sps_digest_evidence($item);
    $draft['prompt_revision']=$prompt['revision'];
    return $draft;
}
function sps_digest_draft_current(array $item,?array $state=null,?string $scoreProfile=null): bool {
    $state ??= sps_digest_read();
    if (sps_digest_filter_reason($item,$state)!=='' || !sps_digest_ai_allowed($item,$state) || empty($item['draft'])
        || !is_string($item['draft']['evidence'] ?? null)
        || !hash_equals($item['draft']['evidence'],sps_digest_evidence($item))
        || ($item['draft']['prompt_revision'] ?? '')!==sps_ai_prompt('digest-draft')['revision']) return false;
    if (sps_digest_manual($item)) return true;
    if (!sps_digest_review_supported($item)) return false;
    $scoreProfile ??= sps_digest_profile($state['topics'],sps_ai_prompt('digest'),$state);
    return ($item['review']['profile'] ?? '')===$scoreProfile;
}
function sps_digest_candidate_revision(array $item): string {
    return hash('sha256',json_encode([$item['draft'] ?? null,sps_digest_evidence($item),$item['dismissed'] ?? false],JSON_THROW_ON_ERROR));
}
function sps_digest_draft_next($transport=null,?string $target=null): ?string {
    $lock=sps_storage_lock(sps_digest_prepare().'/score.lock',true,false,true);
    try {
        $s=sps_digest_read();$already=sps_digest_published_news();
        $scoreProfile=sps_digest_profile($s['topics'],sps_ai_prompt('digest'),$s);
        $blocked=sps_digest_blocked($s,$already);
        $prompt=sps_ai_prompt('digest-draft');
        foreach ($s['items'] as $id=>$item) {
            if ($target!==null && $target!==$id) continue;
            if (isset($blocked[$id]) || sps_digest_filter_reason($item,$s)!=='' || !sps_digest_ai_allowed($item,$s) || isset($already[$id]) || $item['dismissed'] || $item['published'] ||
                (!sps_digest_manual($item) && (!sps_digest_review_supported($item) || ($item['review']['profile'] ?? '')!==$scoreProfile)) ||
                sps_digest_draft_current($item,$s,$scoreProfile)) continue;
            $sourceRevision=sps_digest_source_revision($item);
            $draft=sps_digest_draft_ai($item,$transport,$prompt);
            sps_digest_change(static function(&$now) use($id,$draft,$scoreProfile,$sourceRevision) {
                $item=$now['items'][$id] ?? null;
                if (!$item || $item['dismissed'] || $item['published'] || isset(sps_digest_published_news()[$id]))
                    throw new RuntimeException('Состояние материала изменилось. Черновик не сохранен.');
                if (sps_digest_filter_reason($item,$now)!=='' || isset(sps_digest_blocked($now,sps_digest_published_news())[$id]) || !sps_digest_ai_allowed($item,$now) || $draft['evidence']!==sps_digest_evidence($item)
                    || sps_digest_source_revision($item)!==$sourceRevision ||
                    (!sps_digest_manual($item) && sps_digest_profile($now['topics'],sps_ai_prompt('digest'),$now)!==$scoreProfile) ||
                    sps_ai_prompt('digest-draft')['revision']!==$draft['prompt_revision'])
                    throw new RuntimeException('Источник, темы или промт изменились. Повторите обработку.');
                $now['items'][$id]['draft']=$draft;
            });
            return $item['title'];
        }
        return null;
    }finally{fclose($lock);}
}
function sps_digest_ready_candidate($id,$state=null): array {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new RuntimeException('Неизвестный материал.');
    $state ??= sps_digest_read();
    $item=$state['items'][$id] ?? null;
    if (!$item || $item['dismissed'] || !empty($item['published']) || isset(sps_digest_published_news()[$id])
        || isset(sps_digest_blocked($state,sps_digest_published_news())[$id]) || !sps_digest_draft_current($item,$state))
        throw new RuntimeException('Черновик отсутствует или устарел. Подготовьте его заново.');
    return $item;
}
function sps_digest_manual_draft(string $id,$transport=null): array {
    $state=sps_digest_read();
    if (!preg_match('/^[a-f0-9]{64}$/D',$id) || !isset($state['items'][$id]) || !sps_digest_manual($state['items'][$id])
        || isset(sps_digest_published_news()[$id])) throw new RuntimeException('Материал редактора недоступен.');
    sps_digest_draft_next($transport,$id);
    return sps_digest_ready_candidate($id);
}
function sps_digest_draft_html(array $draft): string {
    return implode("\n",array_map(static fn($p)=>'<p>'.sps_news_h($p).'</p>',$draft['paragraphs']));
}

function sps_digest_draft_cover(array $item): string {
    $options=sps_ai_illustrations('newstape');
    $id=$item['draft']['illustration_id'] ?? '';
    if (!is_string($id) || !isset($options[$id])) $id='';
    $title=strtolower(parse_url($item['source'] ?? '',PHP_URL_HOST) ?? '')==='regulation.gov.ru'?'Проект '.$item['title']:$item['title'];
    return sps_ai_illustration_pick('newstape',$options,$id,$title)['path'] ?? '';
}
