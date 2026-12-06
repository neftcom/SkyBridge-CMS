<?php
require_once __DIR__.'/content.php';
require_once __DIR__.'/content-pages.php';
require_once __DIR__.'/query-page.php';

// A selection is data. Rendering mode and pagination never grant access.
// Each criterion uses fixed SQL and bound values.
function cms_content_selection(array $input): array {
    $type=$input['type']??'';$set=$input['set']??'';$sorting=cms_content_order_config($input);
    if ($type!=='') cms_content_key($type);
    if ($set!=='') cms_content_key($set);
    if (str_starts_with($sorting['order'],'field_')&&$type===''&&!str_starts_with($sorting['sort_field'],'@')) throw new InvalidArgumentException('Use a shared parameter for cross-type ordering.');
    if (array_key_exists('filters',$input)) throw new InvalidArgumentException('Use filter_text for content conditions.');
    $raw=$input['filter_text']??'';
    if (!is_string($raw)) throw new InvalidArgumentException('Invalid conditions.');
    $conditions=cms_content_conditions($raw);
    if ($type==='') foreach($conditions as $condition) if (!str_starts_with($condition['field'],'@'))
        throw new InvalidArgumentException('Use a shared parameter for a cross-type condition.');
    $entry=$input['entry']??'';
    if ($entry!=='') $entry=cms_content_id($entry);
    if (($input['view']??'')==='component'&&$entry==='') throw new InvalidArgumentException('Component requires an object.');
    return compact('type','set','conditions')+$sorting+($entry===''?[]:['entry'=>$entry]);
}
function cms_content_scope_definition(array $input): array {
    $s=cms_content_selection($input);unset($s['order'],$s['sort_field'],$s['pin']);
    return $s;
}
function cms_content_selection_scope(array $input): string {
    return hash('sha256',json_encode(cms_content_scope_definition($input),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
// A placement is not a type or a selection hash. Bind its live identity to
// the server-loaded configuration before adding runtime narrowing. The object
// is not a persisted field and cannot be supplied by JSON/API request data.
final class CmsContentPlacementScope {
    private function __construct(private int $id,private string $page,private int $revision,private string $scope) {}
    public static function fromRow(array $row): self {
        $config=$row['config']??null;$scope=$row['scope_key']??null;$page=$row['page_uid']??$row['uid']??null;
        if (!is_array($config)||array_key_exists('_placement',$config)||!is_string($scope)||
            !is_string($page)||!preg_match('/^[a-f0-9]{32}$/D',$page)||cms_content_selection_scope($config)!==$scope||
            ($row['module_id']??'@content')!=='@content') throw new InvalidArgumentException('Invalid placement selection.');
        return new self(cms_content_revision($row['id']??null,1),$page,cms_content_revision($row['revision']??null,1),$scope);
    }
    public function id(): int {return $this->id;}
    public function predicate(?int $actor=null): array {
        require_once __DIR__.'/site-section-routes.php';
        // Recheck identity, publication and live route scope in the actual
        // material SELECT. A disabled/deleted/changed/moved block or closed
        // page cannot keep an earlier selection alive.
        [$scope,$scopeArgs]=cms_content_page_scope_predicate('p',$actor);
        [$local,$localArgs]=cms_placement_access_read_predicate('place.id',$actor);
        $access=$actor===null?'p.access=1':'(p.access=1 OR (p.access=2 AND EXISTS('.cms_access_allowed_sql().')))';
        $accessArgs=$actor===null?[]:[$actor,time(),'page.restricted'];
        return ["EXISTS(SELECT 1 FROM core_page_blocks place JOIN core_pages p ON p.uid=place.page_uid
            WHERE place.id=? AND place.page_uid=? AND place.revision=? AND place.scope_key=?
            AND place.enabled=1 AND place.module_id='@content' AND p.published=1 AND $access
            AND ".cms_content_page_active_sql()." AND ($scope) AND ($local))",
            [$this->id,$this->page,$this->revision,$this->scope,...$accessArgs,...$scopeArgs,...$localArgs]];
    }
    public function readable(PDO $db,?int $actor=null): bool {
        [$where,$args]=$this->predicate($actor);
        return (bool)cms_query($db,'SELECT '.$where,$args)->fetchColumn();
    }
}
function cms_content_placed_selection(array $row): array {
    return $row['config']+['_placement'=>CmsContentPlacementScope::fromRow($row)];
}
function cms_content_selection_placement(array $input): ?CmsContentPlacementScope {
    if (!array_key_exists('_placement',$input)) return null;
    if (!$input['_placement'] instanceof CmsContentPlacementScope) throw new InvalidArgumentException('Invalid placement context.');
    return $input['_placement'];
}

// All runtime narrowing belongs to the same predicate input. A compiled
// source is reusable only with identical input and the same actor.
function cms_content_predicate_input(array $input): array {
    return cms_content_scope_definition($input)+['author_only'=>!empty($input['author_only']),
        'browse_category'=>$input['browse_category']??'','forum_node'=>$input['forum_node']??null,
        'placement'=>cms_content_selection_placement($input)];
}
function cms_content_predicate(PDO $db,array $selection,bool $public=true,?string $id=null,?int $actor=null,bool $moderating=false): array {
    if ($public&&($selection['view']??'')==='form') return ['0',[]];
    $s=cms_content_predicate_input($selection);$args=[];$where=['e.thread_id IS NULL'];
    if ($public) {
        $publication="(e.state='published' AND e.publish_at<=?)";$args[]=time();
        if ($moderating) $publication="(".$publication." OR e.state IN ('pending','archived'))";
        $where[]="t.enabled=1 AND ".$publication;
        $where[]=cms_content_page_public_gate($db,$actor);$where[]=cms_content_group_gate_sql();
        [$read,$readArgs]=cms_content_access_read_predicate('e.type_key',$actor);
        $where[]=$read;$args=[...$args,...$readArgs];
        if ($s['placement']!==null) {
            [$place,$placeArgs]=$s['placement']->predicate($actor);$where[]=$place;array_push($args,...$placeArgs);
        }
    }
    if ($s['author_only']) {
        if (!$public||$actor===null||$actor<1) return ['0',[]];
        $where[]='e.author_id=?';$args[]=$actor;
    }
    if ($s['type']!=='') {$where[]='e.type_key=?';$args[]=$s['type'];}
    if ($s['set']!=='') {
        $where[]=cms_content_group_predicate($public);
        $args[]=$s['set'];
    }
    // Runtime category narrowing is independent of the stored placement scope.
    if ($s['browse_category']!=='') {
        $where[]=cms_content_group_predicate($public);$args[]=cms_content_key($s['browse_category']);
    }
    if ($s['forum_node']!==null) {
        $node=cms_content_key($s['forum_node']);
        $where[]='EXISTS(SELECT 1 FROM core_content_members m WHERE m.entry_id=e.entry_id AND m.set_key=?)';$args[]=$node;
        // A topic assigned to a descendant is not a direct topic of this node,
        // even when it also carries a parent catalog membership. This applies
        // to nested catalogs as well as companion topic-group memberships.
        $where[]="NOT EXISTS(WITH RECURSIVE descendants(set_key) AS (
            SELECT set_key FROM core_content_sets WHERE parent_key=?
            UNION SELECT g.set_key FROM core_content_sets g JOIN descendants d ON d.set_key=g.parent_key
            ) SELECT 1 FROM core_content_members m JOIN descendants d USING(set_key) WHERE m.entry_id=e.entry_id)";$args[]=$node;
    }
    if (isset($s['entry'])) {$where[]='e.entry_id=?';$args[]=$s['entry'];}
    if ($id!==null) {$where[]='e.entry_id=?';$args[]=cms_content_id($id);}
    if ($s['conditions']) {
        $fields=cms_content_filter_fields($db,$s['type'],$s['conditions'],$public);
        foreach($s['conditions'] as $c) {
            try {$c=cms_content_condition_normalize($c,$fields,$public);}
            catch(InvalidArgumentException $e) {return ['0',[]];}
            $key=$c['field'];$op=$c['op'];$value=$c['value'];
            $shared=str_starts_with($key,'@');$binding=$shared?substr($key,1):$key;
            $match=($shared?'f.parameter_key=?':'f.field_key=?').' AND f.archived=0'.($public?' AND f.public=1 AND f.searchable=1':'');
            if (cms_content_choice_type($fields[$key]['field_type'])) {
                $where[]='EXISTS (SELECT 1 FROM core_content_choice_values cv JOIN core_content_fields f USING(type_key,field_key)
                    WHERE cv.entry_id=e.entry_id AND cv.type_key=e.type_key AND '.$match.' AND cv.option_key=?)';
                $args[]=$binding;$args[]=$value;continue;
            }
            $condition=match($op) {
                '='=>'v.value=?',
                '~'=>'instr(v.value,?)>0',
                '>=','<=','>','<'=>'v.order_key IS NOT NULL AND v.order_key '.$op.' ?',
                default=>throw new LogicException('Invalid normalized operator.')
            };
            $where[]='EXISTS (SELECT 1 FROM core_content_values v JOIN core_content_fields f USING(type_key,field_key)
                WHERE v.entry_id=e.entry_id AND v.type_key=e.type_key AND '.$match.' AND '.$condition.')';
            $args[]=$binding;$args[]=in_array($op,['=','~'],true)?$value:cms_content_order_key($fields[$key]['field_type'],$value);
        }
    }
    return [$where?implode(' AND ',$where):'1',$args];
}
function cms_content_from(PDO $db,array $selection,bool $public=true,?string $id=null,?string $locale=null,?int $actor=null): array {
    return cms_content_union_from($db,[$selection],$public,$id,$locale,$actor);
}
function cms_content_union_from(PDO $db,array $selections,bool $public=true,?string $id=null,?string $locale=null,?int $actor=null,bool $moderating=false,?array $entryIds=null): array {
    $parts=[];$args=[];
    foreach($selections as $selection) {
        [$where,$bind]=cms_content_predicate($db,$selection,$public,$id,$actor,$moderating);
        $parts[]='('.$where.')';array_push($args,...$bind);
    }
    $where=$parts?'('.implode(' OR ',$parts).')':'0';
    $entries='core_content_entries e';$entryArgs=[];
    if ($entryIds===[]) $where='0 AND ('.$where.')';
    if ($entryIds) {
        // Drive the join from the small page of IDs, including on very large public sections.
        $values=implode(',',array_fill(0,count($entryIds),'(?)'));
        $entries='(VALUES '.$values.') wanted CROSS JOIN core_content_entries e ON e.entry_id=wanted.column1';
        $entryArgs=$entryIds;
    }
    return cms_content_query_from($entries,$entryArgs,$where,$args,$locale);
}
// All ordinary and provenance-aware source reads use the same joins.
function cms_content_query_from(string $entries,array $entryArgs,string $where,array $args,?string $locale): array {
    $join=$locale===null?'':' LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?';
    if ($locale!==null) array_unshift($args,cms_language($locale));
    return [' FROM '.$entries.' JOIN core_content_types t ON t.type_key=e.type_key'.$join.' WHERE '.$where,[...$entryArgs,...$args]];
}
// Source plans retain the canonical read predicate and separate point identity.
// Identical conditions and actors share one compilation in this operation.
function cms_content_source_plan(PDO $db,array $sources): array {
    $plan=$compiled=[];
    foreach($sources as $index=>$source) {
        $c=$source['config'];$actor=$source['actor'];
        if (!isset(cms_presentation_catalog()['collections'][$c['view']??''])) throw new LogicException('Collection source required.');
        $scope=cms_content_predicate_input($c);$entry=$scope['entry']??null;
        unset($scope['entry'],$c['entry']);
        $key=serialize([$actor,$scope]);
        [$where,$bind]=$compiled[$key]??=cms_content_predicate($db,$c,true,null,$actor);
        $plan[$index]=[$where,$bind,$entry];
    }
    return $plan;
}
// Equal predicates are grouped; point sources with equal predicates use a
// VALUES-driven indexed join, rather than repeating the entire permission test.
function cms_content_source_groups(array $plan): iterable {
    $groups=[];
    foreach($plan as $index=>[$where,$bind,$entry]) {
        if (!is_int($index)||$index<0) throw new LogicException('Invalid source priority.');
        $key=serialize([$where,$bind,$entry===null]);
        if (!isset($groups[$key])) $groups[$key]=['where'=>$where,'bind'=>$bind,'points'=>[],'index'=>$index];
        if ($entry!==null) $groups[$key]['points'][$entry]??=$index;
    }
    foreach($groups as $g) {
        if (!$g['points']) {yield $g;continue;}
        $size=max(1,intdiv(max(2,798-count($g['bind'])),2));
        foreach(array_chunk($g['points'],$size,true) as $points) yield array_replace($g,['points'=>$points]);
    }
}
function cms_content_source_group_from(array $group,?string $locale): array {
    $entries='core_content_entries e';$entryArgs=[];$where=$group['where'];$bind=$group['bind'];$priority=(string)$group['index'];
    $points=$group['points'];
    if (count($points)===1) {
        $where.=' AND e.entry_id=?';$bind[]=array_key_first($points);$priority=(string)reset($points);
    } elseif ($points) {
        $entries='(VALUES '.implode(',',array_fill(0,count($points),'(?,?)')).') wanted CROSS JOIN core_content_entries e ON e.entry_id=wanted.column1';
        foreach($points as $entry=>$index) array_push($entryArgs,$entry,$index);
        $priority='wanted.column2';
    }
    [$from,$args]=cms_content_query_from($entries,$entryArgs,$where,$bind,$locale);
    return [$from,$args,$priority];
}
function cms_content_source_batch_from(array $groups,string $locale): array {
    if (count($groups)===1) return cms_content_source_group_from($groups[0],$locale);
    $parts=$bind=[];
    foreach($groups as $group) {
        [$from,$args,$priority]=cms_content_source_group_from($group,null);
        $parts[]='SELECT e.entry_id,'.$priority.' AS source_index'.$from;
        array_push($bind,...$args);
    }
    $union='SELECT entry_id,min(source_index) AS source_index FROM ('.implode(' UNION ALL ',$parts).') GROUP BY entry_id';
    [$from,$args]=cms_content_query_from('('.$union.') wanted CROSS JOIN core_content_entries e ON e.entry_id=wanted.entry_id',$bind,'1',[],$locale);
    return [$from,$args,'wanted.source_index'];
}
function cms_content_source_batches(array $plan,string $locale): iterable {
    $groups=[];$binds=0;$subqueries=0;
    foreach(cms_content_source_groups($plan) as $group) {
        $width=count($group['bind'])+2*count($group['points']);
        // Each ACL predicate expands several recursive views. A wide compound
        // SELECT can exceed SQLite's expanded subquery limit even with very
        // few bind parameters (observed on 3.54.1). Budget repeated SQL shapes
        // independently of the VALUES batch; do not truncate the source list.
        $cost=1+preg_match_all('/\bSELECT\b/i',$group['where']);
        if ($groups&&(count($groups)>=4||$subqueries+$cost>32||$binds+$width>798)) {
            yield cms_content_source_batch_from($groups,$locale);$groups=[];$binds=0;$subqueries=0;
        }
        $groups[]=$group;$binds+=$width;$subqueries+=$cost;
    }
    if ($groups) yield cms_content_source_batch_from($groups,$locale);
}
// Owner-side collection choices and validation share one catalogue. A retained
// private/disabled source is a configuration reference, never a public grant.
function cms_content_collection_catalog(PDO $db,?array $ids=null): array {
    $out=[];
    $batches=$ids===null?[null]:array_chunk(array_values(array_unique($ids)),400);
    foreach($batches as $batch) {
        $sql="SELECT b.id,b.config_json,p.title FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
            WHERE b.module_id='@content'";
        if($batch!==null) $sql.=' AND b.id IN ('.implode(',',array_fill(0,count($batch),'?')).')';
        foreach(cms_query($db,$sql.' ORDER BY p.position,b.position,b.id',$batch??[]) as $row) {
            try {
                $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
                if(!is_array($c)||!isset(cms_presentation_catalog()['collections'][$c['view']??''])) continue;
                $name=($c['title']??'')!==''?$c['title']:html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8');
                $out[(int)$row['id']]=$name.' · #'.$row['id'];
            } catch(JsonException|InvalidArgumentException $e) {continue;}
        }
    }
    return $out;
}
// A public collection source is shared by feeds and distribution. Scope and
// visibility are evaluated against the current placement, not a stored URL.
function cms_content_public_placement_sql(bool $localOnly,int $count=1): string {
    if ($count<1) throw new InvalidArgumentException('Empty placement batch.');
    $ids=implode(',',array_fill(0,$count,'?'));
    return "SELECT b.id,b.revision,b.scope_key,b.config_json,p.uid,p.slug,s.host_origin,s.route_path
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        WHERE b.id IN ($ids) AND b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1
        AND p.module='no/module' AND ".cms_placement_access_read_predicate('b.id')[0]." AND ".($localOnly?cms_site_section_visible_sql():cms_site_section_active_sql('p'));
}
// Decode and validate the same placement scope, then read the live anonymous
// type and group visibility in sets. Never reuse a snapshot across calls.
function cms_content_public_placements(PDO $db,array $ids,bool $localOnly): array {
    $ids=array_values(array_unique($ids));$out=[];
    foreach(array_chunk($ids,400) as $batch) {
        $candidates=[];$types=[];$groups=[];
        $args=$localOnly?[...$batch,cms_site_section_host_key()]:$batch;
        foreach(cms_query($db,cms_content_public_placement_sql($localOnly,count($batch)),$args) as $row) {
            try {
                $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
                if (!is_array($config)||!is_string($config['type']??null)||!is_string($config['set']??null)||in_array($config['view']??'',['component','form'],true)||cms_content_selection_scope($config)!==$row['scope_key']) continue;
                $candidates[(int)$row['id']]=$row+['config'=>$config];
                if ($config['type']!=='') $types[$config['type']]=true;
                if ($config['set']!=='') $groups[$config['set']]=true;
            } catch (InvalidArgumentException|JsonException $e) {continue;}
        }
        $visibleTypes=$visibleGroups=[];
        if ($types) $visibleTypes=array_fill_keys(cms_query($db,"SELECT a.type_key FROM core_content_access a JOIN core_content_types t ON t.type_key=a.type_key WHERE a.visibility='public' AND t.enabled=1 AND a.type_key IN (".implode(',',array_fill(0,count($types),'?')).')',array_keys($types))->fetchAll(PDO::FETCH_COLUMN),true);
        if ($groups) $visibleGroups=array_fill_keys(cms_query($db,'WITH RECURSIVE '.cms_content_public_sets_sql().' SELECT set_key FROM visible_groups WHERE set_key IN ('.implode(',',array_fill(0,count($groups),'?')).')',array_keys($groups))->fetchAll(PDO::FETCH_COLUMN),true);
        foreach($batch as $id) {
            if (!isset($candidates[$id])) continue;
            $row=$candidates[$id];$config=$row['config'];
            if (($config['type']!==''&&!isset($visibleTypes[$config['type']]))||($config['set']!==''&&!isset($visibleGroups[$config['set']]))) continue;
            $out[$id]=$row;
        }
    }
    return $out;
}
function cms_content_public_placement(PDO $db,int $id,bool $localOnly): ?array {
    return cms_content_public_placements($db,[$id],$localOnly)[$id]??null;
}
function cms_content_placement_path(array $row,?string $home=null): string {
    $home??=$GLOBALS['Config']->indexPage??'index';
    return $row['route_path']??('/'.($row['slug']===$home?'':rawurlencode($row['slug'])));
}
function cms_content_public_entry(PDO $db,array $selection,string $id,?int $actor=null): ?array {
    [$from,$args]=cms_content_from($db,$selection,true,$id,null,$actor);
    return cms_query($db,'SELECT e.*,(SELECT body FROM core_content_documents WHERE subject=e.entry_id) AS body,t.comments,t.moderated'.$from,$args)->fetch()?:null;
}
function cms_content_page(PDO $db,array $selection,int $number,int $size,bool $public=true,?string $id=null,?string $locale=null,?int $actor=null,?array $selections=null,bool $moderating=false,?array $policy=null): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $s=cms_content_selection($selection);[$from,$args]=cms_content_union_from($db,$selections??[$selection],$public,$id,$locale,$actor,$moderating);
    // A detail predicate fixes the unique entry_id in every union branch.
    // The authorized row itself supplies its exact total (zero or one).
    $total=$id===null?(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn():0;
    $window=cms_page_window($total,$number,$size);$pages=$window['pages'];$number=$window['number'];
    if ($id===null&&$total===0) return ['items'=>[],'total'=>0,'pages'=>1,'number'=>1];
    if ($id===null) {
        $field=cms_content_sort_field($db,$s);
        [$order,$orderArgs]=cms_content_order_clause($selection,$locale!==null,$field,$policy);
        $tail=' ORDER BY '.$order.' LIMIT ? OFFSET ?';
        $bind=[...$args,...$orderArgs,$size,$window['offset']];
    } else {
        $tail='';$bind=$args;
    }
    $cols='e.entry_id,e.type_key,e.title,e.summary,e.locale,e.author_id,e.state,e.publish_at,e.created_at,e.updated_at,e.revision,e.discussion_closed,e.position,(SELECT p.slug FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid WHERE cp.entry_id=e.entry_id) AS page_slug';
    if ($id!==null) $cols.=',(SELECT body FROM core_content_documents WHERE subject=e.entry_id) AS body';
    if ($locale!==null) $cols.=cms_content_translation_columns($id!==null);
    $items=cms_query($db,'SELECT '.$cols.',t.comments,t.moderated,t.title AS type_title,t.title_i18n,(SELECT login FROM core_accounts WHERE id=e.author_id) AS author'.$from.$tail,$bind)->fetchAll();
    if ($id!==null) $total=count($items);
    if ($locale!==null) $items=array_map('cms_content_localize_row',$items);
    return compact('items','total','pages','number');
}
// Neighbors use exactly the same authorization, conditions and SQL ordering as the collection.
function cms_content_neighbors(PDO $db,array $selection,string $id,string $locale,?int $actor=null,bool $withPosition=false,?array $policy=null): array {
    $id=cms_content_id($id);$s=cms_content_selection($selection);
    [$from,$args]=cms_content_from($db,$selection,true,null,$locale,$actor);
    $field=cms_content_sort_field($db,$s);
    [$order,$orderArgs]=cms_content_order_clause($selection,true,$field,$policy);
    $counts=$withPosition?',row_number() OVER sequence AS ordinal,count(*) OVER () AS total':'';
    $title="coalesce(nullif(tr.title,''),e.title)";
    $sql="SELECT previous_id,next_id,previous_title,next_title".($withPosition?',ordinal,total':'').
        " FROM (SELECT e.entry_id".$counts.",lag(e.entry_id) OVER sequence AS previous_id,
        lead(e.entry_id) OVER sequence AS next_id,lag($title) OVER sequence AS previous_title,
        lead($title) OVER sequence AS next_title".$from.' WINDOW sequence AS (ORDER BY '.$order.')) WHERE entry_id=?';
    return cms_query($db,$sql,[...$args,...$orderArgs,$id])->fetch()?:['previous_id'=>null,'next_id'=>null];
}
function cms_content_public_entries(PDO $db,array $selection,?string $locale=null,?int $actor=null): iterable {
    [$from,$args]=cms_content_from($db,$selection,true,null,$locale,$actor);
    $columns='e.*,(SELECT body FROM core_content_documents WHERE subject=e.entry_id) AS body,(SELECT p.slug FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid WHERE cp.entry_id=e.entry_id) AS page_slug'.($locale===null?'':cms_content_translation_columns(true));
    foreach(cms_query($db,'SELECT '.$columns.$from.' ORDER BY e.entry_id',$args) as $row)
        yield $locale===null?$row:cms_content_localize_row($row);
}
// The current configuration and visibility decide whether a file can be
// delivered. No cached placement or stored public flag is sufficient.
// Resolve multiple targets using the same authorized selection as rendering.
// Local preference changes ordering, not visibility. No result or permission
// cache survives this call; a subsequent read evaluates current state again.
function cms_content_public_locations(PDO $db,array $ids,?string $locale=null,bool $localOnly=false,?int $actor=null,bool $discussion=false,bool $preferLocal=false): array {
    $remaining=array_fill_keys(array_map('cms_content_id',$ids),true);if (!$remaining) return [];
    $host=cms_site_section_host_key();
    $out=$discussion||($localOnly&&$host!=='')?[]:cms_content_page_locations($db,array_keys($remaining),$locale,$actor);
    $remaining=array_diff_key($remaining,$out);if (!$remaining) return $out;
    require_once __DIR__.'/site-section-routes.php';
    $allowed=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    $args=$localOnly?[$host]:[];
    $scopeSql='';
    if ($actor!==null) {[$predicate,$scopeArgs]=cms_content_page_scope_predicate('p',$actor);$scopeSql=' AND ('.$predicate.')';array_push($args,...$scopeArgs);}
    $localPages=$localOnly&&$host!==''?' AND s.page_uid IS NOT NULL':'';
    $order='p.position,b.position,b.id';
    if (!$localOnly&&$preferLocal) {
        $order="CASE WHEN coalesce(s.host_origin,'')=? THEN 0 ELSE 1 END,".$order;
        $args[]=$host;
    }
    $title=$locale===null?'e.title':"coalesce(nullif(tr.title,''),e.title)";
    $rows=cms_query($db,"SELECT b.id,b.revision,b.scope_key,b.config_json,p.slug,p.uid,s.page_uid AS section_uid,s.host_origin,s.route_path FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access IN ($allowed) AND p.published=1 AND p.module='no/module' AND ".($localOnly?cms_site_section_visible_sql($actor===null):cms_site_section_active_sql('p',$actor===null)).$localPages.$scopeSql." ORDER BY ".$order,$args);
    foreach($rows as $b) {
        try {
            $c=json_decode($b['config_json'],true,32,JSON_THROW_ON_ERROR);
            if (!is_array($c)||cms_content_selection_scope($c)!==$b['scope_key']) continue;
            $extra='';
            if ($discussion) {
                require_once __DIR__.'/theme-fields.php';
                if (!isset(cms_theme_collection_contracts()[$c['view']??''])||!cms_content_output_enabled(cms_content_layout_config($c),$c['view'],'discussion')) continue;
                $extra=' AND t.comments<>0';
            }
            if (($c['view']??'')==='component') $extra.=" AND e.component_json<>'{}'";
            [$from,$bind]=cms_content_from($db,cms_content_placed_selection($b+['config'=>$c]),true,null,$locale,$actor);
            foreach(array_chunk(array_keys($remaining),400) as $batch) {
                $sql='SELECT e.entry_id,'.$title.' AS title'.$from.$extra.' AND e.entry_id IN ('.implode(',',array_fill(0,count($batch),'?')).')';
                foreach(cms_query($db,$sql,[...$bind,...$batch]) as $entry) {
                    $id=$entry['entry_id'];$out[$id]=['block'=>(int)$b['id'],'slug'=>$b['slug'],'title'=>$entry['title'],'host_origin'=>$b['host_origin'],'section_uid'=>$b['section_uid'],'route_path'=>$b['route_path'],'page_uid'=>$b['uid']];
                    unset($remaining[$id]);
                }
            }
            if (!$remaining) break;
        } catch(InvalidArgumentException|JsonException $e) {continue;}
    }
    return $out;
}
function cms_content_public_location(PDO $db,string $id,?string $locale=null,bool $localOnly=false,?int $actor=null,bool $discussion=false): ?array {
    return cms_content_public_locations($db,[$id],$locale,$localOnly,$actor,$discussion)[$id]??null;
}
function cms_content_has_public_placement(PDO $db,string $id): bool {return cms_content_public_location($db,$id)!==null;}
