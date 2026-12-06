<?php
// Updates to imported sources are distinct from editorial modifications.
// Manual selections, Telegram permissions and published records are immutable
// through this importer. No automatic replacement by lower-quality metadata.
function sps_digest_event_key(string $url): string {
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $p=parse_url($url);
    if (is_array($p) && in_array(strtolower($p['scheme'] ?? ''),['http','https'],true)
        && !isset($p['user']) && !isset($p['pass']) && in_array(strtolower($p['host'] ?? ''),['nelin.ru','www.nelin.ru'],true)
        && preg_match('~^/webinars/([a-zA-Z0-9_&-]+)/?$~D',rawurldecode($p['path'] ?? ''),$m))
        return 'https://nelin.ru/webinars/'.rawurlencode($m[1]);
    return rtrim(explode('#',$url,2)[0],'/');
}
function sps_digest_event_inactive(array $item,string $today): bool {
    if (($item['kind'] ?? '')!=='event') return false;
    return in_array($item['event_status'] ?? '',['cancelled','postponed'],true)
        || (($item['event_date'] ?? '')!=='' && $item['event_date']<$today);
}
function sps_digest_source_revision_fields(array $item): array {
    $fields=['title','excerpt','source_text','date','event_date','event_status','kind','retrieval'];
    $out=[];
    foreach ($fields as $field) $out[$field]=is_string($item[$field] ?? null)?$item[$field]:'';
    return $out;
}
function sps_digest_source_revision(array $item): string {
    return hash('sha256',json_encode(sps_digest_source_revision_fields($item),JSON_THROW_ON_ERROR));
}
// The existing generation fence is shared by source, editor and AI writes.
// A content hash alone cannot distinguish A -> B -> A while a request is running.
function sps_digest_source_refresh(array $old,array $entry,int $now,bool $allowRebind=false): array {
    $kind=$old['kind'] ?? '';$nextKind=$entry['kind'] ?? '';
    $automatic=['rss','json','page','crossref','event'];
    if (!in_array($kind,$automatic,true) || !in_array($nextKind,$automatic,true)
        || ($kind==='event')!==($nextKind==='event') || !empty($old['editor_confirmed']))
        return $old;
    if (!is_string($old['source'] ?? null) || !is_string($entry['source'] ?? null)) return $old;
    $rebind=$allowRebind && empty($old['dismissed']) && $old['source']!==$entry['source'];
    if (!$rebind && sps_digest_source_identity($old['source'])!==sps_digest_source_identity($entry['source'])) return $old;
    // The fallback must not replace an already imported primary publication.
    if (($entry['retrieval'] ?? '')==='crossref' && ($old['retrieval'] ?? '')!=='crossref') return $old;
    if (($entry['retrieval'] ?? '')==='pravo-rss' && ($old['retrieval'] ?? '')!=='pravo-rss') return $old;
    if ($kind==='event' && ($old['retrieval'] ?? '')==='json-ld' && ($entry['retrieval'] ?? '')!=='json-ld')
        return $old; // A plain card cannot clear a structured cancellation.
    if (trim((string)($entry['title'] ?? ''))==='') return $old;
    // Don't lose a known date or restore an inactive event without explicit evidence.
    if (($entry['date'] ?? '')==='') $entry['date']=$old['date'] ?? '';
    if ($kind==='event') {
        if (($entry['event_date'] ?? '')==='') $entry['event_date']=$old['event_date'] ?? '';
        if (!array_key_exists('event_status',$entry)) $entry['event_status']=$old['event_status'] ?? '';
    }
    // Do not replace meaningful source content with a title-only response.
    if ($kind!=='event' && trim((string)($old['source_text'] ?? ''))!=='' && trim((string)($entry['source_text'] ?? ''))==='') return $old;
    $next=$old;
    foreach (sps_digest_source_revision_fields($entry) as $key=>$value) {
        if (in_array($key,['event_date','event_status'],true) && $kind!=='event') continue;
        if ($key==='retrieval' && $value==='') unset($next[$key]);
        else $next[$key]=$value;
    }
    if ($rebind) {
        $next['source']=$entry['source'];
        $next['source_history']=array_values(array_unique(array_merge($old['source_history']??[],[$old['source']])));
    }
    if (!$rebind && sps_digest_source_revision($next)===sps_digest_source_revision($old)) return $old;
    $next['previous_source_revision']=sps_digest_source_revision($old);
    $next['source_changed_at']=$now;
    $next['ai_generation']=bin2hex(random_bytes(16));
    $next['review']=null;unset($next['draft']);
    // id, URL, added timestamp, note, dismissal and editor metadata stay intact.
    return $next;
}
