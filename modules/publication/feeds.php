<?php
require_once __DIR__.'/output-settings.php';
// Read metadata first; load bodies only for the selected records. Preserve the
// existing editorial index order for the four standard feeds.
function sps_publication_feed_records(array $profile,array $pages): iterable {
    if ($profile['limit']===0) return;
    if (!$profile['custom']&&$profile['order']==='index'&&count($pages)===1) {
        $key=array_key_first($pages);[$section]=sps_publication_feed_source($key);
        foreach(sps_records($pages[$key],true,$profile['limit']) as $record) yield $record+['section'=>$section];
        return;
    }
    $records=[];$indexes=[];
    foreach($pages as $key=>$page) {
        [$section]=sps_publication_feed_source($key);
        $indexes[$key]=cms_catalog_ready(cms_db(),$page->module)?cms_catalog_public_rows(cms_db(),$page->module,$page->publicationScope):[];
        foreach(array_reverse(iterator_to_array(sps_records($page,false,null,$indexes[$key]),false)) as $r)
            $records[$r['guid']]??=$r+['section'=>$section,'source'=>$key];
    }
    $records=sps_publication_record_sort($records,$profile['order']);
    foreach(array_slice($records,0,$profile['limit']) as $r) {
        $key=$r['source'];$id=$r['id'];
        foreach(sps_records($pages[$key],true,null,[$id=>$indexes[$key][$id]]) as $full) yield $full+['section'=>$r['section']];
    }
}
function sps_feed($key,$format) {
    if (!cms_db_exists()) return null;
    $db=cms_db();
    return $db->inTransaction()?sps_feed_inside($key,$format):cms_transaction($db,static fn(PDO $db)=>sps_feed_inside($key,$format));
}
function sps_feed_inside($key,$format) {
    if (!is_string($key) || !in_array($format,['rss','json'],true)) return null;
    $cfg=sps_publication_profile($key);
    if (!$cfg || !in_array($format,$cfg['formats'],true)) return null;
    $pages=sps_publication_feed_pages($cfg);
    if (!$pages) return null;
    $first=reset($pages);
    $home=sps_origin().cms_local_path(count($pages)>1?'/':sps_site_page_path($first->id),cms_content_locale());
    $rows=sps_publication_feed_records($cfg,$pages);
    $feedUrl=sps_origin().cms_local_path(sps_publication_feed_path($key,$format),cms_content_locale());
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
