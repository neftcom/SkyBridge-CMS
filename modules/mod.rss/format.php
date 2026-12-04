<?php
function mod_mod_rss__chunks(array $model): iterable {
    $x='cms_xml_escape';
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
return 'mod_mod_rss__chunks';
