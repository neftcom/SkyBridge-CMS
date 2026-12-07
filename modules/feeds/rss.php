<?php
require_once __DIR__.'/format.php';
function mod_feeds__rss_chunks(array $model): iterable {
    $x='cms_xml_escape';$h=mod_feeds__header($model);
    yield '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/"><channel>'.
        '<title>'.$x($h['title']).'</title><link>'.$x($h['home']).'</link><description>'.cms_content_feed_description($h['description']!==''?$h['description']:$h['title']).'</description>'.
        '<language>'.$x($h['locale']).'</language><atom:link href="'.$x($h['url']).'" rel="self" type="application/rss+xml"/>';
    foreach($model['items'] as $row) {
        $r=mod_feeds__item($row);
        $lang=$r['language']===null?'':' xml:lang="'.$x($r['language']).'"';
        // RSS item language follows its delivered text, but a separately
        // localized title can explicitly override that inherited language.
        $titleLang=$r['title_language']!==null&&$r['title_language']!==$r['language']?' xml:lang="'.$x($r['title_language']).'"':'';
        $xml='<item'.$lang.'><title'.$titleLang.'>'.$x($r['title']).'</title><link>'.$x($r['url']).'</link>'.
            '<guid isPermaLink="false">'.$x($r['id']).'</guid><description>'.cms_content_feed_description($r['text']).'</description>'.
            '<pubDate>'.gmdate(DATE_RSS,$r['published']).'</pubDate>'.
            '<atom:updated>'.gmdate(DATE_ATOM,$r['modified']).'</atom:updated>';
        foreach($r['attachments'] as $i=>$a) {
            // RSS 2.0 defines one enclosure. Additional files use Media RSS.
            $xml.=$i===0?'<enclosure url="'.$x($a['url']).'" length="'.$a['size_in_bytes'].'" type="'.$x($a['mime_type']).'"/>':
                '<media:content url="'.$x($a['url']).'" fileSize="'.$a['size_in_bytes'].'" type="'.$x($a['mime_type']).'"/>';
        }
        yield $xml.'</item>';
    }
    yield '</channel></rss>';
}
