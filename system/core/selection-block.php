<?php
// One read-only presentation of live materials and visible replies. Source
// identity, result kind and theme variant are independent. Nothing is copied.
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-feeds.php';
require_once __DIR__.'/theme-fields.php';

function cms_selection_source_ids($raw): array {
    if (is_array($raw)) {
        if (!array_is_list($raw)) throw new InvalidArgumentException('Invalid source selection.');
        foreach($raw as $id) if (!is_string($id)&&!is_int($id)) throw new InvalidArgumentException('Invalid source identity.');
        $raw=implode("\n",$raw);
    }
    return cms_content_feed_source_ids($raw);
}
function cms_selection_config(array $input): array {
    $out=['title'=>cms_plain_text($input['title']??'',4096,true)];
    foreach(['source_scope'=>['all','selected'],'record_kind'=>['materials','replies','both','images'],
        'selection_order'=>['newest','oldest','updated','title','random'],'selection_text'=>['summary','full'],
        'show_date'=>['auto','0','1'],'show_author'=>['auto','0','1'],'show_summary'=>['auto','0','1']] as $key=>$choices) {
        $v=$input[$key]??$choices[0];
        if (!is_string($v)||!in_array($v,$choices,true)) throw new InvalidArgumentException('Invalid selection option: '.$key);
        $out[$key]=$v;
    }
    $out['selection_sources']=implode("\n",cms_selection_source_ids($input['selection_sources']??''));
    $out['size']=cms_block_bounded_int($input['size']??null,1,200,10);
    return $out;
}
function cms_selection_scope(array $input): string {
    $c=cms_selection_config($input);
    return hash('sha256',json_encode(array_intersect_key($c,array_flip(['source_scope','selection_sources','record_kind'])),JSON_THROW_ON_ERROR));
}
function cms_selection_source_catalog(PDO $db): array {
    $rows=[];
    foreach($db->query("SELECT b.id,b.config_json,p.title FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' ORDER BY p.position,b.position,b.id") as $row) {
        try {
            $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
            if (!isset(cms_theme_collection_contracts()[$c['view']??''])) continue;
            $name=($c['title']??'')!==''?$c['title']:html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8');
            $rows[(int)$row['id']]=$name.' · #'.$row['id'];
        } catch(JsonException|InvalidArgumentException $e) {continue;}
    }
    return $rows;
}
// Public sources use the same live placement resolver as RSS/JSON. Additional
// authenticated sources are confined to the current origin and current ACL.
// A foreign origin must not receive the current origin's private projection.
function cms_selection_sources_by_ids(PDO $db,array $ids,?int $actor): array {
    if (!$ids) return [];
    $host=cms_site_section_host_key();$sources=cms_content_public_placements($db,$ids,false);
    foreach($sources as &$row) $row['actor']=($row['host_origin']??'')===$host?$actor:null;
    unset($row);
    if ($actor!==null) {
        $allowed=cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
        foreach(array_chunk($ids,400) as $batch) {
            $sql="SELECT b.id,b.revision,b.scope_key,b.config_json,p.uid,p.slug,s.host_origin,s.route_path
                FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
                LEFT JOIN core_site_sections s ON s.page_uid=p.uid WHERE b.id IN (".implode(',',array_fill(0,count($batch),'?')).")
                AND b.module_id='@content' AND b.enabled=1 AND p.access IN ($allowed) AND p.published=1 AND p.module='no/module'
                AND ".cms_site_section_visible_sql(false).($host!==''?' AND s.page_uid IS NOT NULL':'');
            foreach(cms_query($db,$sql,[...$batch,$host]) as $r) {
                try {
                    $config=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
                    if (!is_array($config)||!isset(cms_theme_collection_contracts()[$config['view']??''])||
                        cms_content_selection_scope($config)!==$r['scope_key']||
                        !cms_content_page_scope_allowed($db,$r['uid'],$actor)) continue;
                    if (($config['type']??'')!==''&&!cms_content_access_can_read($db,$config['type'],$actor)) continue;
                    if (($config['set']??'')!==''&&!cms_content_group_available($db,$config['set'])) continue;
                    $sources[(int)$r['id']]=$r+['config'=>$config,'actor'=>$actor];
                } catch(JsonException|InvalidArgumentException $e) {continue;}
            }
        }
    }
    $out=[];
    foreach($ids as $id) if(isset($sources[$id])&&isset(cms_theme_collection_contracts()[$sources[$id]['config']['view']??''])) {
        $row=$sources[$id];$row['config']=cms_content_placed_selection($row);$out[$id]=$row;
    }
    return $out;
}
function cms_selection_order_sql(string $order): string {
    return match($order) {
        'newest'=>'stamp DESC,identity',
        'oldest'=>'stamp ASC,identity',
        'updated'=>'changed DESC,identity',
        'title'=>'title COLLATE NOCASE,stamp DESC,identity',
        'random'=>'random_rank,identity',
        default=>throw new InvalidArgumentException('Invalid selection order.')
    };
}
// Same deterministic order as the SQL slice, including SQLite's ASCII
// NOCASE semantics. Top N from each source suffices for the union top N.
function cms_selection_compare(array $a,array $b,string $order): int {
    $cmp=match($order) {
        'newest'=>(int)$b['stamp']<=>(int)$a['stamp'],
        'oldest'=>(int)$a['stamp']<=>(int)$b['stamp'],
        'updated'=>(int)$b['changed']<=>(int)$a['changed'],
        'title'=>strcasecmp($a['title'],$b['title'])?:((int)$b['stamp']<=>(int)$a['stamp']),
        'random'=>strcmp($a['random_rank'],$b['random_rank']),
        default=>throw new InvalidArgumentException('Invalid selection order.')
    };
    return $cmp?:strcmp($a['identity'],$b['identity']);
}
function cms_selection_merge(array $current,array $incoming,string $order,int $size): array {
    foreach($incoming as $row) {
        $id=$row['identity'];
        if (!isset($current[$id])||(isset($row['source_index'],$current[$id]['source_index'])&&$row['source_index']<$current[$id]['source_index'])) $current[$id]=$row;
    }
    uasort($current,static fn($a,$b)=>cms_selection_compare($a,$b,$order));
    return array_slice($current,0,$size,true);
}
// The common source planner supplies deduplicated IDs and first authorized
// source priority. A batch produces its global top N rather than reading N
// rows for every source in PHP. The first source remains stable across batches.
function cms_selection_rows_many(PDO $db,array $sources,array $c,string $locale,array $policy): array {
    $sources=array_values($sources);$replySources=[];
    if (in_array($c['record_kind'],['replies','both'],true)) foreach($sources as $index=>$source)
        if (cms_content_author_action_available($source['config'],'content_comment',$policy)) $replySources[$index]=true;
    $materials=$c['record_kind']!=='replies';
    $plan=cms_content_source_plan($db,$materials?$sources:array_intersect_key($sources,$replySources));
    $order=cms_selection_order_sql($c['selection_order']);$rows=[];
    $random=$c['selection_order']==='random';
    $title="coalesce(nullif(tr.title,''),e.title)";
    foreach(['materials','replies'] as $kind) {
        if ($kind==='materials'&&!$materials) continue;
        $eligible=$kind==='replies'?array_intersect_key($plan,$replySources):$plan;
        foreach(cms_content_source_batches($eligible,$locale) as [$from,$bind,$priority]) {
            $constant=ctype_digit($priority)?(int)$priority:null;
            $sourceColumn=$constant===null?','.$priority.' AS source_index':'';
            if ($kind==='materials') {
                $images=$c['record_kind']==='images'?" AND EXISTS(SELECT 1 FROM core_content_values v JOIN core_content_fields f USING(type_key,field_key)
                    WHERE v.entry_id=e.entry_id AND f.field_type='image' AND f.public=1 AND f.archived=0 AND v.value<>'')":'';
                $body=$c['selection_text']==='full'?"coalesce(nullif(tr.body,''),(SELECT body FROM core_content_documents WHERE subject=e.entry_id))":"''";
                $rank=$random?',cms_selection_rank(e.entry_id) AS random_rank':'';
                $sql="SELECT e.entry_id,e.entry_id AS identity,e.type_key,$title AS title,
                    coalesce(nullif(tr.summary,''),e.summary) AS summary,$body AS body,
                    coalesce(nullif(e.publish_at,0),e.created_at) AS stamp,e.updated_at AS changed,
                    (SELECT login FROM core_accounts WHERE id=e.author_id) AS author,0 AS reply_no,0 AS reply_position$sourceColumn$rank".$from.$images;
            } else {
                $selected="SELECT e.entry_id,$title AS title,e.type_key$sourceColumn".$from.' AND t.comments=1';
                $replySql=cms_content_comment_projection_sql($selected,$constant===null);
                $replySource=$constant===null?',v.source_index':'';
                $rank=$random?',cms_selection_rank(v.object_id) AS random_rank':'';
                $sql="SELECT v.entry_id,v.object_id AS identity,v.type_key,v.title,'' AS summary,v.body,
                    v.created_at AS stamp,r.updated_at AS changed,(SELECT login FROM core_accounts WHERE id=r.author_id) AS author,
                    v.id AS reply_no,v.position AS reply_position$replySource$rank FROM ($replySql) v
                    JOIN core_content_entries r ON r.entry_id=v.object_id";
            }
            $sql=($c['selection_order']==='title'?'SELECT * FROM ('.$sql.') projection':$sql).' ORDER BY '.$order.' LIMIT ?';
            $batch=cms_query($db,$sql,[...$bind,$c['size']])->fetchAll();
            foreach($batch as &$row) {
                $row['source_index']=$constant??(int)$row['source_index'];$row['source']=$sources[$row['source_index']];
            }
            unset($row);$rows=cms_selection_merge($rows,$batch,$c['selection_order'],$c['size']);
        }
    }
    foreach($rows as &$row) unset($row['source_index']);
    unset($row);return $rows;
}
function cms_selection_href(array $row,string $locale): string {
    $source=$row['source'];$id=(int)$source['id'];
    $href=cms_content_location_href(['block'=>$id,'slug'=>$source['slug'],'host_origin'=>$source['host_origin'],'route_path'=>$source['route_path']],
        $row['entry_id'],$locale);
    if ((int)$row['reply_no']===0) return $href;
    $page=cms_content_comment_number((int)$row['reply_position'],cms_block_bounded_int($source['config']['comment_size']??null,1,200,cms_collection_defaults()['comment_size']));
    return explode('#',$href,2)[0].'&ft_'.$id.'='.$page.'#block-'.$id.'-comment-'.(int)$row['reply_no'];
}
// Source order is part of the selection semantics: overlapping placements
// keep the first authorized origin. Resolve the union once, then restore each
// consumer's original order, without substituting a source from another block.
function cms_selection_source_plan(array $configs,callable $all,callable $resolve): array {
    $ids=[];$union=[];$allIds=null;
    foreach($configs as $i=>$c) {
        $ids[$i]=$c['source_scope']==='selected'?cms_selection_source_ids($c['selection_sources']):($allIds??=$all());
        foreach($ids[$i] as $id) $union[$id]=true;
    }
    $resolved=$union?$resolve(array_keys($union)):[];$out=[];
    foreach($ids as $i=>$wanted) {
        $out[$i]=[];
        foreach($wanted as $id) if (isset($resolved[$id])) $out[$i][$id]=$resolved[$id];
    }
    return $out;
}
// Requests that differ only in presentation or size share the larger raw
// top-N. Slice BEFORE filtering inaccessible media, as in the single path.
// A different source order, kind, text projection or random seed is distinct.
function cms_selection_row_plan(array $configs,array $sources,callable $read): array {
    $groups=[];$out=[];
    foreach($configs as $i=>$c) {
        $key=$c['selection_order']==='random'?'random:'.$i:json_encode([array_keys($sources[$i]),$c['record_kind'],$c['selection_order'],$c['selection_text']],JSON_THROW_ON_ERROR);
        $groups[$key]['indices'][]=$i;
        if (!isset($groups[$key]['config'])||$groups[$key]['config']['size']<$c['size']) $groups[$key]['config']=$c;
        $groups[$key]['sources']=$sources[$i];
    }
    foreach($groups as $g) {
        $rows=$read($g['sources'],$g['config']);
        foreach($g['indices'] as $i) $out[$i]=array_slice($rows,0,$configs[$i]['size'],true);
    }
    ksort($out);return $out;
}
function cms_selection_media_entries(array $rowSets): array {
    $entries=[];
    foreach($rowSets as $rows) foreach($rows as $r) $entries[$r['type_key']][$r['identity']]=['entry_id'=>$r['identity'],'type_key'=>$r['type_key']];
    return array_merge([], ...array_map('array_values',array_values($entries)));
}
function cms_selection_media(PDO $db,array $rowSets,string $locale,?int $actor): array {
    // Values and marks are computed only for the already authorized union.
    $fields=cms_content_values_many($db,cms_selection_media_entries($rowSets),true,false,$locale);
    $rows=[];foreach($rowSets as $set) foreach($set as $id=>$row) $rows[$id]=$row;
    $images=[];$relative=[];
    foreach($rows as $id=>$row) {
        foreach($fields[$row['type_key']][$id]??[] as $f) if($f['field_type']==='image'&&$f['value']!=='') {
            try {
                $url=cms_media_reference_key($f['value']);
                $images[$id]=$url;$relative[rawurldecode(substr($url,7))]=true;break;
            } catch(InvalidArgumentException $e) {continue;}
        }
    }
    $publicMarks=$relative?cms_media_marks(DR,array_keys($relative),$db,false):[];
    $localMarks=$actor!==null&&$relative?cms_media_marks(DR,array_keys($relative),$db,true):$publicMarks;
    return [$images,$publicMarks,$localMarks];
}
function cms_selection_project(array $rows,array $c,string $locale,array $policy,array $media): array {
    [$images,$publicMarks,$localMarks]=$media;
    $items=[];$flags=[
        'date'=>cms_content_layout_flag($c,'show_date',true,$policy),
        'author'=>cms_content_layout_flag($c,'show_author',false,$policy),
        'summary'=>cms_content_layout_flag($c,'show_summary',true,$policy)];
    foreach($rows as $id=>$r) {
        $image=$images[$id]??'';$marks=$r['source']['actor']!==null?$localMarks:$publicMarks;
        if ($image!==''&&empty($marks[$image])) $image='';
        if ($c['record_kind']==='images'&&$image==='') continue;
        $reply=(int)$r['reply_no']!==0;
        $text=$flags['summary']?cms_html_plain_text($reply?$r['body']:($c['selection_text']==='full'&&$r['body']!==''?$r['body']:$r['summary'])):'';
        $items[]=['kind'=>$reply?'reply':'material','title'=>$r['title'],'text'=>$text,'image'=>$image,
            'href'=>cms_selection_href($r,$locale),'stamp'=>(int)$r['stamp'],'author'=>$flags['author']?($r['author']??''):'',
            'show_date'=>$flags['date'],'source'=>$r['source']['config']['title']??''];
    }
    return ['title'=>$c['title']!==''?$c['title']:cms_t('selection_block',$locale),'items'=>$items];
}
function cms_selection_model(PDO $db,array $config,string $locale,?int $actor): array {
    return cms_selection_models($db,[$config],$locale,$actor)[0];
}
function cms_selection_models(PDO $db,array $configs,string $locale,?int $actor): array {
    $locale=cms_language($locale);$configs=array_map('cms_selection_config',$configs);
    $read=static function(PDO $db) use($configs,$locale,$actor): array {
        $policy=cms_function_policy($db,true);
        $sources=cms_selection_source_plan($configs,
            static fn(): array=>array_map('intval',$db->query("SELECT id FROM core_page_blocks WHERE module_id='@content' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)),
            static fn(array $ids): array=>cms_selection_sources_by_ids($db,$ids,$actor));
        $rows=cms_selection_row_plan($configs,$sources,static function(array $sources,array $c) use($db,$locale,$policy): array {
            // Every random widget receives an independent keyed ordering.
            if ($c['selection_order']==='random') {
                $seed=random_bytes(32);
                if (!$db->sqliteCreateFunction('cms_selection_rank',static fn(string $identity): string=>hash_hmac('sha256',$identity,$seed),1,PDO::SQLITE_DETERMINISTIC))
                    throw new RuntimeException('Random selection unavailable.');
            }
            return cms_selection_rows_many($db,$sources,$c,$locale,$policy);
        });
        $media=cms_selection_media($db,$rows,$locale,$actor);$out=[];
        foreach($configs as $i=>$c) $out[]=cms_selection_project($rows[$i],$c,$locale,$policy,$media);
        return $out;
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_selection_block_contract(): array {
    return [
        'view'=>'selection','options'=>static fn()=>cms_db_exists()?cms_selection_source_catalog(cms_db()):[],
        'fields'=>static fn(array $o)=>[
            ['key'=>'source_scope','label'=>cms_t('selection_scope'),'type'=>'select','options'=>['all'=>cms_t('selection_all'),'selected'=>cms_t('selection_selected')],'default'=>'all','required'=>true],
            ['key'=>'selection_sources','label'=>cms_t('selection_sources'),'type'=>'textarea','source_choices'=>$o,'default'=>''],
            ['key'=>'record_kind','label'=>cms_t('selection_kind'),'type'=>'select','options'=>['materials'=>cms_t('content_records'),'replies'=>cms_t('content_comments'),'both'=>cms_t('selection_both'),'images'=>cms_t('selection_images')],'default'=>'materials','required'=>true],
            ['key'=>'selection_order','label'=>cms_t('material_order'),'type'=>'select','options'=>['newest'=>cms_t('material_newest'),'oldest'=>cms_t('material_oldest'),'updated'=>cms_t('selection_updated'),'title'=>cms_t('title'),'random'=>cms_t('selection_random')],'default'=>'newest','required'=>true],
            ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>10,'required'=>true],
            ['key'=>'selection_text','label'=>cms_t('selection_text'),'type'=>'select','options'=>['summary'=>cms_t('description'),'full'=>cms_t('content_feed_full')],'default'=>'summary','required'=>true],
            ...array_map(static fn($key,$label)=>['key'=>$key,'label'=>cms_t($label),'type'=>'select',
                'options'=>['auto'=>cms_t('content_auto'),'0'=>cms_t('no'),'1'=>cms_t('yes')],'default'=>'auto','required'=>true],
                ['show_date','show_author','show_summary'],['material_date','content_author','description'])
        ],
        'validate'=>'cms_selection_config','scope'=>'cms_selection_scope',
        'data_requests'=>['page.render'=>['selection.query']],
        'requests'=>static fn(array $block,object $page): array=>['selection'=>['operation'=>'selection.query','input'=>['config'=>cms_selection_config($block['config'])]]],
        'model'=>static fn(array $block,object $page,array $data): array=>$data['selection']
    ];
}
