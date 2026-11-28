<?php
require_once __DIR__.'/media-references.php';
require_once dirname(__DIR__).'/storage/media-access.php';

function cms_content_media_paths(string $body,string $site): array {
    $refs=[];
    foreach(sps_media_html_paths($body,$site) as $relative) {
        $url=cms_media_url(sps_media_alias_target($site,$relative));
        $refs[$url]=['path'=>$url,'public'=>true];
    }
    return $refs;
}
function cms_content_media_fields(PDO $db,string $type,string $id,bool $public=false,?string $locale=null): array {
    $out=[];
    foreach(cms_content_values($db,$type,$id,$public,false,$locale) as $f) {
        if (!cms_content_media_type($f['field_type'])) continue;
        $url=cms_media_reference_key($f['value']);
        $out[$url]=['path'=>$url,'public'=>true,'kind'=>$f['field_type'],'label'=>$f['title']];
    }
    return $out;
}
function cms_content_current_media(PDO $db,array $entry,string $site,bool $public=true): array {
    $refs=cms_content_media_paths($entry['body'],$site);
    foreach(cms_query($db,"SELECT body FROM core_content_translations WHERE entry_id=? AND body<>''",[$entry['entry_id']]) as $row)
        $refs+=cms_content_media_paths($row['body'],$site);
    return $refs+cms_content_media_fields($db,$entry['type_key'],$entry['entry_id'],$public);
}
function cms_content_media_sync(PDO $db,string $id,string $body,string $type): void {
    $site=defined('DR')?DR:dirname(__DIR__,2);
    // Keep old claims protected for history. A historical reference alone
    // must not make a file public; access is rechecked against current HTML.
    // Current field paths are candidates only. Read-side authorization always
    // joins the live field definition; changing its privacy revokes access immediately.
    $refs=cms_content_current_media($db,['body'=>$body,'type_key'=>$type,'entry_id'=>$id],$site,false);
    foreach(cms_query($db,"SELECT path FROM core_media_references WHERE module_id='@content' AND scope_key='catalog' AND record_key=?",[$id]) as $r)
        if (!isset($refs[$r['path']])) $refs[$r['path']]=['path'=>$r['path'],'public'=>false];
    cms_media_owner_replace_inside($db,'@content','catalog',$id,$refs);
}
