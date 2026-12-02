<?php
// Search current public data, not history or drafts. The adapter supplies only
// visible records. No database, network request or PDF processing in HTTP.
require_once __DIR__.'/core/module-catalog.php';
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/core/search-policy.php';
function sps_search_kinds(): array {
    $locale=defined('DR')?cms_locale():'ru';
    $out=['all'=>cms_t('j0452',$locale),'page'=>cms_t('j0404',$locale),'document'=>cms_t('j0275',$locale)];
    // A site default of off can still be overridden by a structure. Only a
    // prohibition removes that vocabulary from the common search selector.
    $policy=array_filter(cms_function_policy(),static fn($mode)=>$mode==='deny');
    foreach(cms_search_registry() as $id=>$cap) {
        if ($id!=='@content'&&class_exists('Module')&&defined('DR')&&!cms_presentation_provider_ready($id)) continue;
        foreach(cms_search_project_types($id,$cap['types'],$cap['files'],[],$policy) as $kind=>$type)
            if (!isset($out[$kind])) $out[$kind]=cms_tool_label($id,$type['label'],$kind,$locale);
    }
    return $out;
}
function sps_search_plain(string $html): string {
    $html=preg_replace('~<!--.*?-->|<(?:script|style|template)\b[^>]*>.*?</(?:script|style|template)\s*>~is','',$html) ?? '';
    $html=preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|td|th|h[1-6]|summary|figcaption))>~i',' ',$html) ?? '';
    return trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
}
function sps_search_fold(string $text): string {
    // Preserve byte offsets for supported Cyrillic and Latin alphabets even without mbstring.
    static $map=null;
    $map ??= array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯёІЎÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞŸŒŠŽ',-1,PREG_SPLIT_NO_EMPTY),
        preg_split('//u','абвгдеежзийклмнопрстуфхцчшщъыьэюяеіўàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿœšž',-1,PREG_SPLIT_NO_EMPTY));
    return strtolower(strtr($text,$map));
}
function sps_search_terms($query): array {
    if (!is_string($query) || strlen($query)>480 || !preg_match('//u',$query) || preg_match('/[\x00-\x1f\x7f]/',$query))
        throw new InvalidArgumentException('Введите корректный поисковый запрос (до 120 символов).');
    if (preg_match('/^.{121}/us',$query)) throw new InvalidArgumentException('Запрос слишком длинный.');
    preg_match_all('/[\p{L}\p{N}]+/u',sps_search_fold($query),$m);
    $terms=array_values(array_unique($m[0]));
    if (count($terms)>8) throw new InvalidArgumentException('Используйте не более восьми слов в запросе.');
    return $terms;
}
function sps_search_excerpt(string $text,array $terms): string {
    $fold=sps_search_fold($text);$at=null;
    foreach ($terms as $term) {
        $pos=strpos($fold,$term);
        if ($pos!==false && ($at===null || $pos<$at)) $at=$pos;
    }
    return sps_search_excerpt_at($text,$at);
}
function sps_search_excerpt_at(string $text,?int $at): string {
    $start=max(0,($at ?? 0)-100);
    while ($start>0 && (ord($text[$start])&0xc0)===0x80) --$start;
    $tail=substr($text,$start);
    if (!preg_match('/^.{0,230}/us',$tail,$m)) return '';
    return ($start>0?'… ':'').$m[0].(strlen($tail)>strlen($m[0])?' …':'');
}
function sps_search_match_modes(): array {return ['all'=>'search_match_all','any'=>'search_match_any','phrase'=>'search_match_phrase'];}
function sps_search_sort_modes(): array {return ['relevance'=>'search_relevance','newest'=>'material_newest','oldest'=>'material_oldest','title'=>'title'];}
function sps_search_match(array $item,array $terms,string $mode='all',string $phrase=''): ?array {
    $title=$item['title'];$summary=$item['summary'] ?? '';$body=$item['text'] ?? '';
    $folded=[sps_search_fold($title),sps_search_fold($summary),sps_search_fold($body)];
    if (!isset(sps_search_match_modes()[$mode])) throw new InvalidArgumentException('Invalid match mode.');
    if ($mode==='phrase') {
        if ($phrase==='') return null;
        $present=false;
        foreach($folded as $part) {
            $words=trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$part)??'');
            if (str_contains(' '.$words.' ',' '.$phrase.' ')) {$present=true;break;}
        }
        if (!$present) return null;
    }
    $score=0;$hits=[0,0,0];$first=[null,null,null];
    foreach ($terms as $term) {
        $points=0;
        foreach ([8,4,1] as $i=>$weight) {
            $pos=strpos($folded[$i],$term);
            if ($pos===false) continue;
            $points+=$weight;++$hits[$i];
            if ($first[$i]===null || $pos<$first[$i]) $first[$i]=$pos;
        }
        if (!$points&&$mode!=='any') return null;
        $score+=$points;
    }
    if (!$score) return null;
    if (str_contains($folded[0],implode(' ',$terms))) $score+=10;
    // Reuse term coverage and the first byte offset instead of scanning
    // (and folding) the selected field again, especially for cached PDFs.
    $fromBody=$body!=='' && ($summary==='' || $hits[2]>$hits[1]);
    $snippet=$fromBody?$body:$summary;
    $bodyHits=$hits[2];
    $result=['url'=>$item['url'],'kind'=>$item['kind'],'title'=>$title,'excerpt'=>sps_search_excerpt_at($snippet,$first[$fromBody?2:1]),'score'=>$score,'modified'=>max(0,(int)($item['modified']??0))];
    if ($fromBody && $bodyHits>0 && !empty($item['pdf_text'])) $result['pdf_text']=true;
    return $result;
}
function sps_search_results(iterable $items,array $terms,string $kind='all',string $mode='all',string $sort='relevance',string $phrase=''): array {
    if (!isset(sps_search_kinds()[$kind])) throw new InvalidArgumentException('Неизвестный тип материала.');
    if (!isset(sps_search_match_modes()[$mode])||!isset(sps_search_sort_modes()[$sort])) throw new InvalidArgumentException('Invalid search options.');
    if (!$terms) return [];
    $out=[];
    foreach ($items as $item) {
        if ($kind!=='all' && $item['kind']!==$kind) continue;
        $match=sps_search_match($item,$terms,$mode,$phrase);
        if ($match!==null && (!isset($out[$match['url']]) || $out[$match['url']]['score']<$match['score'])) $out[$match['url']]=$match;
    }
    $out=array_values($out);
    usort($out,static function($a,$b) use($sort) {
        // Unknown dates sort last in both date directions.
        $order=match($sort) {
            'newest'=>($a['modified']===0)<=>($b['modified']===0)?:($b['modified']<=>$a['modified']),
            'oldest'=>($a['modified']===0)<=>($b['modified']===0)?:($a['modified']<=>$b['modified']),
            'title'=>strcmp(sps_search_fold($a['title']),sps_search_fold($b['title'])),
            default=>0
        };
        return $order?:($b['score']<=>$a['score'])?:strcmp($a['url'],$b['url']);
    });
    return $out;
}
