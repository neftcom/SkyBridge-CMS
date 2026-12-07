<?php
// Internal companion of content-admin.php; reference projections.
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-search.php';
// Owner-only read model. Source field, target type and exclusions come from
// the database, not from a browser-provided target type or SQL expression.
function cms_content_reference_choices(PDO $db,array $query): array {
    if(!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_content_reference_choices($db,$query));
    $type=cms_content_key($query['ctype']??null);$key=cms_content_key($query['field']??null);
    $field=cms_content_field($db,$type,$key);
    if (!$field||(int)$field['archived']||!cms_content_reference_type($field['field_type']))
        throw new InvalidArgumentException('Reference field unavailable.');
    $self=$query['entry_id']??'';if ($self!=='') {
        $entry=cms_content_entry($db,cms_content_id($self));
        if (!$entry||$entry['type_key']!==$type) throw new InvalidArgumentException('Invalid source object.');
    }
    $q=cms_plain_text($query['q']??'',16384,true);$number=cms_content_revision($query['p']??1,1);
    $size=30;$where=['e.thread_id IS NULL','e.entry_id<>?'];$args=[$self];
    if ($field['target_type']!==null) {$where[]='e.type_key=?';$args[]=$field['target_type'];}
    $from=' FROM core_content_entries e WHERE '.implode(' AND ',$where);
    return cms_content_title_page($db,$q,'e.entry_id,e.type_key,e.title,e.state',$from,$args,
        cms_database_ascii_order_sql($db,'e.title').',e.entry_id',$number,$size);
}
function cms_content_incoming_model(PDO $db,string $id,int $number): array {
    $id=cms_content_id($id);$size=30;
    $from=' FROM core_content_links l JOIN core_content_entries e ON e.entry_id=l.entry_id JOIN core_content_fields f ON f.type_key=l.type_key AND f.field_key=l.field_key LEFT JOIN core_content_entries root ON root.entry_id=e.thread_id WHERE l.target_id=?';
    return cms_query_page($db,'SELECT count(*)'.$from,'SELECT coalesce(e.thread_id,l.entry_id) AS entry_id,l.type_key,l.field_key,coalesce(root.title,e.title) AS title,e.reply_no,e.state,f.title AS field_title,f.archived'.$from.' ORDER BY l.type_key,l.field_key,l.entry_id LIMIT ? OFFSET ?',[$id],$number,$size);
}
