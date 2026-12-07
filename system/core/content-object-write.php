<?php
// Internal companion of content.php; loaded by its existing entry.
// The same physical insertion path sets identity, author, state and times
// for root materials and replies. Only trusted, validated core callers use it.
function cms_content_insert_object(PDO $db,string $key,?int $author,array $row): string {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    $id='c-'.bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_content_entries(entry_id,type_key,title,summary,locale,author_id,state,publish_at,created_at,updated_at,discussion_closed,position,thread_id,reply_no,parent_reply)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$key,$row['title']??'',$row['summary']??'',$row['locale'],$author,$row['state'],$row['publish_at']??0,$now,$now,$row['discussion_closed']??0,$row['position']??0,$row['thread_id']??null,$row['reply_no']??null,$row['parent_reply']??null]);
    cms_document_write_inside($db,$id,$row['body']??'',true);
    return $id;
}
// Trusted creation callers supply only their validated values; the selected
// type owns identity and schema revision. Editing remains a complete form.
function cms_content_create(PDO $db,array $type,array $input,?int $author=null): string {
    return cms_content_save($db,['type_key'=>$type['type_key'],'type_revision'=>$type['revision'],'entry_id'=>'','revision'=>0]+$input+['state'=>'draft'],$author,true);
}
function cms_content_save(PDO $db,array $post,?int $author=null,bool $sparse=false,?array $page=null): string {
    $key=cms_content_key($post['type_key']??null);$id=$post['entry_id']??'';
    $revision=cms_content_revision($post['revision']??null);$schema=cms_content_revision($post['type_revision']??null,1);
    if ($revision===0&&$id!=='') throw new InvalidArgumentException('Invalid new entry identity.');
    if ($revision!==0) {
        if ($sparse) throw new InvalidArgumentException('Sparse values are creation only.');
        cms_content_id($id);
    }
    ['title'=>$title,'summary'=>$summary,'body'=>$body]=cms_content_editor_record($post);
    $locale=cms_language($post['locale']??null);
    $state=$post['state']??null;$date=cms_content_revision($post['publish_at']??0);$position=cms_content_revision($post['position']??0);$closed=isset($post['discussion_closed'])?1:0;
    $values=$post['values']??[];$sets=$post['sets']??[];
    if (!is_array($values)||!is_array($sets)||!array_is_list($sets)||!in_array($state,['draft','pending','published','archived'],true))
        throw new InvalidArgumentException('Invalid content data.');
    $sets=cms_material_keys($sets,'cms_content_key',false);
    $write=static function(PDO $db) use($key,$id,$revision,$schema,$title,$body,$summary,$locale,$state,$date,$values,$author,$sets,$closed,$position,$sparse,$page) {
        $type=cms_content_type($db,$key);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content type changed. Reopen editor.');
        if (array_diff($sets,array_keys(cms_content_group_revisions($db,$sets)))) throw new DomainException('Grouping no longer exists.');
        $active=cms_content_active_fields($db,$key);
        $normalized=cms_content_validate_values($db,$active,$values,$state==='published',$id,!$sparse);
        if ($revision!==0&&cms_query($db,'SELECT 1 FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale])->fetchColumn()!==false)
            throw new DomainException('Clear the translation before changing the source language.');
        $previous=$revision===0?null:cms_content_entry($db,$id);
        $wasPublic=$previous&&$previous['state']==='published'&&cms_core_event_public_material($db,$id);
        $now=time();
        if ($revision===0) {
            $id=cms_content_insert_object($db,$key,$author,compact('title','body','summary','locale','state','position')+['publish_at'=>$date,'discussion_closed'=>$closed]);
        } else cms_revision_record_write_inside($db,'material',['entry_id'=>$id,'type_key'=>$key,'thread_id'=>null],$revision,
            compact('title','body','summary','locale','state','position')+['publish_at'=>$date,'updated_at'=>$now,'discussion_closed'=>$closed]);
        cms_content_write_values($db,$key,$id,$active,$normalized);
        cms_content_write_members($db,$id,$sets);
        // Only a trusted domain caller can supply page settings explicitly.
        // The material and its address form one transaction and one signal.
        if ($page!==null) {
            require_once __DIR__.'/content-pages.php';
            if (cms_content_page_bool($page['enabled']??null)) cms_content_page_store_inside($db,$id,$page);
            elseif (cms_content_page_binding($db,$id)) throw new DomainException('Hide the existing page instead of detaching its address.');
        }
        // All related placement writes have succeeded. Capture the one
        // resulting material snapshot, reconcile references and signal once.
        cms_content_finalize($db,$id,$wasPublic||$state==='published'?(bool)$wasPublic:null);
        return $id;
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
// Permanent deletion is an explicit owner operation, after archival.
function cms_content_delete(PDO $db,array $post): string {
    $id=cms_content_id($post['entry_id']??null);$rev=cms_content_revision($post['revision']??null,1);
    if (($post['confirm_remove']??null)!=='1') throw new InvalidArgumentException('Confirm permanent removal.');
    return cms_transaction($db,static function(PDO $db) use($id,$rev) {
        $entry=cms_content_entry($db,$id);
        if (!$entry||$entry['state']!=='archived'||(int)$entry['revision']!==$rev) throw new DomainException('Archive the current object before removing it.');
        $entrySql=cms_database_json_text_sql($db,'b.config_json','entry');
        $pinSql=cms_database_json_text_sql($db,'b.config_json','pin');
        $contains=cms_database_contains_sql($db,'placement.pins');
        if (cms_query($db,"SELECT 1 FROM core_content_pages WHERE entry_id=? UNION ALL
            SELECT 1 FROM core_content_links l JOIN core_content_entries e ON e.entry_id=l.entry_id WHERE l.target_id=? AND (e.thread_id IS NULL OR e.thread_id<>?) UNION ALL
            SELECT 1 FROM (SELECT $entrySql AS entry_id,?||coalesce($pinSql,'')||? AS pins FROM core_page_blocks b WHERE b.module_id='@content') AS placement
            WHERE placement.entry_id=? OR $contains LIMIT 1",[$id,$id,$id,"\n","\n",$id,"\n".$id."\n"])->fetchColumn()!==false)
            throw new DomainException('Remove the object references first.');
        require_once __DIR__.'/media-references.php';
        // Outgoing links from doomed replies must not restrict deletion of their own root.
        cms_query($db,'DELETE FROM core_content_links WHERE entry_id IN (SELECT entry_id FROM core_content_entries WHERE thread_id=?)',[$id]);
        cms_media_content_purge_inside($db,$id);
        cms_revision_record_write_inside($db,'material',['entry_id'=>$id,'thread_id'=>null],$rev,null);
        return $entry['type_key'];
    });
}
// Count visible threads in one query for an entire result page.
function cms_content_reply_stats(PDO $db,array $ids): array {
    if (!$ids) return [];
    $ids=array_map('cms_content_id',array_values(array_unique($ids)));
    $bind=implode(',',array_fill(0,count($ids),'?'));
    return array_column(cms_query($db,cms_content_reply_stats_sql($bind),$ids)->fetchAll(),null,'entry_id');
}
function cms_content_reply_counts(PDO $db,array $ids): array {
    if (!$ids) return [];
    $ids=array_map('cms_content_id',array_values(array_unique($ids)));
    $bind=implode(',',array_fill(0,count($ids),'?'));
    $visible=cms_content_comment_tree(cms_content_comment_root("thread_id IN ($bind)"));
    return cms_query($db,"WITH RECURSIVE $visible SELECT entry_id,count(*) FROM visible GROUP BY entry_id",$ids)->fetchAll(PDO::FETCH_KEY_PAIR);
}
function cms_content_visible_comments(PDO $db,string $id,int $number=1,int $size=30): array {
    return cms_content_discussion_page($db,$id,$number,$size,true);
}
function cms_content_comment_inside(PDO $db,array $selection,string $id,int $actor,?int $parent,$body,?string $locale=null,array $input=[],?int $schema=null): int {
    if (!$db->inTransaction()) throw new LogicException('Comment transaction required.');
    require_once __DIR__.'/content-query.php';
    require_once __DIR__.'/content-layout.php';
    if (!cms_content_author_action_available($selection,'content_comment',cms_function_policy($db,true))) throw new DomainException('Discussion unavailable.');
    $body=cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>$body])['body'];
    $entry=cms_content_public_entry($db,$selection,$id,$actor);
    if (!$entry||!(int)$entry['comments']||(int)$entry['discussion_closed']) throw new DomainException('Discussion unavailable.');
    $key=$entry['type_key'];cms_content_selection_require($db,$actor,$selection,'comment',$id);
    if ($schema!==null&&(int)cms_content_type($db,$key)['revision']!==$schema) throw new DomainException('Reply form changed.');
    $fields=cms_content_reply_fields($db,$key);
    $values=cms_content_author_validate_values($db,$fields,$input,true);
    if ($parent!==null&&cms_query($db,cms_content_parent_visible_sql(),[$parent,$id,$id])->fetchColumn()!=1)
        throw new DomainException('Parent comment unavailable.');
    $number=(int)$db->query('UPDATE core_content_reply_counter SET last_no=last_no+1 WHERE singleton=1 RETURNING last_no')->fetchColumn();
    $object=cms_content_insert_object($db,$entry['type_key'],$actor,[
        'body'=>$body,'locale'=>cms_language($locale??$entry['locale']),'state'=>(int)$entry['moderated']?'pending':'published',
        'thread_id'=>$id,'reply_no'=>$number,'parent_reply'=>$parent]);
    cms_content_write_values($db,$key,$object,$fields,$values);
    cms_content_finalize($db,$object);
    return $number;
}
