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
function sps_search_fold_fields(array $item): array {
    return [sps_search_fold($item['title']),sps_search_fold($item['summary']??''),sps_search_fold($item['text']??'')];
}
function sps_search_match(array $item,array $terms,string $mode='all',string $phrase=''): ?array {
    return sps_search_match_folded($item,$terms,$mode,$phrase,sps_search_fold_fields($item));
}
function sps_search_match_folded(array $item,array $terms,string $mode,string $phrase,array $folded): ?array {
    $title=$item['title'];$summary=$item['summary'] ?? '';$body=$item['text'] ?? '';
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
// All scalar and planned searches use the same matcher, URL deduplication
// and ordering. The caller supplies a visibility-checked stream for each kind.
function sps_search_results(iterable $items,array $terms,string $kind='all',string $mode='all',string $sort='relevance',string $phrase=''): array {
    return sps_search_results_many(static fn(string $kind): iterable=>$items,[compact('terms','kind','mode','sort','phrase')])[0];
}
function sps_search_results_many(callable $source,array $queries,?array $labels=null): array {
    if (!array_is_list($queries)) throw new InvalidArgumentException('Invalid search plan.');
    $labels??=sps_search_kinds();$groups=[];$out=array_fill(0,count($queries),[]);
    // Validate every request before reading any source. Empty searches do not
    // enumerate providers. Different kinds keep their original source paths.
    foreach($queries as $i=>$query) {
        if (!is_array($query)||!is_array($query['terms']??null)||!is_string($query['kind']??null)||
            !is_string($query['mode']??null)||!is_string($query['sort']??null)||!is_string($query['phrase']??null))
            throw new InvalidArgumentException('Invalid search request.');
        ['terms'=>$terms,'kind'=>$kind,'mode'=>$mode,'sort'=>$sort,'phrase'=>$phrase]=$query;
        if (!isset($labels[$kind])||!isset(sps_search_match_modes()[$mode])||!isset(sps_search_sort_modes()[$sort]))
            throw new InvalidArgumentException('Invalid search options.');
        foreach($terms as $term) if (!is_string($term)||$term==='') throw new InvalidArgumentException('Invalid search term.');
        if (!$terms) continue;
        $phrase=$mode==='phrase'?$phrase:'';
        $key=serialize([$terms,$mode,$phrase]);
        if (!isset($groups[$kind][$key])) $groups[$kind][$key]=compact('terms','mode','phrase')+['sorts'=>[]];
        $groups[$kind][$key]['sorts'][$sort][]=$i;
    }
    foreach($groups as $kind=>$jobs) {
        $ranked=array_fill_keys(array_keys($jobs),[]);
        foreach($source($kind) as $item) {
            if ($kind!=='all'&&$item['kind']!==$kind) continue;
            $folded=sps_search_fold_fields($item);
            foreach($jobs as $key=>$job) {
                $match=sps_search_match_folded($item,$job['terms'],$job['mode'],$job['phrase'],$folded);
                if ($match!==null&&(!isset($ranked[$key][$match['url']])||$ranked[$key][$match['url']]['score']<$match['score']))
                    $ranked[$key][$match['url']]=$match;
            }
        }
        foreach($jobs as $key=>$job) {
            foreach($job['sorts'] as $sort=>$targets) {
                $rows=sps_search_order($ranked[$key],$sort);
                foreach($targets as $i) $out[$i]=$rows;
            }
        }
    }
    return $out;
}
function sps_search_order(array $out,string $sort): array {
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

function cms_search_evidence_url(string $path,string $origin): string {
    if (!preg_match('~^/(?!/)[^\s<>"\\\\]*$~uD',$path)) return '';
    $p=parse_url($path);
    if (!is_array($p) || isset($p['host']) || isset($p['scheme']) || isset($p['user']) || isset($p['pass'])) return '';
    require_once __DIR__.'/core/security.php';
    $raw=$p['path']??'';
    if (!cms_security_request_path($raw)) return '';
    $decoded=rawurldecode($raw);
    // Reject reserved routes even when a client or intermediary decodes twice.
    do {$before=$decoded;$decoded=rawurldecode($decoded);} while ($decoded!==$before);
    if (preg_match('~^/(?:data|vid|system|modules|templates)(?:/|$)~i',$decoded)) return '';
    return $origin.$path;
}
function cms_search_evidence_terms(string $question): array {
    if (!preg_match('/^.{1,1200}$/usD',$question)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$question)) throw new InvalidArgumentException('Invalid evidence question.');
    preg_match_all('/[\p{L}\p{N}]+/u',sps_search_fold($question),$m);
    $stop=['что','как','где','какие','какая','какой','какое','есть','ли','вы','вас','ваши','ваш','ваша','мне','можно','либо','для','это','или','про','при','надо','нужно','найти','найди','пожалуйста','расскажите','подскажите','которые','который','кто','чем','сайт','сайте','компания','компании','вашей'];
    $terms=[];
    foreach ($m[0] as $term) {
        if (in_array($term,$stop,true) || !preg_match('/^.{2,}$/usD',$term)) continue;
        $stem=preg_match('/^[а-я]{6,}$/uD',$term)?preg_replace('/.{2}$/u','',$term):$term;
        $terms[$term]=$stem;
    }
    return array_slice($terms,0,20,true);
}
// Internal ranker: only the public API supplies production input from the
// visibility-checked core search. Tests can pass synthetic records here.
function cms_search_evidence_rank(iterable $items,string $question,string $origin,int $limit=5): array {
    return cms_search_evidence_rank_many($items,[['question'=>$question,'limit'=>$limit]],$origin)[0]['sources'];
}
function cms_search_evidence_rank_many(iterable $items,array $inputs,string $origin): array {
    require_once __DIR__.'/core/security.php';
    $origin=cms_security_origin($origin);
    if ($origin===null||!str_starts_with($origin,'https://')) throw new InvalidArgumentException('Invalid evidence origin.');
    $queries=[];$keys=[];$limits=[];$ranked=[];
    foreach($inputs as $i=>$input) {
        $limit=$input['limit']??5;
        if (!is_int($limit)||$limit<1) throw new InvalidArgumentException('Invalid evidence count.');
        $terms=cms_search_evidence_terms($input['question']);$key=serialize($terms);
        $keys[$i]=$key;$limits[$i]=$limit;$ranked[$key]=[];
        if ($terms) $queries[$key]=$terms;
    }
    if ($queries) foreach ($items as $item) {
        if (!is_array($item) || !is_string($item['url'] ?? null) || !is_string($item['title'] ?? null)) continue;
        $url=cms_search_evidence_url($item['url'],$origin);
        if ($url==='') continue;
        $title=sps_search_plain($item['title']);$summary=sps_search_plain((string)($item['summary'] ?? ''));
        $body=(string)($item['text'] ?? '');
        if (!preg_match('//u',$title.$summary.$body)) continue;
        $fields=[sps_search_fold($title),sps_search_fold($summary),sps_search_fold($body)];
        foreach($queries as $key=>$terms) {
            $score=0;$hits=0;$first=null;
            foreach ($terms as $term=>$stem) {
                $found=0;
                foreach ([0=>12,1=>5,2=>2] as $i=>$weight) {
                    $at=strpos($fields[$i],$term);
                    $exact=$at!==false;
                    if (!$exact && $stem!==$term) $at=strpos($fields[$i],$stem);
                    if ($at===false) continue;
                    $found+=($exact?$weight:max(1,intdiv($weight,2)));
                    if ($i===2 && ($first===null || $at<$first)) $first=$at;
                }
                if ($found) {++$hits;$score+=$found;}
            }
            if (!$hits) continue;
            if ($hits===count($terms)) $score+=12;
            $excerpt=$first!==null?sps_search_excerpt_at($body,$first):cms_search_evidence_prefix($body,600);
            $entry=['url'=>$url,'title'=>cms_search_evidence_prefix($title,240),'kind'=>(string)($item['kind'] ?? 'page'),
                'text'=>cms_search_evidence_prefix(trim($summary.' '.$excerpt),1000),'score'=>$score,'hits'=>$hits];
            if (!isset($ranked[$key][$url]) || $ranked[$key][$url]['score']<$score) $ranked[$key][$url]=$entry;
        }
    }
    foreach($ranked as &$rows) {
        $rows=array_values($rows);
        usort($rows,static fn($a,$b)=>($b['score']<=>$a['score'])?:($b['hits']<=>$a['hits'])?:strcmp($a['url'],$b['url']));
    }
    unset($rows);$out=[];
    foreach($keys as $i=>$key) $out[]=['sources'=>array_slice($ranked[$key],0,$limits[$i])];
    return $out;
}
function cms_search_evidence_prefix(string $value,int $length): string {
    return preg_match('/^.{0,'.$length.'}/us',$value,$m)?$m[0]:'';
}
