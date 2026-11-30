<?php
require_once __DIR__.'/material-value.php';
// The seed is trusted SQL from core callers, never a request parameter.
function cms_content_comment_tree(string $seed): string {
    return "visible(entry_id,id) AS ($seed
        UNION ALL SELECT c.entry_id,c.id FROM core_content_replies c
        JOIN visible v ON c.entry_id=v.entry_id AND c.parent_id=v.id WHERE c.state='published')";
}
function cms_content_comment_root(string $where): string {
    return "SELECT entry_id,id FROM core_content_replies WHERE parent_id IS NULL AND state='published' AND ".$where;
}
function cms_content_comment_search_sql(string $from): string {
    $selected="selected AS (SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title,e.type_key".$from." AND t.comments=1)";
    $root=cms_content_comment_root('entry_id IN (SELECT entry_id FROM selected)');
    return 'WITH RECURSIVE '.$selected.','.cms_content_comment_tree($root).'
        SELECT c.entry_id,c.id,c.body,c.created_at,s.title,
            row_number() OVER(PARTITION BY c.entry_id ORDER BY c.id) AS position,c.object_id,s.type_key
        FROM visible v JOIN core_content_replies c ON c.id=v.id
        JOIN selected s ON s.entry_id=v.entry_id ORDER BY c.entry_id,c.id';
}
function cms_content_comment_search_rows(PDO $db,array $selection,string $locale,?int $actor=null): iterable {
    [$from,$args]=cms_content_from($db,$selection,true,null,$locale,$actor);
    yield from cms_query($db,cms_content_comment_search_sql($from),$args);
}
// Quotes are projected from the currently visible same-thread parent, not
// copied into the child's storage. Hidden ancestors revoke all descendants.
function cms_content_comment_list_sql(): string {
    return 'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('entry_id=?')).
        ' SELECT c.id,c.parent_id,c.body,c.locale,c.created_at,a.login AS author,
            p.body AS quote_body,p.locale AS quote_locale,pa.login AS quote_author,c.object_id
        FROM visible v JOIN core_content_replies c ON c.id=v.id AND c.entry_id=v.entry_id
        LEFT JOIN core_accounts a ON a.id=c.author_id
        LEFT JOIN visible pv ON pv.id=c.parent_id AND pv.entry_id=c.entry_id
        LEFT JOIN core_content_replies p ON p.id=pv.id AND p.entry_id=pv.entry_id
        LEFT JOIN core_accounts pa ON pa.id=p.author_id
        ORDER BY c.id LIMIT ? OFFSET ?';
}
function cms_content_comment_number(int $position,int $size): int {
    if ($position<1||$size<1) throw new InvalidArgumentException('Invalid discussion position.');
    return intdiv($position-1,$size)+1;
}
function cms_content_comment_page(PDO $db,string $entry,int $comment,int $size): int {
    $sql='WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('entry_id=?')).
        ' SELECT count(*) FROM visible WHERE id<=?';
    $position=(int)cms_query($db,$sql,[cms_content_id($entry),$comment])->fetchColumn();
    return cms_content_comment_number(max(1,$position),$size);
}
function cms_content_moderation_state($state): string {
    if (!is_string($state)||!in_array($state,['pending','published','hidden'],true))
        throw new InvalidArgumentException('Invalid moderation state.');
    return $state;
}
function cms_content_moderation_query(string $state,string $type=''): array {
    $state=cms_content_moderation_state($state);
    $filter=$type===''?'':' AND e.type_key=?';
    if ($type!=='') cms_material_field_key($type);
    $sql="SELECT CASE WHEN e.thread_id IS NULL THEN 'entry' ELSE 'comment' END AS kind,
        coalesce(e.thread_id,e.entry_id) AS entry_id,coalesce(e.reply_no,0) AS comment_id,e.type_key,
        coalesce(root.title,e.title) AS title,e.body,e.locale,
        CASE WHEN e.thread_id IS NOT NULL AND e.state='archived' THEN 'hidden' ELSE e.state END AS state,
        e.discussion_closed,e.revision,e.created_at,a.login AS author
        FROM core_content_entries e LEFT JOIN core_content_entries root ON root.entry_id=e.thread_id
        LEFT JOIN core_accounts a ON a.id=e.author_id WHERE e.state=?".$filter;
    $stored=$state==='hidden'?'archived':$state;
    return [$sql,$type===''?[$stored]:[$stored,$type]];
}
function cms_content_moderation_page(PDO $db,string $state,string $type,int $number,int $size=40): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    [$sql,$args]=cms_content_moderation_query($state,$type);
    $total=(int)cms_query($db,'SELECT count(*) FROM ('.$sql.')',$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $items=cms_query($db,'SELECT * FROM ('.$sql.') AS queue ORDER BY queue.created_at DESC,queue.kind,queue.entry_id,queue.comment_id DESC LIMIT ? OFFSET ?',
        [...$args,$size,($number-1)*$size])->fetchAll();
    require_once dirname(__DIR__).'/public-search.php';
    foreach($items as &$row) {
        $row['preview']=$row['kind']==='entry'?sps_search_plain($row['body']):$row['body'];
        $row['date']=gmdate('Y-m-d H:i',(int)$row['created_at']).' UTC';
        unset($row['body']);
    }
    unset($row);
    return compact('items','total','pages','number','state','type');
}
// One moderation entry point. The controller selects the authorized kind;
// neither the submitted comment ID nor a table name selects its privileges.
function cms_content_moderate(PDO $db,string $kind,array $post): void {
    if (!in_array($kind,['entry','comment'],true)) throw new InvalidArgumentException('Invalid content kind.');
    $id=cms_content_id($post['entry_id']??null);$rev=cms_content_revision($post['revision']??null,1);
    $state=cms_content_moderation_state($post['state']??null);
    $write=static function(PDO $db) use($kind,$id,$rev,$state,$post) {
        $entry=$kind==='comment'?cms_query($db,'SELECT * FROM core_content_entries WHERE thread_id=? AND reply_no=?',[$id,cms_content_revision($post['comment_id']??null,1)])->fetch():cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$rev) throw new DomainException('Content changed.');
        $object=$entry['entry_id'];
        if ($state==='published'&&$kind==='comment') {
            cms_content_plain_input(cms_content_input_fields(4),['body'=>$entry['body']]);
            $key=$entry['type_key'];$fields=cms_content_active_fields($db,$key);
            // Required reply fields apply at creation, not retroactively to
            // existing comments. Stored values still use the common validator.
            $values=array_intersect_key(array_column(cms_content_values($db,$key,$object),'value','field_key'),$fields);
            cms_content_validate_values($db,$fields,$values,false,$object,false);
        }
        elseif ($state==='published') {
            $key=$entry['type_key'];$type=cms_content_type($db,$key);
            if (!$type||!(int)$type['enabled']) throw new DomainException('Content type unavailable.');
            $fields=cms_content_active_fields($db,$key);
            $values=array_intersect_key(array_column(cms_content_values($db,$key,$id),'value','field_key'),$fields);
            cms_content_validate_values($db,$fields,$values,true,$id,false);
            require_once dirname(__DIR__).'/editor-html.php';
            sps_editor_html_validate($entry['body']);
        }
        $next=$state==='hidden'?'archived':$state;$closed=$kind==='entry'&&isset($post['discussion_closed'])?1:0;
        if (cms_query($db,'UPDATE core_content_entries SET state=?,discussion_closed=?,updated_at=?,revision=revision+1
            WHERE entry_id=? AND revision=?',[$next,$closed,time(),$object,$rev])->rowCount()!==1)
            throw new DomainException('Content changed.');
        cms_content_history_append($db,$object);
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
