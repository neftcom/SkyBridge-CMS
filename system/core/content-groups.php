<?php
// SPDX-License-Identifier: MIT
// The recursive tree is shared by collections, direct pages, feeds and search.
// A closed ancestor closes its entire subtree; a cycle without a root is never visible.
function cms_content_public_sets_sql(): string {
    return 'visible_groups(set_key) AS (SELECT set_key FROM core_content_sets WHERE parent_key IS NULL AND public=1
        UNION SELECT g.set_key FROM core_content_sets g JOIN visible_groups v ON v.set_key=g.parent_key WHERE g.public=1)';
}
function cms_content_group_gate_sql(): string {
    return '(t.catalog_required=0 OR EXISTS(WITH RECURSIVE '.cms_content_public_sets_sql().'
        SELECT 1 FROM core_content_members m JOIN visible_groups v USING(set_key) JOIN core_content_sets g USING(set_key)
        WHERE m.entry_id=e.entry_id AND g.kind=\'catalog\'))';
}
function cms_content_group_predicate(bool $public): string {
    $visible=$public?cms_content_public_sets_sql().',':'';
    $gate=$public?' JOIN visible_groups v USING(set_key)':'';
    return 'EXISTS(WITH RECURSIVE '.$visible.' tree(key) AS (
        SELECT g.set_key FROM core_content_sets g'.$gate.' WHERE g.set_key=?
        UNION SELECT g.set_key FROM core_content_sets g JOIN tree t ON t.key=g.parent_key'.$gate.'
        ) SELECT 1 FROM core_content_members m JOIN tree t ON t.key=m.set_key WHERE m.entry_id=e.entry_id)';
}
function cms_content_group_available(PDO $db,string $key,bool $catalog=false): bool {
    if ($key==='') return !$catalog;
    return cms_query($db,'WITH RECURSIVE '.cms_content_public_sets_sql().' SELECT 1 FROM visible_groups v
        JOIN core_content_sets g USING(set_key) WHERE g.set_key=?'.($catalog?" AND g.kind='catalog'":''),[$key])->fetchColumn()!==false;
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
        if (!preg_match('/^(?:[a-z][a-z0-9_-]{0,62}|@p-[a-f0-9]{32})$/D',$field)||($s['type']===''&&!str_starts_with($field,'@')))
            throw new InvalidArgumentException('Filter field unavailable.');
        $condition=['field'=>$field,'op'=>'=','value'=>cms_plain_text($value,16384)];
        $fields=cms_content_filter_fields($db,$s['type'],[$condition]);
        if (in_array($fields[$field]['field_type']??null,['text','textarea'],true)) $condition['op']='~';
        $condition=cms_content_condition_normalize($condition,$fields);
        $base['filter_text']=cms_content_condition_text([...$s['conditions'],$condition]);
    }
    return $base;
}
