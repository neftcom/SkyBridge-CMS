<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/locale.php';
require_once __DIR__.'/presentation-functions.php';
// The recursive tree is shared by collections, direct pages, feeds and search.
// A closed ancestor closes its entire subtree; a cycle without a root is never visible.
function cms_content_public_sets_sql(): string {
    return 'visible_groups(set_key) AS (SELECT set_key FROM core_content_sets WHERE parent_key IS NULL AND public=1
        UNION SELECT g.set_key FROM core_content_sets g JOIN visible_groups v ON v.set_key=g.parent_key WHERE g.public=1)';
}
function cms_content_group_gate_sql(): string {
    // A forum topic group has a companion catalog membership. Only a visible group may expose its topics.
    $placed="SELECT m.set_key FROM core_content_members m JOIN core_content_sets g USING(set_key)
        WHERE m.entry_id=e.entry_id AND g.kind='category' AND m.set_key GLOB 'sf_*'";
    return '((NOT EXISTS('.$placed.') OR EXISTS(WITH RECURSIVE '.cms_content_public_sets_sql().'
        '.$placed.' AND m.set_key IN (SELECT set_key FROM visible_groups))) AND (t.catalog_required=0 OR EXISTS(WITH RECURSIVE '.cms_content_public_sets_sql().'
        SELECT 1 FROM core_content_members m JOIN visible_groups v USING(set_key) JOIN core_content_sets g USING(set_key)
        WHERE m.entry_id=e.entry_id AND g.kind=\'catalog\')))';
}
function cms_content_group_predicate(bool $public): string {
    $visible=$public?cms_content_public_sets_sql().',':'';
    $gate=$public?' JOIN visible_groups v USING(set_key)':'';
    return 'EXISTS(WITH RECURSIVE '.$visible.' tree(key) AS (
        SELECT g.set_key FROM core_content_sets g'.$gate.' WHERE g.set_key=?
        UNION SELECT g.set_key FROM core_content_sets g JOIN tree t ON t.key=g.parent_key'.$gate.'
        ) SELECT 1 FROM core_content_members m JOIN tree t ON t.key=m.set_key WHERE m.entry_id=e.entry_id)';
}
// Definition validation is independent of the current public visibility.
function cms_content_group_defined(PDO $db,string $key,bool $catalog=false): bool {
    if ($key==='') return !$catalog;
    return cms_query($db,'SELECT 1 FROM core_content_sets WHERE set_key=?'.($catalog?" AND kind='catalog'":''),[$key])->fetchColumn()!==false;
}
function cms_content_group_available(PDO $db,string $key,bool $catalog=false): bool {
    if ($key==='') return !$catalog;
    return cms_query($db,'WITH RECURSIVE '.cms_content_public_sets_sql().' SELECT 1 FROM visible_groups v
        JOIN core_content_sets g USING(set_key) WHERE g.set_key=?'.($catalog?" AND g.kind='catalog'":''),[$key])->fetchColumn()!==false;
}
// One nested-collection tree relation, for public views and constructor.
function cms_content_placement_groups_many(PDO $db,array $blocks,string $locale,bool $public): array {
    foreach($blocks as $block) if (!is_int($block)||$block<1) throw new InvalidArgumentException('Invalid placement.');
    $blocks=array_values(array_unique($blocks));$out=[];
    $views=cms_presentation_sql_keys(cms_presentation_capability_keys('nested_groups'));
    $visible=$public?cms_content_public_sets_sql().',':'';
    $gate=$public?' JOIN visible_groups v ON v.set_key=g.set_key':'';
    foreach(array_chunk($blocks,400) as $batch) {
        $sql="WITH RECURSIVE ".$visible."wanted(block_id) AS (VALUES ".implode(',',array_fill(0,count($batch),'(?)'))."), tree(block_id,set_key) AS (
            SELECT b.id,g.set_key FROM wanted w CROSS JOIN core_page_blocks b ON b.id=w.block_id
            JOIN core_content_sets g ON g.set_key=json_extract(b.config_json,'$.set')
            WHERE b.module_id='@content' AND json_extract(b.config_json,'$.view') IN ($views) AND g.kind='catalog'
            UNION SELECT t.block_id,g.set_key FROM tree t JOIN core_content_sets g ON t.set_key=g.parent_key
            WHERE NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.set_key=g.set_key)
        ) SELECT tree.block_id,g.set_key,g.parent_key,g.title,g.title_i18n,g.kind FROM tree JOIN core_content_sets g USING(set_key)".$gate." ORDER BY tree.block_id,g.title,g.set_key";
        foreach(cms_query($db,$sql,$batch) as $r)
            $out[(int)$r['block_id']][$r['set_key']]=['parent'=>$r['parent_key'],'kind'=>$r['kind'],'title'=>cms_text_version($r['title'],$r['title_i18n'],$locale,4096)];
    }
    return $out;
}
function cms_content_placement_groups(PDO $db,int $block,string $locale,bool $public): array {
    return cms_content_placement_groups_many($db,[$block],$locale,$public)[$block]??[];
}
// Resolve the deepest visible membership inside the requested forum branch.
// Used after the topic has passed the normal read predicate, including direct
// search/aggregate links and last-activity links to topics in deeper branches.
function cms_forum_topic_group(PDO $db,string $topic,array $groups,string $branch): string {
    $best=$branch;$depth=-1;
    foreach(cms_content_members($db,$topic) as $key) {
        $cursor=$key;$steps=0;$seen=[];
        while($cursor!==$branch&&isset($groups[$cursor])&&!isset($seen[$cursor])) {
            $seen[$cursor]=true;$cursor=$groups[$cursor]['parent'];++$steps;
        }
        if ($cursor===$branch&&$steps>$depth) {$best=$key;$depth=$steps;}
    }
    return $best;
}
// Summarize visible topics and visible reply chains for all immediate children in one query.
function cms_forum_order_config(array $config): array {
    $order=$config['forum_order']??'title';$raw=$config['forum_positions']??'';
    if (!is_string($order)||!in_array($order,['title','position','activity'],true)||!is_string($raw))
        throw new InvalidArgumentException('Invalid subforum order.');
    $ids=[];
    foreach(preg_split('/[\s,]+/u',trim($raw),-1,PREG_SPLIT_NO_EMPTY) as $key) {
        cms_content_key($key);$ids[$key]=true;
    }
    return ['forum_order'=>$order,'forum_positions'=>implode("\n",array_keys($ids))];
}
function cms_forum_sort_children(array $keys,array $groups,array $activity,array $config): array {
    $c=cms_forum_order_config($config);$positions=array_flip(explode("\n",$c['forum_positions']));
    usort($keys,static function($a,$b) use($groups,$activity,$c,$positions) {
        $rank=match($c['forum_order']) {
            'position'=>($positions[$a]??PHP_INT_MAX)<=>($positions[$b]??PHP_INT_MAX),
            'activity'=>(int)($activity[$b]['stamp']??0)<=>(int)($activity[$a]['stamp']??0),
            default=>0
        };
        return $rank?:strcmp($groups[$a]['title'],$groups[$b]['title'])?:strcmp($a,$b);
    });
    return $keys;
}
function cms_forum_branch_activity(PDO $db,array $config,string $current,string $locale,?int $actor): array {
    [$from,$args]=cms_content_from($db,$config,true,null,$locale,$actor);
    $replyTree=cms_content_comment_tree(cms_content_comment_root('thread_id IN (SELECT entry_id FROM owned WHERE comments=1)'));
    $sql="WITH RECURSIVE ".cms_content_public_sets_sql().",
        children(branch,key) AS (
            SELECT g.set_key,g.set_key FROM core_content_sets g JOIN visible_groups USING(set_key)
            WHERE g.parent_key=? AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.set_key=g.set_key)
            UNION ALL SELECT c.branch,g.set_key FROM children c JOIN core_content_sets g ON g.parent_key=c.key
            JOIN visible_groups USING(set_key) WHERE NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.set_key=g.set_key)
        ), topics AS (SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title,
            coalesce(nullif(e.publish_at,0),e.created_at) AS stamp,t.comments,e.author_id".$from."),
        owned AS (SELECT DISTINCT c.branch,t.* FROM children c JOIN core_content_members m ON m.set_key=c.key
            JOIN topics t USING(entry_id)), ".$replyTree.",
        replies AS (SELECT entry_id,id,row_number() OVER(PARTITION BY entry_id ORDER BY id) AS position FROM visible),
        events AS (SELECT branch,entry_id,title,stamp,author_id,0 AS reply_no,0 AS position FROM owned
            UNION ALL SELECT o.branch,o.entry_id,o.title,r.created_at,r.author_id,r.reply_no,v.position FROM owned o
            JOIN replies v ON v.entry_id=o.entry_id JOIN core_content_entries r ON r.reply_no=v.id AND r.thread_id=v.entry_id),
        ranked AS (SELECT *,sum(reply_no=0) OVER(PARTITION BY branch) AS topics,count(*) OVER(PARTITION BY branch) AS posts,
            row_number() OVER(PARTITION BY branch ORDER BY stamp DESC,reply_no DESC,entry_id) AS ordinal FROM events)
        SELECT r.*,a.login AS author FROM ranked r LEFT JOIN core_accounts a ON a.id=r.author_id WHERE ordinal=1";
    return array_column(cms_query($db,$sql,[$current,...$args])->fetchAll(),null,'branch');
}
// Return only classifications of entries already selected by the normal ACL.
// Never reveal labels from inaccessible records or closed ancestors.
function cms_content_browse_groups_sql(string $from): string {
    return 'WITH RECURSIVE '.cms_content_public_sets_sql().', used(set_key) AS (
        SELECT m.set_key FROM core_content_members m JOIN (SELECT e.entry_id'.$from.') e USING(entry_id)
        JOIN visible_groups v USING(set_key)
        UNION SELECT g.parent_key FROM core_content_sets g JOIN used u USING(set_key) WHERE g.parent_key IS NOT NULL
        ) SELECT g.* FROM core_content_sets g JOIN used u USING(set_key) ORDER BY g.title,g.set_key';
}
function cms_content_browse_groups(PDO $db,array $selection,string $locale,?int $actor=null): array {
    [$from,$args]=cms_content_from($db,$selection,true,null,null,$actor);
    $rows=[];foreach(cms_query($db,cms_content_browse_groups_sql($from),$args) as $row) {
        $row['title']=cms_text_version($row['title'],$row['title_i18n'],$locale,4096);$rows[$row['set_key']]=$row;
    }
    return $rows;
}
// Filter metadata is derived from the same authorized base selection, not the entire schema.
function cms_content_browse_fields_sql(string $from,bool $shared): string {
    $cols=$shared?"'@'||p.parameter_key AS selector,p.title,p.title_i18n":'f.field_key AS selector,f.title,f.title_i18n';
    return 'SELECT DISTINCT '.$cols.' FROM core_content_fields f JOIN core_content_parameters p USING(parameter_key)
        WHERE f.archived=0 AND f.public=1 AND f.searchable=1 AND f.field_type NOT IN (\'file\',\'image\',\'reference\',\'references\')
        AND f.type_key IN (SELECT e.type_key'.$from.') ORDER BY selector';
}
function cms_content_browse_fields(PDO $db,array $selection,string $locale,?int $actor=null): array {
    $s=cms_content_selection($selection);[$from,$args]=cms_content_from($db,$selection,true,null,null,$actor);
    $out=[];foreach(cms_query($db,cms_content_browse_fields_sql($from,$s['type']===''),$args) as $row) $out[$row['selector']]=cms_text_version($row['title'],$row['title_i18n'],$locale,4096);
    return $out;
}
// Choice labels and accepted shared keys use the same authorized assignment projection.
function cms_content_browse_choices_sql(string $from,bool $shared): string {
    $selector=$shared?"'@'||f.parameter_key":'f.field_key';
    return 'SELECT '.$selector.' AS selector,o.option_key,o.title,o.title_i18n FROM core_content_choice_options o
        JOIN core_content_fields f USING(type_key,field_key)
        WHERE f.archived=0 AND f.public=1 AND f.searchable=1 AND f.field_type IN (\'choice\',\'choices\')
        AND f.type_key IN (SELECT e.type_key'.$from.') ORDER BY selector,o.position,o.option_key,f.type_key';
}
function cms_content_browse_choice_labels(iterable $rows,string $locale): array {
    $out=[];
    foreach($rows as $row) {
        $label=cms_text_version($row['title'],$row['title_i18n'],$locale,4096);
        $out[$row['selector']][$row['option_key']][$label]=true;
    }
    foreach($out as &$options) foreach($options as &$labels) $labels=implode(' / ',array_keys($labels));
    unset($options,$labels);
    return $out;
}
function cms_content_browse_choices(PDO $db,array $selection,string $locale,?int $actor=null): array {
    $s=cms_content_selection($selection);[$from,$args]=cms_content_from($db,$selection,true,null,null,$actor);
    return cms_content_browse_choice_labels(cms_query($db,cms_content_browse_choices_sql($from,$s['type']===''),$args),$locale);
}
// Trusted callers pass the placement configuration separately from visitor input.
// A visitor can only narrow an already authorized selection; never replace it.
function cms_content_browse_selection(PDO $db,array $base,array $input,string $locale,?int $actor=null): array {
    if (array_diff_key($input,array_fill_keys(['category','field','value'],true))) throw new InvalidArgumentException('Unknown browse input.');
    $s=cms_content_selection($base);$category=$input['category']??'';$field=$input['field']??'';$value=$input['value']??'';
    if (!is_string($category)||!is_string($field)||!is_string($value)||($field==='')!==($value===''))
        throw new InvalidArgumentException('Invalid browse input.');
    if ($category!=='') {
        $groups=cms_content_browse_groups($db,$base,$locale,$actor);
        if (($groups[$category]['kind']??null)!=='category') throw new InvalidArgumentException('Category unavailable.');
        $base['browse_category']=$category;
    }
    if ($field!=='') {
        if (!cms_block_query_value('mf',$field)||($s['type']===''&&!str_starts_with($field,'@')))
            throw new InvalidArgumentException('Filter field unavailable.');
        if ($s['type']!=='') {
            if (!cms_content_access_can_read($db,$s['type'],$actor)) throw new InvalidArgumentException('Filter field unavailable.');
        } elseif (!isset(cms_content_browse_fields($db,$base,$locale,$actor)[$field])) throw new InvalidArgumentException('Filter field unavailable.');
        $condition=['field'=>$field,'op'=>'=','value'=>cms_plain_text($value,16384)];
        $fields=cms_content_filter_fields($db,$s['type'],[$condition]);
        if (in_array($fields[$field]['field_type']??null,['text','textarea'],true)) $condition['op']='~';
        // A shared option is valid only on an assignment in the authorized base selection.
        if ($s['type']===''&&cms_content_choice_type($fields[$field]['field_type']??'')) {
            $fields[$field]['options']=cms_content_browse_choices($db,$base,$locale,$actor)[$field]??[];
        }
        $condition=cms_content_condition_normalize($condition,$fields);
        $base['filter_text']=cms_content_condition_text([...$s['conditions'],$condition]);
    }
    return $base;
}
