<?php
// Selection projection and batched presentation; loaded by selection-block.php.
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
    $fields=cms_content_media_values_many($db,cms_selection_media_entries($rowSets),true,$locale);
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
        'view'=>'selection','options'=>static fn()=>cms_db_exists()?cms_content_collection_catalog(cms_db()):[],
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
