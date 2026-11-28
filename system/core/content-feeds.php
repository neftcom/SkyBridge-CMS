<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/hosts.php';

// Anonymous-only read contract. Neither owner nor user sessions widen it.
function cms_content_feed_block(PDO $db,int $id): ?array {
    $row=cms_query($db,"SELECT b.id,b.scope_key,b.config_json,p.uid,p.slug FROM core_page_blocks b
        JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.id=? AND b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1
        AND p.module='no/module' AND ".cms_site_section_visible_sql(),[$id,cms_site_section_host_key()])->fetch();
    if (!$row||!cms_content_page_scope_allowed($db,$row['uid'],null)) return null;
    try {
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)||($config['view']??'')==='component'||cms_content_selection_scope($config)!==$row['scope_key']||
            !cms_content_feed_formats($config)) return null;
        if ($config['type']!==''&&!cms_content_access_can_read($db,$config['type'],null)) return null;
    } catch(InvalidArgumentException|JsonException $e) {return null;}
    return $row+['config'=>$config];
}
function cms_content_feed_links(PDO $db,int $id,string $locale): array {
    $row=cms_content_feed_block($db,$id);
    $links=[];
    if ($row) foreach(cms_content_feed_formats($row['config']) as $format)
        $links[$format]=cms_content_feed_path($id,$format,$locale);
    return $links;
}
function cms_content_feed_model(PDO $db,int $id,string $format,string $locale): ?array {
    $row=cms_content_feed_block($db,$id);
    if (!$row||!in_array($format,cms_content_feed_formats($row['config']),true)) return null;
    $c=$row['config'];$policy=cms_content_feed_config($c);
    $locale=cms_language($locale);
    $title=$c['title']??'';
    if ($title==='') {
        $set=$c['set']!==''?(cms_content_sets($db)[$c['set']]??null):null;
        $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
        $title=$set?cms_text_version($set['title'],$set['title_i18n'],$locale,4096):
            ($type?cms_content_type_title($type,$locale):cms_t('content_records',$locale));
    }
    $origin=cms_current_origin();$path=sps_site_page_path($row['slug']);
    $page=cms_content_page($db,$c,1,$policy['feed_size'],true,null,$locale,null);
    $items=[];$showSummary=cms_content_layout_flag(cms_content_layout_config($c),'show_summary',true);
    foreach($page['items'] as $item) {
        $key=$item['entry_id'];
        // Link to this authorized placement, not an arbitrary external URL.
        $url=$origin.$path.'?'.http_build_query(['pi_'.$id=>$key,'lang'=>$locale],'','&',PHP_QUERY_RFC3986).'#block-'.$id;
        $items[]=['id'=>'urn:cms:'.hash('sha256',cms_primary_origin()."\0".$key),'url'=>$url,
            'title'=>$item['title'],'summary'=>$showSummary?$item['summary']:'',
            'published'=>(int)($item['publish_at']?:$item['created_at']),'modified'=>(int)$item['updated_at']];
    }
    return ['title'=>$title,'home'=>$origin.$path.'?lang='.$locale,
        'url'=>$origin.cms_content_feed_path($id,$format,$locale),'locale'=>$locale,'items'=>$items];
}
function cms_content_feed_serve(array $route): void {
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    $method=$_SERVER['REQUEST_METHOD']??'';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    try {
        [$id,$format]=$route;
        $model=cms_transaction(cms_db(),static fn(PDO $db)=>cms_content_feed_model($db,$id,$format,cms_content_locale()));
        if ($model===null) {http_response_code(404);return;}
        $body=cms_content_feed_render($model,$format);
        header('Content-Type: '.($format==='rss'?'application/rss+xml':'application/feed+json').'; charset=UTF-8');
        if ($method==='GET') echo $body;
    } catch(Throwable $e) {error_log('CMS: content feed unavailable');http_response_code(503);}
}
