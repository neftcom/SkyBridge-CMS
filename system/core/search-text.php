<?php
require_once __DIR__.'/search-unicode.php';
// Common text projection and normalization; no public provider or ACL dependency.
function sps_search_plain(string $html): string {
    $html=preg_replace('~<!--.*?-->|<(?:script|style|template)\b[^>]*>.*?</(?:script|style|template)\s*>~is','',$html) ?? '';
    $html=preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|td|th|h[1-6]|summary|figcaption))>~i',' ',$html) ?? '';
    return trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
}
function sps_search_fold(string $text): string {return cms_search_unicode_fold($text);}
function sps_search_terms($query): array {
    if (!is_string($query) || strlen($query)>480 || !preg_match('//u',$query) || preg_match('/[\x00-\x1f\x7f]/',$query))
        throw new InvalidArgumentException('Введите корректный поисковый запрос (до 120 символов).');
    if (preg_match('/^.{121}/us',$query)) throw new InvalidArgumentException('Запрос слишком длинный.');
    preg_match_all('/[\p{L}\p{N}\p{M}]+/u',sps_search_fold($query),$m);
    $terms=array_values(array_unique($m[0]));
    if (count($terms)>8) throw new InvalidArgumentException('Используйте не более восьми слов в запросе.');
    return $terms;
}
function sps_search_excerpt(string $text,array $terms): string {
    return sps_search_excerpt_folded($text,sps_search_fold($text),$terms);
}
function sps_search_excerpt_folded(string $text,string $fold,array $terms): string {
    $at=null;
    foreach ($terms as $term) {
        $pos=strpos($fold,$term);
        if ($pos!==false && ($at===null || $pos<$at)) $at=$pos;
    }
    return sps_search_excerpt_at($text,$at);
}
function sps_search_excerpt_at(string $text,?int $at): string {
    $at=$at===null?0:cms_search_original_offset($text,$at);
    $start=max(0,$at-100);
    while ($start>0 && (ord($text[$start])&0xc0)===0x80) --$start;
    $tail=substr($text,$start);
    if (!preg_match('/^.{0,230}/us',$tail,$m)) return '';
    return ($start>0?'… ':'').$m[0].(strlen($tail)>strlen($m[0])?' …':'');
}
function cms_search_word_spacing(string $folded): string {
    return trim(preg_replace('/[^\p{L}\p{N}\p{M}]+/u',' ',$folded)??'');
}
function cms_search_title_fold(string $text): string {
    return sps_search_fold($text);
}

// Reusable, lossless candidate selection for the common substring matcher.
// Store only distinct 1/2/3-character grams within search words. Prefix keys
// so numeric grams never become PHP integer array keys.
function cms_search_index_grams(string $text,int $width=3,bool $all=true): array {
    if($width<1||$width>3) throw new InvalidArgumentException('Invalid index gram width.');
    $fold=sps_search_fold($text);$previous=[];$end=0;$offset=0;$out=[];
    while(preg_match('/[\p{L}\p{N}\p{M}]/u',$fold,$m,PREG_OFFSET_CAPTURE,$offset)===1) {
        [$char,$at]=$m[0];
        if($at!==$end) $previous=[];
        $previous[]=$char;if(count($previous)>$width) array_shift($previous);
        $offset=$end=$at+strlen($char);
        if($all) for($n=1;$n<=count($previous);++$n) $out['g:'.implode('',array_slice($previous,-$n))]=true;
        elseif(count($previous)===$width) $out['g:'.implode('',$previous)]=true;
    }
    return array_keys($out);
}
function cms_search_index_query_grams(array $terms): array {
    $out=[];
    foreach($terms as $term) {
        $length=preg_match_all('/./us',$term);
        if(!$length) throw new InvalidArgumentException('Empty index term.');
        foreach(cms_search_index_grams($term,min($length,3),false) as $gram) $out[$gram]=true;
    }
    return array_keys($out);
}

// Necessary indexed candidates for the literal title substring matcher.
// Words can be separated by punctuation in the needle. The postings only
// narrow candidates; the exact folded substring still has to be verified
// within one title/translation/identity. No grams means an unfiltered scan.
function cms_search_title_candidate_grams(string $query): array {
    preg_match_all('/[\p{L}\p{N}\p{M}]+/u',cms_search_title_fold($query),$parts);
    return cms_search_index_query_grams(array_values(array_unique($parts[0])));
}
