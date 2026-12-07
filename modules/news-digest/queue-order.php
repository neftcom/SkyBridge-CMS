<?php
// Administrative queue order only. The thematic selection and public catalogs stay unchanged.
function sps_digest_sort_keys(): array {return ['relevance','newest','oldest'];}
function sps_digest_sort_options(?string $locale=null): array {
    require_once dirname(__DIR__,2).'/system/core/locale.php';
    $locale??=cms_ui_locale();$out=[];
    foreach(sps_digest_sort_keys() as $key) $out[$key]=cms_mt('news-digest','sort_'.$key,'',$locale);
    return $out;
}
function sps_digest_sort_order($value): string {
    return is_string($value) && in_array($value,sps_digest_sort_keys(),true)?$value:'relevance';
}
function sps_digest_sort_input($value): string {
    if (!is_string($value) || !in_array($value,sps_digest_sort_keys(),true))
        throw new InvalidArgumentException('Invalid digest queue order.');
    return $value;
}
function sps_digest_queue_sort_key(array $item): array {
    return ['added'=>(int)($item['added']??0),'score'=>max(array_merge([0],array_column($item['review']['matches']??[],'score')))];
}
function sps_digest_sort_queue_keys(array $keys,string $order): array {
    $order=sps_digest_sort_order($order);
    // Stable sort preserves original insertion order for identical keys.
    // Review scores are computed once per candidate, not on every comparison.
    uasort($keys,static function($a,$b) use($order) {
        $date=$b['added']<=>$a['added'];
        return match($order) {
            'newest'=>$date,'oldest'=>-$date,default=>($b['score']<=>$a['score']) ?: $date
        };
    });
    return $keys;
}
function sps_digest_sort_queue(array $items,string $order): array {
    $keys=sps_digest_sort_queue_keys(array_map('sps_digest_queue_sort_key',$items),$order);
    $out=[];foreach($keys as $id=>$key) $out[$id]=$items[$id];
    return $out;
}
