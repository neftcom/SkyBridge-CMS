<?php
require_once __DIR__.'/document-finalization.php';
// Internal persistence boundary shared by ordinary pages, typed pages and the
// structure builder. Domain callers still authorize and validate their content.
const CMS_PAGE_WRITE_FIELDS=['slug','name','title','keywords','description','access','published','module','layout','sitemap','modified','body_json'];
function cms_page_write_fields(array $input,bool $create,bool $bound=false): array {
    if (!$input||array_diff(array_keys($input),CMS_PAGE_WRITE_FIELDS)) throw new InvalidArgumentException('Invalid page write fields.');
    if ($create) {
        $input+=['keywords'=>'','description'=>'','module'=>'no/module','layout'=>'def/template'];
        if (array_diff($bound?array_diff(CMS_PAGE_WRITE_FIELDS,['body_json']):CMS_PAGE_WRITE_FIELDS,array_keys($input))||($bound&&array_key_exists('body_json',$input))) throw new InvalidArgumentException('Incomplete new page.');
    }
    $out=[];
    foreach(CMS_PAGE_WRITE_FIELDS as $field) {
        if (!array_key_exists($field,$input)) continue;
        $out[$field]=$input[$field];
    }
    cms_revision_record_validate_fields('page',$out);
    if (isset($out['slug'])&&(strlen($out['slug'])>180||!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$out['slug'])))
        throw new InvalidArgumentException('Invalid page field: slug.');
    return $out;
}
function cms_page_write_plan(string $uid,int $revision,array $input,bool $bound=false): array {
    if (!cms_revision_record_identity('uid',$uid)||$revision<0) throw new InvalidArgumentException('Invalid page identity or revision.');
    $fields=cms_page_write_fields($input,$revision===0,$bound);
    if ($bound&&$revision!==0) throw new InvalidArgumentException('Binding is creation only.');
    if ($revision===0) {
        $document=$bound?null:['subject'=>$uid,'body'=>$fields['body_json'],'create'=>true];
        unset($fields['body_json']);$fields['document_subject']=$bound?null:$uid;
        $keys=array_keys($fields);$args=array_values($fields);
        $sql='INSERT INTO core_pages('.implode(',',$keys).',uid,position) VALUES('.implode(',',array_fill(0,count($keys)+1,'?')).', (SELECT coalesce(max(position),-1)+1 FROM core_pages))';
        $args[]=$uid;
    } else {
        return cms_revision_record_plan('page',['uid'=>$uid],$revision,$fields);
    }
    return compact('sql','args')+($document===null?[]:['document'=>$document]);
}
function cms_page_address_plan(string $uid,string $slug,?PDO $db=null): array {
    // Internal section slugs are not the public address. Check both namespaces
    // in the writer transaction; another origin has its own managed routes.
    $sql='SELECT 1 FROM core_pages WHERE uid<>? AND slug=? COLLATE NOCASE
        UNION ALL SELECT 1 FROM core_site_sections WHERE page_uid<>? AND host_origin IS NULL AND route_path=? COLLATE NOCASE LIMIT 1';
    if ($db!==null&&CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        $sql='SELECT 1 FROM core_pages WHERE uid<>? AND '.cms_database_ascii_order_sql($db,'slug').' = ?
            UNION ALL SELECT 1 FROM core_site_sections WHERE page_uid<>? AND host_origin IS NULL AND '.cms_database_ascii_order_sql($db,'route_path').' = ? LIMIT 1';
        // PHP ASCII lowercasing matches the fixed database fold, independent
        // of the host locale. Slug validation is still owned by the page writer.
        $slug=strtolower($slug);
    }
    return ['sql'=>$sql,'args'=>[$uid,$slug,$uid,'/'.$slug]];
}
function cms_page_address_guard_inside(PDO $db,string $uid,string $slug): void {
    if (!$db->inTransaction()) throw new LogicException('Page address transaction required.');
    $plan=cms_page_address_plan($uid,$slug,$db);
    if (cms_query($db,$plan['sql'],$plan['args'])->fetchColumn()!==false)
        throw new DomainException('Page address already used.');
}
function cms_page_store_inside(PDO $db,string $uid,int $revision,array $input,bool $bound=false,?array $refs=null,?array $history=null): string {
    if (!$db->inTransaction()) throw new LogicException('Page write transaction required.');
    if ($revision>0&&array_key_exists('body_json',$input)&&$refs===null)
        throw new DomainException('Use the authored document writer.');
    if (($refs!==null||$history!==null)&&($bound||!array_key_exists('body_json',$input)))
        throw new InvalidArgumentException('Document effects require authored content.');
    $plan=cms_page_write_plan($uid,$revision,$input,$bound);
    // Reserve the shared writer before checking the other namespace.
    // The following CAS still rejects stale revision tokens.
    if (isset($input['slug'])) {
        cms_revision_record_reserve_inside($db,'page');
        cms_page_address_guard_inside($db,$uid,$input['slug']);
    }
    cms_revision_record_execute_inside($db,'page',$plan);
    cms_document_finalize_inside($db,'page',$uid,$revision+1,$refs,$history);
    return $uid;
}

// Common cleanup after the domain caller has resolved protected addresses,
// attached materials and managed structures. Retain the material itself.
function cms_page_remove_inside(PDO $db,string $uid,int $revision): void {
    if (!$db->inTransaction()) throw new LogicException('Page removal transaction required.');
    if (!cms_revision_record_identity('uid',$uid)||$revision<1) throw new InvalidArgumentException('Invalid page identity or revision.');
    cms_revision_record_reserve_inside($db,'page');
    if (cms_query($db,'SELECT 1 FROM core_pages WHERE uid=? AND revision=?',[$uid,$revision])->fetchColumn()===false)
        throw new DomainException('Page changed.');
    if (cms_query($db,'SELECT 1 FROM core_content_pages WHERE page_uid=? UNION ALL
        SELECT 1 FROM core_site_sections WHERE page_uid=? UNION ALL
        SELECT 1 FROM core_site_hosts WHERE home_uid=? LIMIT 1',[$uid,$uid,$uid])->fetchColumn()!==false)
        throw new DomainException('Resolve page dependencies first.');
    require_once __DIR__.'/placement-write.php';
    $blocks=cms_query($db,'SELECT id,revision FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchAll();
    cms_placement_prepare_removal_inside($db,array_map('intval',array_column($blocks,'id')));
    cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=?)',[$uid]);
    require_once __DIR__.'/translation-records.php';
    foreach(cms_query($db,'SELECT locale,revision FROM core_content_translations WHERE subject=?',[$uid])->fetchAll() as $translation)
        cms_translation_record_write_inside($db,'page',$uid,$translation['locale'],null,(int)$translation['revision']);
    cms_document_media_replace_inside($db,'page',$uid,[]);
    cms_revision_record_write_inside($db,'page',['uid'=>$uid],$revision,null);
    foreach($blocks as $block) cms_document_revision_event_inside($db,'placement',(string)$block['id'],(int)$block['revision']+1,'removed');
    cms_document_revision_event_inside($db,'page',$uid,$revision+1,'removed');
}
