<?php
require_once __DIR__.'/material-value.php';
require_once __DIR__.'/operation-events.php';
require_once __DIR__.'/revision-records.php';
require_once __DIR__.'/query-page.php';
require_once __DIR__.'/search-text.php';
// The seed is trusted SQL from core callers, never a request parameter.
function cms_content_comment_tree(string $seed): string {
    return "visible(entry_id,id) AS ($seed
        UNION ALL SELECT c.thread_id,c.reply_no FROM core_content_entries c
        JOIN visible v ON c.thread_id=v.entry_id AND c.parent_reply=v.id WHERE c.state='published')";
}
function cms_content_comment_root(string $where): string {
    return "SELECT thread_id,reply_no FROM core_content_entries WHERE thread_id IS NOT NULL AND parent_reply IS NULL AND state='published' AND ".$where;
}
function cms_content_comment_search_sql(string $from): string {
    return cms_content_comment_projection_sql("SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title,e.type_key".$from.' AND t.comments=1');
}
// The selection CTE is produced by trusted core query builders. The same
// visible-reply traversal and ordinal are used for search and source unions.
function cms_content_comment_projection_sql(string $selected,bool $source=false): string {
    $root=cms_content_comment_root('thread_id IN (SELECT entry_id FROM selected)');
    return 'WITH RECURSIVE selected AS ('.$selected.'),'.cms_content_comment_tree($root).'
        SELECT c.thread_id AS entry_id,c.reply_no AS id,(SELECT body FROM core_content_documents WHERE subject=c.entry_id) AS body,c.created_at,s.title,
            row_number() OVER(PARTITION BY c.thread_id ORDER BY c.reply_no) AS position,c.entry_id AS object_id,s.type_key'.($source?',s.source_index':'').'
        FROM visible v JOIN core_content_entries c ON c.reply_no=v.id
        JOIN selected s ON s.entry_id=v.entry_id ORDER BY c.thread_id,c.reply_no';
}
function cms_content_comment_search_rows(PDO $db,array $selection,string $locale,?int $actor=null): iterable {
    [$from,$args]=cms_content_from($db,$selection,true,null,$locale,$actor);
    yield from cms_query($db,cms_content_comment_search_sql($from),$args);
}
// Quotes are projected from the currently visible same-thread parent, not
// copied into the child's storage. Hidden ancestors revoke all descendants.
function cms_content_comment_list_sql(): string {
    return 'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?')).
        ', ranked AS (SELECT entry_id,id,row_number() OVER (PARTITION BY entry_id ORDER BY id) AS ordinal FROM visible),
        request(number,size) AS (VALUES(?,?)),
        totals AS (SELECT count(*) AS total FROM ranked),
        limits AS (SELECT total,max(1,(total-1)/size+1) AS pages,number,size FROM totals CROSS JOIN request),
        meta AS (SELECT total,pages,max(1,min(number,pages)) AS number,size FROM limits),
        page_rows AS (SELECT c.reply_no AS id,c.parent_reply AS parent_id,(SELECT body FROM core_content_documents WHERE subject=c.entry_id) AS body,c.locale,c.created_at,a.login AS author,
            (SELECT body FROM core_content_documents WHERE subject=p.entry_id) AS quote_body,p.locale AS quote_locale,pa.login AS quote_author,c.entry_id AS object_id,pv.ordinal AS parent_position,c.revision,c.state
        FROM ranked v CROSS JOIN core_content_entries c ON c.reply_no=v.id AND c.thread_id=v.entry_id
        LEFT JOIN core_accounts a ON a.id=c.author_id
        LEFT JOIN ranked pv ON pv.id=c.parent_reply AND pv.entry_id=c.thread_id
        LEFT JOIN core_content_entries p ON p.reply_no=pv.id AND p.thread_id=pv.entry_id
        LEFT JOIN core_accounts pa ON pa.id=p.author_id
        WHERE v.ordinal>(SELECT (number-1)*size FROM meta) AND v.ordinal<=(SELECT number*size FROM meta))
        SELECT page_rows.*,meta.total,meta.pages,meta.number FROM meta LEFT JOIN page_rows ON 1 ORDER BY page_rows.id';
}
function cms_content_comment_number(int $position,int $size): int {
    return cms_page_number_at($position,$size);
}
function cms_content_comment_page(PDO $db,string $entry,int $comment,int $size): int {
    $sql='WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?')).
        ' SELECT count(*) FROM visible WHERE id<=?';
    $position=(int)cms_query($db,$sql,[cms_content_id($entry),$comment])->fetchColumn();
    return cms_content_comment_number(max(1,$position),$size);
}
// Only the view models expose public reply numbers and the moderation label.
function cms_content_reply_stats_sql(string $bind): string {
    return 'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root("thread_id IN ($bind)")).
        ', ranked AS (SELECT v.entry_id,c.reply_no,c.created_at,a.login AS author,
        row_number() OVER(PARTITION BY v.entry_id ORDER BY c.reply_no) AS position,
        count(*) OVER(PARTITION BY v.entry_id) AS total,
        row_number() OVER(PARTITION BY v.entry_id ORDER BY c.created_at DESC,c.reply_no DESC) AS rank
        FROM visible v JOIN core_content_entries c ON c.thread_id=v.entry_id AND c.reply_no=v.id
        LEFT JOIN core_accounts a ON a.id=c.author_id)
        SELECT entry_id,created_at,author,total,reply_no,position FROM ranked WHERE rank=1';
}
function cms_content_parent_visible_sql(): string {
    return "WITH RECURSIVE ancestors(reply_no,parent_reply,state) AS (
        SELECT reply_no,parent_reply,state FROM core_content_entries WHERE reply_no=? AND thread_id=?
        UNION ALL SELECT c.reply_no,c.parent_reply,c.state FROM core_content_entries c JOIN ancestors a ON a.parent_reply=c.reply_no WHERE c.thread_id=?
        ) SELECT count(*)>0 AND min(state='published')=1 FROM ancestors";
}
function cms_content_admin_replies_sql(): string {
    return "SELECT c.reply_no AS id,(SELECT body FROM core_content_documents WHERE subject=c.entry_id) AS body,c.revision,CASE c.state WHEN 'archived' THEN 'hidden' ELSE c.state END AS state,a.login AS author,c.entry_id AS object_id,c.parent_reply AS parent_id,c.locale,c.created_at
        FROM core_content_entries c LEFT JOIN core_accounts a ON a.id=c.author_id WHERE c.thread_id=? ORDER BY c.reply_no DESC LIMIT ? OFFSET ?";
}
function cms_content_discussion_page(PDO $db,string $id,int $number,int $size,bool $public): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $args=[cms_content_id($id)];
    if ($public) {
        // Metadata and visible rows come from the same recursive tree. The
        // metadata-only row preserves pagination for an empty discussion.
        $rows=cms_query($db,cms_content_comment_list_sql(),[...$args,$number,$size]);
        $items=[];$total=0;$pages=$number=1;
        foreach($rows as $row) {
            $total=(int)$row['total'];$pages=(int)$row['pages'];$number=(int)$row['number'];
            unset($row['total'],$row['pages'],$row['number']);
            if ($row['object_id']!==null) $items[]=$row;
        }
        return compact('items','total','pages','number');
    }
    $total=(int)cms_query($db,'SELECT count(*) FROM core_content_entries WHERE thread_id=?',$args)->fetchColumn();
    $pages=max(1,cms_content_comment_number(max(1,$total),$size));$number=max(1,min($number,$pages));
    $items=cms_query($db,cms_content_admin_replies_sql(),[...$args,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number');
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
        coalesce(root.title,e.title) AS title,(SELECT body FROM core_content_documents WHERE subject=e.entry_id) AS body,e.locale,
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
    ['items'=>$items,'total'=>$total,'pages'=>$pages,'number'=>$number]=cms_query_page($db,'SELECT count(*) FROM ('.$sql.')',
        'SELECT * FROM ('.$sql.') AS queue ORDER BY queue.created_at DESC,queue.kind,queue.entry_id,queue.comment_id DESC LIMIT ? OFFSET ?',$args,$number,$size);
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
        $entry=$kind==='comment'?cms_query($db,'SELECT * FROM core_material_document_rows WHERE thread_id=? AND reply_no=?',[$id,cms_content_revision($post['comment_id']??null,1)])->fetch():cms_content_entry($db,$id);
        if (!$entry||(int)$entry['revision']!==$rev) throw new DomainException('Content changed.');
        $object=$entry['entry_id'];
        if ($state==='published'&&$kind==='comment') {
            cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>$entry['body']]);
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
        $wasPublic=$kind==='entry'&&$entry['state']==='published'&&cms_core_event_public_material($db,$object);
        $next=$state==='hidden'?'archived':$state;$closed=$kind==='entry'&&isset($post['discussion_closed'])?1:0;
        cms_revision_record_write_inside($db,'material',['entry_id'=>$object,'thread_id'=>$kind==='comment'?$id:null],$rev,
            ['state'=>$next,'discussion_closed'=>$closed,'updated_at'=>time()]);
        cms_content_history_append($db,$object);
        if ($kind==='entry'&&($wasPublic||$next==='published')) cms_core_event_public_material_changed($db,$object,(bool)$wasPublic);
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
