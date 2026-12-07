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
                AND ".cms_site_section_visible_sql(false,$db).($host!==''?' AND s.page_uid IS NOT NULL':'');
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
require_once __DIR__.'/selection-block-projection.php';
