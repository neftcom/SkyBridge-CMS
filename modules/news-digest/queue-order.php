<?php
// Administrative queue order only. The thematic selection and public catalogs stay unchanged.
function sps_digest_sort_options(): array {
    return ['relevance'=>'По оценке ИИ, затем по поступлению',
        'newest'=>'По поступлению: сначала новые','oldest'=>'По поступлению: сначала старые'];
}
function sps_digest_sort_order($value): string {
    return is_string($value) && isset(sps_digest_sort_options()[$value])?$value:'relevance';
}
function sps_digest_sort_input($value): string {
    if (!is_string($value) || !isset(sps_digest_sort_options()[$value]))
        throw new InvalidArgumentException('Выберите допустимый порядок сортировки новостей.');
    return $value;
}
function sps_digest_queue_sort_key(array $item): array {
    return ['added'=>(int)($item['added']??0),'review'=>['matches'=>[['score'=>max(array_merge([0],array_column($item['review']['matches']??[],'score')))]]]];
}
function sps_digest_sort_queue(array $items,string $order): array {
    $order=sps_digest_sort_order($order);
    $best=static fn($item)=>max(array_merge([0],array_column($item['review']['matches'] ?? [],'score')));
    // PHP's stable sort preserves insertion order for equal keys; uasort keeps candidate IDs.
    uasort($items,static function($a,$b) use($order,$best) {
        $date=(int)($b['added'] ?? 0)<=>(int)($a['added'] ?? 0);
        return match($order) {
            'newest'=>$date,'oldest'=>-$date,default=>($best($b)<=>$best($a)) ?: $date
        };
    });
    return $items;
}
