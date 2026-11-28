<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/site-section-routes.php';

// Anonymous-only source contract. A feed may combine ordinary placements,
// never component-only views, unavailable pages, or another host's sections.
function cms_content_feed_placement(PDO $db,int $id): ?array {
    $row=cms_query($db,"SELECT b.id,b.scope_key,b.config_json,p.uid,p.slug FROM core_page_blocks b
        JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.id=? AND b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1
        AND p.module='no/module' AND ".cms_site_section_visible_sql(),[$id,cms_site_section_host_key()])->fetch();
    if (!$row||!cms_content_page_scope_allowed($db,$row['uid'],null)) return null;
    try {
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)||($config['view']??'')==='component'||cms_content_selection_scope($config)!==$row['scope_key']) return null;
        if ($config['type']!==''&&!cms_content_access_can_read($db,$config['type'],null)) return null;
        return $row+['config'=>$config];
    } catch(InvalidArgumentException|JsonException $e) {return null;}
}
function cms_content_feed_block(PDO $db,int $id): ?array {
    $row=cms_content_feed_placement($db,$id);
    try {return $row&&cms_content_feed_formats($row['config'])?$row:null;}
    catch(InvalidArgumentException $e) {return null;}
}
function cms_content_feed_links(PDO $db,int $id,string $locale): array {
    $row=cms_content_feed_block($db,$id);$links=[];
    if ($row) foreach(cms_content_feed_formats($row['config']) as $format)
        $links[$format]=cms_content_feed_path($id,$format,$locale);
    return $links;
}
function cms_content_feed_sources(PDO $db,array $root,array $policy): array {
    $ids=cms_content_feed_source_ids($policy['feed_sources']);
    if (!$ids) return [$root];
    $out=[];
    foreach($ids as $id) {
        if ($row=cms_content_feed_placement($db,$id)) $out[]=$row;
    }
    // Explicit but unavailable sources never expand to an unrestricted selection.
    return $out;
}
function cms_content_feed_attachments(PDO $db,array $item,array $config,string $locale,?string $body,string $origin): array {
    $site=DR;$paths=[];
    $fields=cms_content_layout_select(cms_content_values($db,$item['type_key'],$item['entry_id'],true,false,$locale),
        cms_content_layout_config($config)['detail_fields']);
    foreach($fields as $f) if (cms_content_media_type($f['field_type'])) {
        try {$path=cms_media_reference_key($f['value']);$paths[$path]=$f['title'];}
        catch(InvalidArgumentException $e) {}
    }
    if ($body!==null) foreach(cms_content_media_paths($body,$site) as $path=>$ref)
        $paths[$path]??=rawurldecode(basename($path));
    $canonical=[];
    foreach($paths as $path=>$title) {
        try {$relative=sps_media_alias_target($site,rawurldecode(substr($path,7)));$canonical[cms_media_url($relative)]=[$relative,$title];}
        catch(InvalidArgumentException|RuntimeException $e) {}
    }
    if (!$canonical) return [];
    $marks=cms_media_marks($site,array_column($canonical,0),$db,false);
    $types=['pdf'=>'application/pdf','png'=>'image/png','webp'=>'image/webp','jpg'=>'image/jpeg','jpeg'=>'image/jpeg',
        'gif'=>'image/gif','txt'=>'text/plain','zip'=>'application/zip','mp4'=>'video/mp4'];
    $out=[];$finfo=new finfo(FILEINFO_MIME_TYPE);
    foreach($canonical as $path=>[$relative,$title]) {
        if (($marks[$path]??false)!==true) continue;
        $mime=$types[strtolower(pathinfo($relative,PATHINFO_EXTENSION))]??null;
        if ($mime===null) continue;
        $file=sps_data_path('media/'.$relative,$site);
        clearstatcache(true,$file);
        if (!is_file($file)||realpath($file)!==$file||!($handle=@fopen($file,'rb'))) continue;
        try {
            $before=fstat($handle);
            if (!$before||($before['mode']&0170000)!==0100000||@$finfo->file($file)!==$mime) continue;
            clearstatcache(true,$file);$after=@stat($file);
            if (!$after||realpath($file)!==$file) continue;
            foreach(['dev','ino','size','mtime','ctime'] as $key) if ($before[$key]!==$after[$key]) continue 2;
            $out[]=['url'=>$origin.$path,'mime_type'=>$mime,'size_in_bytes'=>$before['size'],'title'=>$title];
        } finally {fclose($handle);}
    }
    return $out;
}
function cms_content_feed_items(PDO $db,array $page,array $sources,array $policy,string $locale,string $origin): iterable {
    foreach($page['items'] as $item) {
        $key=$item['entry_id'];$chosen=null;
        foreach($sources as $source) {
            [$from,$args]=cms_content_from($db,$source['config'],true,$key,null,null);
            if (cms_query($db,'SELECT 1'.$from,$args)->fetchColumn()!==false) {$chosen=$source;break;}
        }
        if (!$chosen) continue;
        $c=$chosen['config'];$id=(int)$chosen['id'];$path=sps_site_page_path($chosen['slug']);
        $url=$origin.$path.'?'.http_build_query(['pi_'.$id=>$key,'lang'=>$locale],'','&',PHP_QUERY_RFC3986).'#block-'.$id;
        $summary=cms_content_layout_flag(cms_content_layout_config($c),'show_summary',true)?$item['summary']:'';
        $r=['id'=>'urn:cms:'.hash('sha256',cms_primary_origin()."\0".$key),'url'=>$url,'title'=>$item['title'],
            'summary'=>$summary,'published'=>(int)($item['publish_at']?:$item['created_at']),'modified'=>(int)$item['updated_at']];
        $body=null;
        if ($policy['feed_text']==='full') {
            [$from,$args]=cms_content_from($db,$c,true,$key,$locale,null);
            $row=cms_query($db,'SELECT e.body,e.locale'.cms_content_translation_columns(true).$from,$args)->fetch();
            if (!$row) continue;
            $row=cms_content_localize_row($row);$body=$row['body'];
            $r['text']=cms_content_feed_plain($body);
            $r['language']=$row['body_locale'];
        } else $r['language']=$item['summary_locale']??$item['locale'];
        if ($policy['feed_attachments']) $r['attachments']=cms_content_feed_attachments($db,$item,$c,$locale,$body,$origin);
        yield $r;
    }
}
function cms_content_feed_model(PDO $db,int $id,string $format,string $locale,bool $stream=false): ?array {
    $row=cms_content_feed_block($db,$id);
    if (!$row||!in_array($format,cms_content_feed_formats($row['config']),true)) return null;
    $c=$row['config'];$policy=cms_content_feed_config($c);$locale=cms_language($locale);
    $title=$policy['feed_title']!==''?$policy['feed_title']:($c['title']??'');
    if ($title==='') {
        $set=$c['set']!==''?(cms_content_sets($db)[$c['set']]??null):null;
        $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
        $title=$set?cms_text_version($set['title'],$set['title_i18n'],$locale,4096):
            ($type?cms_content_type_title($type,$locale):cms_t('content_records',$locale));
    }
    $origin=cms_current_origin();$path=sps_site_page_path($row['slug']);$sources=cms_content_feed_sources($db,$row,$policy);
    if ($policy['feed_order']!=='placement') $c['order']=$policy['feed_order'];
    $page=cms_content_page($db,$c,1,$policy['feed_size'],true,null,$locale,null,array_column($sources,'config'));
    $items=cms_content_feed_items($db,$page,$sources,$policy,$locale,$origin);
    return ['title'=>$title,'description'=>$policy['feed_description']!==''?$policy['feed_description']:$title,'home'=>$origin.$path.'?lang='.$locale,
        'url'=>$origin.cms_content_feed_path($id,$format,$locale),'locale'=>$locale,'items'=>$stream?$items:iterator_to_array($items,false)];
}
function cms_content_feed_serve(array $route): void {
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    $method=$_SERVER['REQUEST_METHOD']??'';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    $buffer=null;
    try {
        [$id,$format]=$route;
        $buffer=fopen('php://temp/maxmemory:1048576','w+b');
        if (!$buffer) throw new RuntimeException('Feed staging unavailable.');
        $available=cms_transaction(cms_db(),static function(PDO $db) use($id,$format,$buffer): bool {
            $model=cms_content_feed_model($db,$id,$format,cms_content_locale(),true);
            if ($model===null) return false;
            foreach(cms_content_feed_chunks($model,$format) as $chunk) {
                for($offset=0,$length=strlen($chunk);$offset<$length;) {
                    $written=fwrite($buffer,substr($chunk,$offset));
                    if (!$written) throw new RuntimeException('Feed staging failed.');
                    $offset+=$written;
                }
            }
            return true;
        });
        if (!$available) {http_response_code(404);return;}
        if (!rewind($buffer)) throw new RuntimeException('Feed staging failed.');
        header('Content-Type: '.($format==='rss'?'application/rss+xml':'application/feed+json').'; charset=UTF-8');
        if ($method==='GET') fpassthru($buffer);
    } catch(Throwable $e) {error_log('CMS: content feed unavailable');http_response_code(503);}
    finally {if (is_resource($buffer)) fclose($buffer);}
}
