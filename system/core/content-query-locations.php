<?php
// Internal companion of content-query.php; loaded by its existing entry.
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
function cms_content_public_placement_sql(bool $localOnly,int $count=1,?PDO $db=null): string {
    if ($count<1) throw new InvalidArgumentException('Empty placement batch.');
    $ids=implode(',',array_fill(0,$count,'?'));
    return "SELECT b.id,b.revision,b.scope_key,b.config_json,p.uid,p.slug,s.host_origin,s.route_path
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        WHERE b.id IN ($ids) AND b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1
        AND p.module='no/module' AND ".cms_placement_access_read_predicate('b.id')[0]." AND ".($localOnly?cms_site_section_visible_sql(true,$db):cms_site_section_active_sql('p',true,$db));
}
// Decode and validate the same placement scope, then read the live anonymous
// type and group visibility in sets. Never reuse a snapshot across calls.
function cms_content_public_placements(PDO $db,array $ids,bool $localOnly): array {
    if (!$ids) return [];
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_content_public_placements($db,$ids,$localOnly));
    $ids=array_values(array_unique($ids));$out=[];
    foreach(array_chunk($ids,400) as $batch) {
        $candidates=[];$types=[];$groups=[];
        $args=$localOnly?[...$batch,cms_site_section_host_key()]:$batch;
        foreach(cms_query($db,cms_content_public_placement_sql($localOnly,count($batch),$db),$args) as $row) {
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
    if(!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_content_page(
        $db,$selection,$number,$size,$public,$id,$locale,$actor,$selections,$moderating,$policy));
    $s=cms_content_selection($selection);
    [$where,$scopeArgs]=cms_content_union_predicate($db,$selections??[$selection],$public,$id,$actor,$moderating);
    // A detail predicate fixes a unique entry. For a list, count the same
    // authorized identities without joining or reading their translations.
    $total=0;
    if($id===null) {
        [$countFrom,$countArgs]=cms_content_predicate_entries_from($where,$scopeArgs,null,null);
        $total=(int)cms_query($db,'SELECT count(*)'.$countFrom,$countArgs)->fetchColumn();
    }
    $window=cms_page_window($total,$number,$size);$pages=$window['pages'];$number=$window['number'];
    if ($id===null&&$total===0) return ['items'=>[],'total'=>0,'pages'=>1,'number'=>1];
    [$from,$args]=cms_content_predicate_entries_from($where,$scopeArgs,$locale,null);
    if ($id===null) {
        $field=cms_content_sort_field($db,$s);
        [$order,$orderArgs]=cms_content_order_clause($selection,$locale!==null,$field,$policy,$db);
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
    if(!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_content_neighbors(
        $db,$selection,$id,$locale,$actor,$withPosition,$policy));
    $id=cms_content_id($id);$s=cms_content_selection($selection);
    [$from,$args]=cms_content_from($db,$selection,true,null,$locale,$actor);
    $field=cms_content_sort_field($db,$s);
    [$order,$orderArgs]=cms_content_order_clause($selection,true,$field,$policy,$db);
    $counts=$withPosition?',row_number() OVER sequence AS ordinal,count(*) OVER () AS total':'';
    $title="coalesce(nullif(tr.title,''),e.title)";
    $sql="SELECT previous_id,next_id,previous_title,next_title".($withPosition?',ordinal,total':'').
        " FROM (SELECT e.entry_id".$counts.",lag(e.entry_id) OVER sequence AS previous_id,
        lead(e.entry_id) OVER sequence AS next_id,lag($title) OVER sequence AS previous_title,
        lead($title) OVER sequence AS next_title".$from.' WINDOW sequence AS (ORDER BY '.$order.')) AS ordered WHERE entry_id=?';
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
    if (!$ids) return [];
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_content_public_locations($db,$ids,$locale,$localOnly,$actor,$discussion,$preferLocal));
    $remaining=array_fill_keys(array_map('cms_content_id',$ids),true);
    $host=cms_site_section_host_key();
    $out=$discussion||($localOnly&&$host!=='')?[]:cms_content_page_locations($db,array_keys($remaining),$locale,$actor);
    $remaining=array_diff_key($remaining,$out);if (!$remaining) return $out;
    require_once __DIR__.'/site-section-routes.php';
    $allowed=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    $args=$localOnly?[$host]:[];
    $scopeSql='';
    if ($actor!==null) {[$predicate,$scopeArgs]=cms_content_page_scope_predicate('p',$actor,$db);$scopeSql=' AND ('.$predicate.')';array_push($args,...$scopeArgs);}
    $localPages=$localOnly&&$host!==''?' AND s.page_uid IS NOT NULL':'';
    $order='p.position,b.position,b.id';
    if (!$localOnly&&$preferLocal) {
        $order="CASE WHEN coalesce(s.host_origin,'')=? THEN 0 ELSE 1 END,".$order;
        $args[]=$host;
    }
    $title=$locale===null?'e.title':"coalesce(nullif(tr.title,''),e.title)";
    $rows=cms_query($db,"SELECT b.id,b.revision,b.scope_key,b.config_json,p.slug,p.uid,s.page_uid AS section_uid,s.host_origin,s.route_path FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access IN ($allowed) AND p.published=1 AND p.module='no/module' AND ".($localOnly?cms_site_section_visible_sql($actor===null,$db):cms_site_section_active_sql('p',$actor===null,$db)).$localPages.$scopeSql." ORDER BY ".$order,$args);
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
