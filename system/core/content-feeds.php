<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/site-section-routes.php';
require_once dirname(__DIR__).'/storage/media-probe.php';

function cms_content_feed_blocks(PDO $db,array $ids,?array $functionPolicy=null): array {
    $functionPolicy??=cms_function_policy($db,$db->inTransaction());$out=[];
    $providers=cms_content_feed_providers(['rss','json']);
    foreach(cms_content_public_placements($db,$ids,true) as $id=>$row) {
        try {
            $formats=cms_content_feed_formats($row['config'],$functionPolicy,$providers);
            if ($formats) $out[$id]=$row+['formats'=>$formats];
        } catch(InvalidArgumentException $e) {}
    }
    return $out;
}
function cms_content_feed_block(PDO $db,int $id,?array $functionPolicy=null): ?array {
    return cms_content_feed_blocks($db,[$id],$functionPolicy)[$id]??null;
}
function cms_content_feed_links(PDO $db,int $id,string $locale,?array $functionPolicy=null): array {
    $functionPolicy??=cms_function_policy($db,$db->inTransaction());
    $row=cms_content_feed_block($db,$id,$functionPolicy);$links=[];
    if ($row) foreach($row['formats'] as $format)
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
        $paths[$path]??='';
    $canonical=[];
    foreach($paths as $path=>$title) {
        try {$relative=rawurldecode(substr($path,7));$canonical[cms_media_url($relative)]=[$relative,$title];}
        catch(InvalidArgumentException|RuntimeException $e) {}
    }
    return $canonical;
}
// The access map contains only current descriptors approved in this feed's
// anonymous snapshot. The byte probe is shared across batches; titles and
// URLs remain per logical reference, even if the same bytes are reused.
function cms_content_feed_attachments(array $canonical,array $access,string $origin,callable $probe): array {
    $out=[];$types=cms_media_record_extensions();
    foreach($canonical as $path=>[$relative,$title]) {
        $row=$access[$relative]['record']??null;
        if ($row===null||empty($access[$relative]['allowed'])) continue;
        $mime=$types[strtolower(pathinfo($relative,PATHINFO_EXTENSION))]??null;
        if ($mime===null||$row['mime']!==$mime||$probe($row)!==$mime) continue;
        $out[]=['url'=>$origin.$path,'mime_type'=>$mime,'size_in_bytes'=>(int)$row['bytes'],'title'=>$title!==''?$title:$row['name']];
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
            $columns=$full?'e.entry_id,(SELECT body FROM core_content_documents WHERE subject=e.entry_id) AS body,e.locale,tr.locale AS translation_locale,tr.body AS translation_body':'e.entry_id';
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
    if (!$db->inTransaction()) throw new LogicException('Feed snapshot required.');
    $primary=cms_primary_origin();
    $probe=$policy['feed_attachments']?new CmsMediaMimeProbe($db,DR):null;
    foreach(cms_content_read_batches(cms_content_feed_rows($db,$page['items'],$sources,$locale,$policy['feed_text']==='full')) as $batch) {
        $paths=$access=[];
        if ($policy['feed_attachments']) {
            $values=cms_content_media_values_many($db,array_column($batch,0),true,$locale);
            $relatives=[];
            foreach($batch as [$item,$chosen,$content]) {
                $id=$item['entry_id'];
                $paths[$id]=cms_content_feed_attachment_paths($values[$item['type_key']][$id]??[],$chosen['config'],$content['body']??null);
                foreach($paths[$id] as [$relative]) $relatives[$relative]=true;
            }
            if ($relatives) $access=sps_media_access_records(DR,array_keys($relatives),false,$db,true);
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
                $r['text']=cms_html_plain_text($body);
                $r['language']=$content['body_locale'];
            } else $r['language']=$item['summary_locale']??$item['locale'];
            if ($policy['feed_attachments']) $r['attachments']=cms_content_feed_attachments($paths[$key],$access,$origin,$probe->mime(...));
            yield $r;
        }
    }
}
function cms_content_feed_model(PDO $db,int $id,string $format,string $locale,bool $stream=false): ?array {
    if (!$db->inTransaction()) {
        // A lazy stream must be consumed by the caller inside its snapshot.
        // Eager callers use exactly the same authorization and MIME lifetime.
        if ($stream) throw new LogicException('Streaming feed requires a snapshot.');
        return cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$id,$format,$locale));
    }
    $functionPolicy=cms_function_policy($db,$db->inTransaction());
    $row=cms_content_feed_block($db,$id,$functionPolicy);
    if (!$row||!in_array($format,$row['formats'],true)) return null;
    $c=$row['config'];$policy=cms_content_feed_config($c);$locale=cms_language($locale);
    $policy['feed_attachments']=(int)cms_content_feed_attachments_enabled($policy,$functionPolicy);
    $title=$policy['feed_title']!==''?$policy['feed_title']:($c['title']??'');
    if ($title==='') {
        $set=$c['set']!==''?(cms_content_sets($db)[$c['set']]??null):null;
        $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
        $title=$set?cms_text_version($set['title'],$set['title_i18n'],$locale,4096):
            ($type?cms_content_type_title($type,$locale):cms_t('j0215',$locale));
    }
    $origin=cms_current_origin();$path=cms_content_placement_path($row);$sources=cms_content_feed_sources($db,$row,$policy);
    if ($policy['feed_order']!=='placement') $c['order']=$policy['feed_order'];
    $page=cms_content_page($db,$c,1,$policy['feed_size'],true,null,$locale,null,array_map('cms_content_placed_selection',$sources),false,$functionPolicy);
    $items=cms_content_feed_items($db,$page,$sources,$policy,$locale,$origin,$functionPolicy);
    return ['title'=>$title,'description'=>$policy['feed_description']!==''?$policy['feed_description']:$title,'home'=>$origin.$path.'?lang='.$locale,
        'url'=>$origin.cms_content_feed_path($id,$format,$locale),'locale'=>$locale,'items'=>$stream?$items:iterator_to_array($items,false)];
}
