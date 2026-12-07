<?php
require_once __DIR__.'/media-references.php';
require_once dirname(__DIR__).'/storage/media-access.php';
require_once dirname(__DIR__).'/page-composition.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';

// Keep references in inactive authored tabs as private claims too. The active
// composition selects the potential public references; the read-side check
// applies current conditional visibility, not a stored snapshot of it.
function cms_page_media_refs(string $bytes,string $site): array {
    $record=sps_article_decode($bytes);
    $active=cms_page_authored_tabs($record);$refs=[];
    $add=static function(string $html,bool $public) use(&$refs,$site): void {
        foreach(sps_media_html_paths($html,$site) as $relative) {
            $path=cms_media_url($relative);
            $refs[$path]=['path'=>$path,'public'=>$public||($refs[$path]['public']??false)];
        }
    };
    $add($record['source_html'],!$active);
    foreach($record['page_tabs']??[] as $tab) {
        if (!is_array($tab)||!is_string($tab['html']??null)) throw new InvalidArgumentException('Invalid page tab.');
        $add($tab['html'],false);
    }
    foreach($active as $tab) $add($tab['html'],true);
    return $refs;
}
function cms_page_media_sync(PDO $db,string $uid,string $bytes): void {
    $site=defined('DR')?DR:dirname(__DIR__,2);
    require_once __DIR__.'/document-finalization.php';
    cms_document_media_replace_inside($db,'page',$uid,cms_page_media_refs($bytes,$site));
}
function cms_page_media_public_paths(string $bytes,string $site): array {
    $record=sps_article_decode($bytes);$tabs=cms_page_authored_tabs($record);
    $htmls=$tabs?array_column($tabs,'html'):[sps_article_html($record)];
    $out=[];
    foreach($htmls as $html)
        foreach(sps_media_html_paths($html,$site) as $relative)
            $out[cms_media_url($relative)]=true;
    return $out;
}
// Read authorized page documents in the caller's live snapshot. Use the
// same scope predicate as routes; missing and denied scopes have no paths.
function cms_page_media_paths_many(PDO $db,array $uids,string $site,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('Media snapshot required.');
    require_once __DIR__.'/site-section-routes.php';
    $out=array_fill_keys($uids,[]);
    if (!$out) return $out;
    [$scope,$args]=cms_content_page_scope_predicate('p',$actor,$db);
    foreach(array_chunk(array_keys($out),400) as $ids) {
        $in=implode(',',array_fill(0,count($ids),'?'));
        foreach(cms_query($db,"SELECT p.uid,p.body_json FROM core_page_document_rows p WHERE p.uid IN ($in) AND p.document_subject IS NOT NULL AND ($scope)",[...$ids,...$args]) as $row)
            $out[$row['uid']]=cms_page_media_public_paths($row['body_json'],$site);
    }
    return $out;
}
