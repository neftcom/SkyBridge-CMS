<?php
// Internal companion of content-query.php; loaded by its existing entry.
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
        $entries='(VALUES '.cms_database_values(count($points),['string','int']).') wanted CROSS JOIN core_content_entries e';
        $where='('.$where.') AND e.entry_id=wanted.column1';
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
    $union='SELECT entry_id,min(source_index) AS source_index FROM ('.implode(' UNION ALL ',$parts).') AS sources GROUP BY entry_id';
    [$from,$args]=cms_content_query_from('('.$union.') wanted CROSS JOIN core_content_entries e',$bind,'e.entry_id=wanted.entry_id',[],$locale);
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
// An ordered first window across arbitrarily many authorized sources. Reuse
// the common source planner, not a wide OR, per-source scan or total count.
// Each batch contains unique IDs and their earliest source priority. Since
// order is a total order over entries, a global top-N entry must also be in
// the top N of every batch containing it. Merge only bounded candidate IDs
// using the identical native ordering (including pins, collation, field
// values and activity); never approximate this order in PHP.
function cms_content_ordered_source_window(PDO $db,array $sources,array $selection,string $locale,int $size,?array $policy=null,?string $entryId=null): array {
    if(!$db->inTransaction()) throw new LogicException('Source window requires a snapshot.');
    if($size<1||$size>400) throw new InvalidArgumentException('Invalid source window size.');
    if($entryId!==null) $entryId=cms_content_id($entryId);
    $plan=cms_content_source_plan($db,$sources);
    if(!$plan) return [];
    $field=cms_content_sort_field($db,cms_content_selection($selection));
    [$order,$orderArgs]=cms_content_order_clause($selection,true,$field,$policy,$db);
    $best=[];
    foreach(cms_content_source_batches($plan,$locale) as [$from,$bind,$priority]) {
        if($entryId!==null) {$from.=' AND e.entry_id=?';$bind[]=$entryId;}
        $batch=cms_query($db,'SELECT e.entry_id,'.$priority.' AS source_index'.$from.' ORDER BY '.$order.' LIMIT ?',
            [...$bind,...$orderArgs,$size])->fetchAll();
        if(!$batch) continue;
        $hadBest=(bool)$best;$added=false;
        foreach($batch as $row) {
            $id=$row['entry_id'];$index=(int)$row['source_index'];
            if(!isset($best[$id])) {$best[$id]=$index;$added=true;}
            elseif($index<$best[$id]) $best[$id]=$index;
        }
        // The first batch is already sorted. An overlapping batch which
        // changes only provenance does not change order.
        if(!$hadBest||!$added) continue;
        [$mergeFrom,$mergeArgs]=cms_content_predicate_entries_from('1=1',[],$locale,array_keys($best));
        $ids=cms_query($db,'SELECT e.entry_id'.$mergeFrom.' ORDER BY '.$order.' LIMIT ?',
            [...$mergeArgs,...$orderArgs,$size])->fetchAll(PDO::FETCH_COLUMN);
        $ordered=[];foreach($ids as $id) $ordered[$id]=$best[$id];
        $best=$ordered;
    }
    return $best;
}
