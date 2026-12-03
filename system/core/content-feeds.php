<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/site-section-routes.php';

function cms_content_feed_placement(PDO $db,int $id): ?array {
    return cms_content_public_placement($db,$id,true);
}
function cms_content_feed_block(PDO $db,int $id,?array $functionPolicy=null): ?array {
    $row=cms_content_feed_placement($db,$id);
    $functionPolicy??=cms_function_policy($db,$db->inTransaction());
    try {return $row&&cms_content_feed_formats($row['config'],$functionPolicy)?$row:null;}
    catch(InvalidArgumentException $e) {return null;}
}
function cms_content_feed_links(PDO $db,int $id,string $locale,?array $functionPolicy=null): array {
    $functionPolicy??=cms_function_policy($db,$db->inTransaction());
    $row=cms_content_feed_block($db,$id,$functionPolicy);$links=[];
    if ($row) foreach(cms_content_feed_formats($row['config'],$functionPolicy) as $format)
        $links[$format]=cms_content_feed_path($id,$format,$locale);
    return $links;
}
function cms_content_feed_sources(PDO $db,array $root,array $policy): array {
    $ids=cms_content_feed_source_ids($policy['feed_sources']);
    if (!$ids) return [$root];
    // Explicit but unavailable sources never expand to an unrestricted selection.
    return array_values(cms_content_public_placements($db,$ids,true));
}
function cms_content_feed_attachment_paths(array $fields,array $config,?string $body): array {
    $site=DR;$paths=[];
    $fields=cms_content_layout_select($fields,cms_content_layout_config($config)['detail_fields']);
    foreach($fields as $f) if (cms_content_media_type($f['field_type'])) {
        try {$path=cms_media_reference_key($f['value']);$paths[$path]=$f['title'];}
        catch(InvalidArgumentException $e) {}
    }
    if ($body!==null) foreach(cms_content_media_paths($body,$site) as $path=>$ref)
        $paths[$path]??=rawurldecode(basename($path));
    $canonical=[];
    foreach($paths as $path=>$title) {
        try {$relative=rawurldecode(substr($path,7));$canonical[cms_media_url($relative)]=[$relative,$title];}
        catch(InvalidArgumentException|RuntimeException $e) {}
    }
    return $canonical;
}
function cms_content_feed_attachments(array $canonical,array $marks,string $origin): array {
    if (!$canonical) return [];
    $site=DR;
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
// Keep the order of the page and the priority of its sources. Reuse the public
// selection predicates, including rights, schedule and field conditions.
function cms_content_feed_rows(PDO $db,array $items,array $sources,string $locale,bool $full): iterable {
    foreach (array_chunk($items,32) as $batch) {
        $remaining=array_fill_keys(array_column($batch,'entry_id'),true);
        $matches=[];
        foreach ($sources as $source) {
            if (!$remaining) break;
            [$from,$args]=cms_content_union_from($db,[cms_content_placed_selection($source)],true,null,$full?$locale:null,entryIds:array_keys($remaining));
            $columns=$full?'e.entry_id,e.body,e.locale,tr.locale AS translation_locale,tr.body AS translation_body':'e.entry_id';
            $rows=cms_query($db,'SELECT '.$columns.$from,$args);
            foreach ($rows as $row) {
                $id=$row['entry_id'];
                $matches[$id]=[$source,$full?cms_content_localize_row($row):null];
                unset($remaining[$id]);
            }
        }
        foreach ($batch as $item) {
            $id=$item['entry_id'];
            if (isset($matches[$id])) yield [$item,...$matches[$id]];
        }
    }
}
function cms_content_feed_items(PDO $db,array $page,array $sources,array $policy,string $locale,string $origin,array $functionPolicy): iterable {
    $primary=cms_primary_origin();
    foreach(cms_content_read_batches(cms_content_feed_rows($db,$page['items'],$sources,$locale,$policy['feed_text']==='full')) as $batch) {
        $paths=$marks=[];
        if ($policy['feed_attachments']) {
            $values=cms_content_values_many($db,array_column($batch,0),true,false,$locale);
            $relatives=[];
            foreach($batch as [$item,$chosen,$content]) {
                $id=$item['entry_id'];
                $paths[$id]=cms_content_feed_attachment_paths($values[$item['type_key']][$id]??[],$chosen['config'],$content['body']??null);
                foreach($paths[$id] as [$relative]) $relatives[$relative]=true;
            }
            if ($relatives) $marks=cms_media_marks(DR,array_keys($relatives),$db,false);
        }
        foreach($batch as [$item,$chosen,$content]) {
            $key=$item['entry_id'];
            $c=$chosen['config'];$id=(int)$chosen['id'];$path=cms_content_placement_path($chosen);
            $url=$origin.$path.'?'.http_build_query(['pi_'.$id=>$key,'lang'=>$locale],'','&',PHP_QUERY_RFC3986).'#block-'.$id;
            $summary=cms_content_layout_flag(cms_content_layout_config($c),'show_summary',true,$functionPolicy)?$item['summary']:'';
            $r=['id'=>'urn:cms:'.hash('sha256',$primary."\0".$key),'url'=>$url,'title'=>$item['title'],
                'summary'=>$summary,'published'=>(int)($item['publish_at']?:$item['created_at']),'modified'=>(int)$item['updated_at']];
            $body=null;
            if ($content!==null) {
                $body=$content['body'];
                $r['text']=cms_content_feed_plain($body);
                $r['language']=$content['body_locale'];
            } else $r['language']=$item['summary_locale']??$item['locale'];
            if ($policy['feed_attachments']) $r['attachments']=cms_content_feed_attachments($paths[$key],$marks,$origin);
            yield $r;
        }
    }
}
function cms_content_feed_model(PDO $db,int $id,string $format,string $locale,bool $stream=false): ?array {
    $functionPolicy=cms_function_policy($db,$db->inTransaction());
    $row=cms_content_feed_block($db,$id,$functionPolicy);
    if (!$row||!in_array($format,cms_content_feed_formats($row['config'],$functionPolicy),true)) return null;
    $c=$row['config'];$policy=cms_content_feed_config($c);$locale=cms_language($locale);
    $title=$policy['feed_title']!==''?$policy['feed_title']:($c['title']??'');
    if ($title==='') {
        $set=$c['set']!==''?(cms_content_sets($db)[$c['set']]??null):null;
        $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
        $title=$set?cms_text_version($set['title'],$set['title_i18n'],$locale,4096):
            ($type?cms_content_type_title($type,$locale):cms_t('j0215',$locale));
    }
    $origin=cms_current_origin();$path=cms_content_placement_path($row);$sources=cms_content_feed_sources($db,$row,$policy);
    if ($policy['feed_order']!=='placement') $c['order']=$policy['feed_order'];
    $page=cms_content_page($db,$c,1,$policy['feed_size'],true,null,$locale,null,array_map('cms_content_placed_selection',$sources));
    $items=cms_content_feed_items($db,$page,$sources,$policy,$locale,$origin,$functionPolicy);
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
