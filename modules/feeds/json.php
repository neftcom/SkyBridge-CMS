<?php
require_once __DIR__.'/format.php';
function mod_feeds__json_chunks(array $model): iterable {
    $h=mod_feeds__header($model);
    $encode=static fn($value)=>json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $header=['version'=>'https://jsonfeed.org/version/1.1','title'=>$h['title'],'home_page_url'=>$h['home'],
        'feed_url'=>$h['url'],'language'=>$h['locale']];
    if ($h['description']!=='') $header['description']=$h['description'];
    yield substr($encode($header),0,-1).',"items":[';
    $first=true;
    foreach($model['items'] as $row) {
        $r=mod_feeds__item($row);
        $item=['id'=>$r['id'],'url'=>$r['url'],'title'=>$r['title'],'content_text'=>$r['text'],
            'date_published'=>gmdate(DATE_ATOM,$r['published']),'date_modified'=>gmdate(DATE_ATOM,$r['modified'])];
        if ($r['summary']!=='') $item['summary']=$r['summary'];
        if ($r['language']!==null) $item['language']=$r['language'];
        if ($r['attachments']) $item['attachments']=$r['attachments'];
        yield ($first?'':',').$encode($item);$first=false;
    }
    yield ']}';
}
