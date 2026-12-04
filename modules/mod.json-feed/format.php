<?php
function mod_mod_json_feed__chunks(array $model): iterable {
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
        yield ']}';
}
return 'mod_mod_json_feed__chunks';
