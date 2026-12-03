<?php
require_once __DIR__.'/media-references.php';
require_once dirname(__DIR__).'/storage/media-access.php';

function cms_content_media_paths(string $body,string $site): array {
    $refs=[];
    foreach(sps_media_html_paths($body,$site) as $relative) {
        $url=cms_media_url($relative);
        $refs[$url]=['path'=>$url,'public'=>true];
    }
    return $refs;
}
function cms_content_media_fields(PDO $db,string $type,string $id,bool $public=false,?string $locale=null): array {
    return cms_content_media_field_refs(cms_content_values($db,$type,$id,$public,false,$locale));
}
function cms_content_media_field_refs(array $fields): array {
    $out=[];
    foreach($fields as $f) {
        if (!cms_content_media_type($f['field_type'])) continue;
        $url=cms_media_reference_key($f['value']);
        $out[$url]=['path'=>$url,'public'=>true,'kind'=>$f['field_type'],'label'=>$f['title']];
    }
    return $out;
}
// One projection shared by public reads and the transactional finalizer.
function cms_content_media_projection(array $entry,array $fields,iterable $translatedBodies,string $site): array {
    $refs=empty($entry['thread_id'])?cms_content_media_paths($entry['body'],$site):[];
    foreach($translatedBodies as $body) if ($body!=='') $refs+=cms_content_media_paths($body,$site);
    return $refs+cms_content_media_field_refs($fields);
}
// Only caller-selected objects enter the projection; the field definitions
// and all translated bodies are read in the current snapshot.
function cms_content_current_media_many(PDO $db,array $entries,string $site,bool $public=true): array {
    $out=[];
    foreach(array_chunk($entries,400) as $batch) {
        $ids=array_column($batch,'entry_id');$translations=[];
        foreach(cms_query($db,"SELECT entry_id,body FROM core_content_translations WHERE entry_id IN (".implode(',',array_fill(0,count($ids),'?')).") AND body<>'' ORDER BY entry_id,locale",$ids) as $row)
            $translations[$row['entry_id']][]=$row['body'];
        $values=cms_content_values_many($db,$batch,$public);
        foreach($batch as $entry) {
            $id=$entry['entry_id'];
            $out[$id]=cms_content_media_projection($entry,$values[$entry['type_key']][$id]??[],$translations[$id]??[],$site);
        }
    }
    return $out;
}
function cms_content_current_media(PDO $db,array $entry,string $site,bool $public=true): array {
    return cms_content_current_media_many($db,[$entry],$site,$public)[$entry['entry_id']];
}
// Check live placements and the published ancestor chain for the whole set
// of requested owners, then project current references only for visible ones.
// This is an authorization read in the caller's media transaction, not a cache.
function cms_content_visible_media_many(PDO $db,array $ids,string $site,?int $actor=null): array {
    require_once __DIR__.'/content-query.php';
    $ids=array_values(array_unique(array_map('cms_content_id',$ids)));$out=[];
    foreach(array_chunk($ids,400) as $batch) {
        $bind=implode(',',array_fill(0,count($batch),'?'));
        $entries=cms_query($db,'SELECT entry_id,type_key,thread_id,reply_no,state,body FROM core_content_entries WHERE entry_id IN ('.$bind.')',$batch)->fetchAll();
        $roots=$threads=$replies=[];
        foreach($entries as $entry) {
            if ($entry['thread_id']===null) $roots[]=$entry['entry_id'];
            elseif ($entry['state']==='published') {$threads[$entry['thread_id']]=true;$replies[]=$entry['entry_id'];}
        }
        $visible=cms_content_public_locations($db,$roots,null,false,$actor);
        if ($threads) {
            $allowed=array_keys(cms_content_public_locations($db,array_keys($threads),null,false,$actor,true));
            if ($allowed) {
                $seed=cms_content_comment_root('thread_id IN ('.implode(',',array_fill(0,count($allowed),'?')).')');
                $sql='WITH RECURSIVE '.cms_content_comment_tree($seed).' SELECT c.entry_id FROM visible v JOIN core_content_entries c ON c.thread_id=v.entry_id AND c.reply_no=v.id WHERE c.entry_id IN ('.implode(',',array_fill(0,count($replies),'?')).')';
                foreach(cms_query($db,$sql,[...$allowed,...$replies]) as $row) $visible[$row['entry_id']]=true;
            }
        }
        $authorized=array_values(array_filter($entries,static fn($e)=>isset($visible[$e['entry_id']])));
        $out+=cms_content_current_media_many($db,$authorized,$site,true);
    }
    return $out;
}
function cms_content_media_sync(PDO $db,string $id): void {
    $site=defined('DR')?DR:dirname(__DIR__,2);
    // Keep old claims protected for history. A historical reference alone
    // must not make a file public; access is rechecked against current HTML.
    // Current field paths are candidates only. Read-side authorization always
    // joins the live field definition; changing its privacy revokes access immediately.
    $entry=cms_content_object($db,$id)??throw new LogicException('Material unavailable.');
    cms_content_media_sync_refs($db,$id,cms_content_current_media($db,$entry,$site,false));
}
function cms_content_media_sync_refs(PDO $db,string $id,array $refs): void {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    foreach(cms_query($db,"SELECT path FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key=?",[$id]) as $r)
        if (!isset($refs[$r['path']])) $refs[$r['path']]=['path'=>$r['path'],'public'=>false];
    cms_media_owner_replace_inside($db,'@content','catalog',$id,$refs);
}
