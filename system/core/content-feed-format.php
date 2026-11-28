<?php
// The format has no knowledge of storage, sessions, or specialized content types.
function cms_content_feed_modes(): array {
    return ['off'=>'content_feed_off','rss'=>'RSS','json'=>'JSON Feed','both'=>'content_feed_both'];
}
function cms_content_feed_config(array $config): array {
    $mode=$config['feed_format']??'off';$size=$config['feed_size']??20;
    if (!is_string($mode)||!isset(cms_content_feed_modes()[$mode])||
        (!is_int($size)&&!is_string($size))||
        ($size=filter_var($size,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200]]))===false)
        throw new InvalidArgumentException('Invalid feed configuration.');
    return ['feed_format'=>$mode,'feed_size'=>$size];
}
function cms_content_feed_formats(array $config): array {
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
    if ($id<1||!in_array($format,['rss','json'],true)||!preg_match('/^[a-z]{2}$/D',$locale))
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
function cms_content_feed_render(array $model,string $format): string {
    if ($format==='json') {
        return json_encode(['version'=>'https://jsonfeed.org/version/1.1','title'=>$model['title'],
            'home_page_url'=>$model['home'],'feed_url'=>$model['url'],'language'=>$model['locale'],
            'items'=>array_map(static fn($r)=>['id'=>$r['id'],'url'=>$r['url'],'title'=>$r['title'],
                'content_text'=>$r['summary'],'date_published'=>gmdate('c',$r['published']),
                'date_modified'=>gmdate('c',$r['modified'])],$model['items'])],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    if ($format!=='rss') throw new InvalidArgumentException('Invalid feed format.');
    $x='cms_content_feed_xml';
    $xml='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'.
        '<title>'.$x($model['title']).'</title><link>'.$x($model['home']).'</link><description>'.cms_content_feed_description($model['title']).'</description>'.
        '<language>'.$x($model['locale']).'</language><atom:link href="'.$x($model['url']).'" rel="self" type="application/rss+xml"/>';
    foreach($model['items'] as $r) $xml.='<item><title>'.$x($r['title']).'</title><link>'.$x($r['url']).'</link>'.
        '<guid isPermaLink="false">'.$x($r['id']).'</guid><description>'.cms_content_feed_description($r['summary']).'</description>'.
        '<pubDate>'.gmdate(DATE_RSS,$r['published']).'</pubDate></item>';
    return $xml.'</channel></rss>';
}
