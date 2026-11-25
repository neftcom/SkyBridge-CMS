<?php
// Strict automatic selection. The language model determines semantic relevance;
// the server independently checks the threshold and that cited evidence exists.
const SPS_DIGEST_MIN_RELEVANCE=85;
function sps_digest_selection_input(array $item): array {
    $out=[];
    foreach (['title','excerpt','source_text'] as $field) {
        $value=$item[$field] ?? '';
        $out[$field]=is_string($value)?$value:'';
    }
    return $out;
}
function sps_digest_evidence_supported(array $source,$evidence): bool {
    if (!is_string($evidence) || !preg_match('/^.{12,500}$/usD',$evidence)
        || preg_match('/[\x00-\x1f\x7f]/',$evidence) || preg_match_all('/[\p{L}\p{N}]+/u',$evidence)<2)
        return false;
    foreach (['title','excerpt','source_text'] as $field) {
        $text=$source[$field] ?? '';
        if (is_string($text) && str_contains($text,$evidence)) return true;
    }
    return false;
}
function sps_digest_review_supported(array $item): bool {
    $matches=$item['review']['matches'] ?? [];
    if (!is_array($matches) || !$matches) return false;
    $source=sps_digest_selection_input($item);
    foreach ($matches as $match) {
        if (!is_array($match) || !is_int($match['score'] ?? null)
            || $match['score']<SPS_DIGEST_MIN_RELEVANCE || $match['score']>100
            || !sps_digest_evidence_supported($source,$match['evidence'] ?? null)) return false;
    }
    return true;
}
