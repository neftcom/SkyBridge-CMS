<?php
function mod_feeds__document(array $params,?PDO $db,string $format): array {
    if (!in_array($format,['rss','json'],true)) throw new InvalidArgumentException('Unknown feed format.');
    $id=$params['id']??null;
    if ($db===null||!is_int($id)||$id<1) return ['status'=>404,'body'=>''];
    $model=cms_content_feed_model($db,$id,$format,cms_content_locale(),true);
    if ($model===null) return ['status'=>404,'body'=>''];
    return ['status'=>200,'body'=>$format==='rss'?mod_feeds__rss_chunks($model):mod_feeds__json_chunks($model)];
}
