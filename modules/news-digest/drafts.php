<?php
require_once __DIR__.'/ai.php';
require_once __DIR__.'/ai-execution.php';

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
    $raw=($transport ?? static fn(array $m)=>cms_ai_model('news-digest','draft',$m))([['role'=>'system','content'=>$prompt['text']],
        ['role'=>'user','content'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]]);
    $limits=['title'=>240,'summary'=>600,'phrase'=>160,'seo_title'=>180,'description'=>360];
    $out=sps_ai_result_object($raw,array_merge(array_keys($limits),['paragraphs']));
    $draft=[];
    foreach ($limits as $field=>$limit) {
        $draft[$field]=sps_ai_result_text($out[$field],$limit,false);
        // The generic content store has no legacy delimiter restrictions.
    }
    if (!is_array($out['paragraphs']) || !array_is_list($out['paragraphs']) || count($out['paragraphs'])<1 || count($out['paragraphs'])>12)
        throw new RuntimeException('Проверьте структуру черновика.');
    $draft['paragraphs']=array_map(static fn($p)=>sps_ai_result_text($p,1200,false),$out['paragraphs']);
    $draft['evidence']=sps_digest_evidence($item);
    $draft['prompt_revision']=$prompt['revision'];
    return $draft;
}
function sps_digest_draft_current(array $item,?array $state=null,?string $scoreProfile=null,?string $draftRevision=null): bool {
    $state ??= sps_digest_header();
    if (sps_digest_filter_issue($item,$state)!==null || !sps_digest_ai_allowed($item,$state) || empty($item['draft'])
        || !is_string($item['draft']['evidence'] ?? null)
        || !hash_equals($item['draft']['evidence'],sps_digest_evidence($item))
        || ($item['draft']['prompt_revision'] ?? '')!==($draftRevision??sps_ai_prompt('digest-draft')['revision'])) return false;
    if (sps_digest_manual($item)) return true;
    if (!sps_digest_review_supported($item)) return false;
    $scoreProfile ??= sps_digest_profile($state['topics'],sps_ai_prompt('digest'),$state);
    return ($item['review']['profile'] ?? '')===$scoreProfile;
}
function sps_digest_candidate_revision(array $item,string $mode='ai'): string {
    if (!in_array($mode,['ai','source'],true)) throw new InvalidArgumentException('Unknown transfer mode.');
    return hash('sha256',json_encode([$mode,$mode==='ai'?($item['draft']??null):null,sps_digest_evidence($item),
        sps_digest_source_revision($item),$item['url']??'',$item['source']??'',$item['permission_revision']??'',$item['dismissed']??false,$item['ai_generation']??null],JSON_THROW_ON_ERROR));
}
function sps_digest_source_ready(array $item,array $state): bool {
    if (!empty($item['dismissed'])||sps_digest_filter_issue($item,$state)!==null||
        sps_digest_event_inactive($item,date('Y-m-d'))) return false;
    if (str_starts_with((string)($item['kind']??''),'telegram')) return sps_digest_ai_allowed($item,$state);
    foreach(['url','source','submitted_url'] as $key) if (sps_digest_telegram_url($item[$key]??'')) return false;
    return is_string($item['title']??null)&&trim($item['title'])!=='';
}
function sps_digest_draft_next($transport=null,?string $target=null): ?string {
    return sps_digest_ai_next('draft',$transport,$target);
}
function sps_digest_ready_candidate($id,$state=null,?array $context=null): array {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new RuntimeException('Неизвестный материал.');
    if($state===null) {$snapshot=sps_digest_candidate_snapshot(cms_db(),$id);$state=$snapshot['state'];$context=$snapshot['context'];}
    $item=$state['items'][$id]??null;$context??=sps_digest_queue_context(cms_db(),$state);
    if (!$item || $item['dismissed'] || isset($context['receipts'][$id])
        || isset($context['blocked'][$id]) || !sps_digest_draft_current($item,$state))
        throw new RuntimeException('Черновик отсутствует или устарел. Подготовьте его заново.');
    return $item;
}
function sps_digest_manual_draft(string $id,$transport=null): array {
    cms_content_import_hash($id);$snapshot=sps_digest_candidate_snapshot(cms_db(),$id);$state=$snapshot['state'];
    if (!isset($state['items'][$id])||!sps_digest_manual($state['items'][$id])||isset($snapshot['context']['receipts'][$id])) throw new RuntimeException('Материал редактора недоступен.');
    sps_digest_draft_next($transport,$id);
    return sps_digest_ready_candidate($id);
}

