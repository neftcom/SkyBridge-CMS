<?php
require_once __DIR__.'/output-settings.php';
// Read metadata first; load bodies only for the selected records. Preserve the
// existing editorial index order for the four standard feeds.
function sps_publication_feed_records(array $profile,array $pages): iterable {
    if ($profile['limit']===0) return;
    if (!$profile['custom'] && $profile['order']==='index') {
        $key=array_key_first($pages);
        foreach (sps_records($pages[$key],true,$profile['limit']) as $record) yield $record+['section'=>$key];
        return;
    }
    $records=[];$indexes=[];
    foreach ($pages as $key=>$page) {
        $indexes[$key]=sps_site_rows($page->module);
        foreach (array_reverse(iterator_to_array(sps_records($page,false,null,$indexes[$key]),false)) as $r)
            if (!isset($records[$r['guid']])) $records[$r['guid']]=$r+['section'=>$key];
    }
    $records=sps_publication_record_sort($records,$profile['order']);
    foreach (array_slice($records,0,$profile['limit']) as $r) {
        $key=$r['section'];$id=$r['id'];
        foreach (sps_records($pages[$key],true,null,[$id=>$indexes[$key][$id]]) as $full) yield $full+['section'=>$key];
    }
}
function sps_feed($key,$format) {
    if (!is_string($key) || !in_array($format,['rss','json'],true)) return null;
    $cfg=sps_publication_profile($key);
    if (!$cfg || !in_array($format,$cfg['formats'],true)) return null;
    $pages=sps_publication_feed_pages($cfg);
    if (!$pages) return null;
    $first=reset($pages);
    $home=sps_origin().sps_site_page_path($first->id);
    if ($cfg['custom'] && count($cfg['sections'])>1)
        $home=sps_origin().(isset(sps_sections()['publications'])?sps_site_page_path('publications'):'/');
    $rows=sps_publication_feed_records($cfg,$pages);
    $feedUrl=sps_origin().sps_publication_feed_path($key,$format);
    $labels=sps_publication_sections();
    if ($format==='json') {
        $items=[];
        foreach ($rows as $r) {
            $item=['id'=>$r['guid'],'url'=>$r['url'],'title'=>$r['title'],
                'content_text'=>sps_publication_feed_text($r,'json',$cfg['content'])];
            if ($r['summary']!=='') $item['summary']=$r['summary'];
            if ($r['date']) $item['date_published']=gmdate('c',$r['date']);
            if ($r['modified']) $item['date_modified']=gmdate('c',$r['modified']);
            if ($cfg['attachments'] && isset($r['attachment'])) $item['attachments']=[$r['attachment']];
            if ($cfg['custom']) $item['tags']=[$labels[$r['section']]];
            $items[]=$item;
        }
        return json_encode(['version'=>'https://jsonfeed.org/version/1.1','title'=>$cfg['title'],
            'home_page_url'=>$home,'feed_url'=>$feedUrl,'description'=>$cfg['description'],
            'language'=>cms_content_locale(),'items'=>$items],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
    $xml='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
    $xml.='<title>'.sps_xml($cfg['title']).'</title><link>'.sps_xml($home).'</link><description>'.sps_xml($cfg['description']) .'</description><language>'.sps_xml(cms_content_locale()).'</language>';
    $xml.='<atom:link href="'.sps_xml($feedUrl).'" rel="self" type="application/rss+xml"/>';
    foreach ($rows as $r) {
        $xml.='<item><title>'.sps_xml($r['title']).'</title><link>'.sps_xml($r['url']).'</link><guid isPermaLink="false">'.sps_xml($r['guid']).'</guid><description>'.sps_xml(sps_publication_feed_text($r,'rss',$cfg['content'])).'</description>';
        if ($r['date']) $xml.='<pubDate>'.gmdate(DATE_RSS,$r['date']).'</pubDate>';
        if ($cfg['custom']) $xml.='<category>'.sps_xml($labels[$r['section']]).'</category>';
        if ($cfg['attachments'] && isset($r['attachment'])) {
            $a=$r['attachment'];$xml.='<enclosure url="'.sps_xml($a['url']).'" length="'.$a['size_in_bytes'].'" type="'.sps_xml($a['mime_type']).'"/>';
        }
        $xml.='</item>';
    }
    return $xml.'</channel></rss>';
}
