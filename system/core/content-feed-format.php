<?php
require_once __DIR__.'/function-policy.php';
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/dictionary.php';
// The format has no knowledge of storage, sessions, or specialized content types.
function cms_content_feed_modes(): array {
    return ['off'=>'content_feed_off','rss'=>'RSS','json'=>'JSON Feed','both'=>'content_feed_both'];
}
function cms_content_feed_orders(): array {
    return ['placement'=>'content_feed_inherit','newest'=>'material_newest','oldest'=>'material_oldest','title'=>'title','position'=>'position'];
}
function cms_content_feed_source_ids($value): array {
    $value=cms_plain_text($value,16384,true);
    $ids=[];
    foreach(preg_split('/[\s,]+/u',trim($value),-1,PREG_SPLIT_NO_EMPTY) as $token) {
        if (!preg_match('/^[1-9][0-9]*$/D',$token)||
            ($id=filter_var($token,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)
            throw new InvalidArgumentException('Invalid feed source ID.');
        $ids[$id]=$id;
    }
    return array_values($ids);
}
function cms_content_feed_config(array $config): array {
    $mode=$config['feed_format']??'off';$size=$config['feed_size']??20;
    if (!is_string($mode)||!isset(cms_content_feed_modes()[$mode])||
        (!is_int($size)&&!is_string($size))||
        ($size=filter_var($size,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200]]))===false)
        throw new InvalidArgumentException('Invalid feed configuration.');
    $text=$config['feed_text']??'summary';$attachments=$config['feed_attachments']??0;$order=$config['feed_order']??'placement';
    if (!is_string($text)||!in_array($text,['summary','full'],true)||!in_array($attachments,[0,1,'0','1'],true)
        ||!is_string($order)||!isset(cms_content_feed_orders()[$order]))
        throw new InvalidArgumentException('Invalid feed projection.');
    return ['feed_format'=>$mode,'feed_size'=>$size,'feed_text'=>$text,'feed_attachments'=>(int)$attachments,
        'feed_title'=>cms_plain_text($config['feed_title']??'',4096,true),'feed_description'=>cms_plain_text($config['feed_description']??'',16384,true),
        'feed_order'=>$order,'feed_sources'=>implode("\n",cms_content_feed_source_ids($config['feed_sources']??''))];
}
function cms_content_feed_mode(bool $rss,bool $json): string {
    if ($rss) return $json?'both':'rss';
    return $json?'json':'off';
}
function cms_content_feed_local_modes(array $config): array {
    $selected=cms_content_feed_selection($config);
    $inherited=$config['feed_inherit']??[];
    $modes=[];
    foreach (['rss','json'] as $key) $modes[$key]=in_array($key,$inherited,true)?'auto':(in_array($key,$selected,true)?'1':'0');
    return $modes;
}
function cms_content_feed_formats(array $config,?array $policy=null): array {
    $out=[];
    foreach (cms_content_feed_local_modes($config) as $key=>$mode) if (cms_function_effective($key,$mode,false,$policy)) $out[]=$key;
    return $out;
}
function cms_content_feed_selection(array $config): array {
    return match(cms_content_feed_config($config)['feed_format']) {
        'rss'=>['rss'],'json'=>['json'],'both'=>['rss','json'],default=>[]
    };
}
function cms_content_feed_route(string $path): ?array {
    if (!preg_match('~^/feeds/block-([1-9][0-9]*)/(rss\.xml|feed\.json)$~D',$path,$m)) return null;
    $id=filter_var($m[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    return $id===false?null:[$id,$m[2]==='rss.xml'?'rss':'json'];
}
function cms_content_feed_path(int $id,string $format,string $locale): string {
    if ($id<1||!in_array($format,['rss','json'],true)||!cms_locale_code($locale))
        throw new InvalidArgumentException('Invalid feed address.');
    return '/feeds/block-'.$id.'/'.($format==='rss'?'rss.xml':'feed.json').'?lang='.$locale;
}
function cms_content_feed_xml(string $value): string {
    return htmlspecialchars($value,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE|ENT_DISALLOWED,'UTF-8');
}
// RSS descriptions can be interpreted as HTML after XML decoding.
function cms_content_feed_description(string $value): string {
    return cms_content_feed_xml(htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
}
// Feed readers receive plain text, never executable editorial HTML.
// Preserve paragraph boundaries and do not treat escaped markup as tags.
function cms_content_feed_plain(string $html): string {
    $html=preg_replace('~<!--.*?-->|<(script|style|template|iframe|object|noscript)\b[^>]*>.*?</\1\s*>~is','',$html);
    if ($html===null) throw new RuntimeException('Invalid feed body.');
    $html=preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|h[1-6]|tr|table|blockquote|pre|figcaption|section|article|dd|dt))\s*>~i',"\n",$html);
    if ($html===null) throw new RuntimeException('Invalid feed body.');
    $html=preg_replace('~</(?:td|th)\s*>~i',"\t",$html);
    if ($html===null) throw new RuntimeException('Invalid feed body.');
    $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $text=str_replace(["\r\n","\r"],"\n",$text);
    $text=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$text);
    if ($text===null) throw new RuntimeException('Invalid UTF-8 in feed.');
    return trim(preg_replace('/\n[ \t]*\n(?:[ \t]*\n)*/u',"\n\n",$text)??$text);
}
function cms_content_feed_attachment_valid(array $a): bool {
    if (!is_string($a['url']??null)||!is_string($a['mime_type']??null)||!is_int($a['size_in_bytes']??null)||$a['size_in_bytes']<0||
        !filter_var($a['url'],FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\x7f]/',$a['url'])) return false;
    $p=parse_url($a['url']);
    return is_array($p)&&in_array($p['scheme']??'',['http','https'],true)&&!isset($p['user'])&&!isset($p['pass'])&&
        str_starts_with($p['path']??'','/files/')&&preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D',$a['mime_type'])===1;
}
function cms_content_feed_item_attachments(array $r): array {
    $out=[];
    foreach($r['attachments']??[] as $a) if (is_array($a)&&cms_content_feed_attachment_valid($a)&&!isset($out[$a['url']])) {
        $item=['url'=>$a['url'],'mime_type'=>$a['mime_type'],'size_in_bytes'=>$a['size_in_bytes']];
        if (is_string($a['title']??null)&&$a['title']!=='') $item['title']=$a['title'];
        $out[$a['url']]=$item;
    }
    return array_values($out);
}
// Generate one item at a time; the HTTP controller stages the complete feed
// on a spill-to-disk stream before sending headers and releasing the snapshot.
function cms_content_feed_chunks(array $model,string $format): iterable {
    if ($format==='json') {
        $encode=static fn($value)=>json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $header=['version'=>'https://jsonfeed.org/version/1.1','title'=>$model['title'],'home_page_url'=>$model['home'],
            'feed_url'=>$model['url'],'language'=>$model['locale']];
        if (($model['description']??'')!=='') $header['description']=$model['description'];
        yield substr($encode($header),0,-1).',"items":[';
        $first=true;
        foreach($model['items'] as $r) {
            $item=['id'=>$r['id'],'url'=>$r['url'],'title'=>$r['title'],'content_text'=>$r['text']??$r['summary'],
                'date_published'=>gmdate('c',$r['published']),'date_modified'=>gmdate('c',$r['modified'])];
            if (isset($r['text'])&&$r['summary']!=='') $item['summary']=$r['summary'];
            if (isset($r['language'])) $item['language']=$r['language'];
            $a=cms_content_feed_item_attachments($r);
            if ($a) $item['attachments']=$a;
            yield ($first?'':',').$encode($item);$first=false;
        }
        yield ']}';return;
    }
    if ($format!=='rss') throw new InvalidArgumentException('Invalid feed format.');
    $x='cms_content_feed_xml';
    yield '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/"><channel>'.
        '<title>'.$x($model['title']).'</title><link>'.$x($model['home']).'</link><description>'.cms_content_feed_description($model['description']??$model['title']).'</description>'.
        '<language>'.$x($model['locale']).'</language><atom:link href="'.$x($model['url']).'" rel="self" type="application/rss+xml"/>';
    foreach($model['items'] as $r) {
        $xml='<item><title>'.$x($r['title']).'</title><link>'.$x($r['url']).'</link>'.
            '<guid isPermaLink="false">'.$x($r['id']).'</guid><description>'.cms_content_feed_description($r['text']??$r['summary']).'</description>'.
            '<pubDate>'.gmdate(DATE_RSS,$r['published']).'</pubDate>';
        foreach(cms_content_feed_item_attachments($r) as $i=>$a) {
            // RSS 2.0 defines one enclosure. Additional files use Media RSS.
            $xml.=$i===0?'<enclosure url="'.$x($a['url']).'" length="'.$a['size_in_bytes'].'" type="'.$x($a['mime_type']).'"/>':
                '<media:content url="'.$x($a['url']).'" fileSize="'.$a['size_in_bytes'].'" type="'.$x($a['mime_type']).'"/>';
        }
        yield $xml.'</item>';
    }
    yield '</channel></rss>';
}
function cms_content_feed_render(array $model,string $format): string {
    return implode('',iterator_to_array(cms_content_feed_chunks($model,$format),false));
}
