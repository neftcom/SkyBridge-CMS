<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-vision-archive.php';
require_once dirname(__DIR__).'/document-import.php';
const CMS_DOCUMENT_VISION_IMPORT_SOURCE='media-vision-page-v1';

// A retained result is not an import grant. Verify the current logical file,
// including the bytes, independently of the rebuildable PDF raster cache.
function cms_document_vision_import_current_inside(PDO $db,array $source): void {
    cms_file_record_transaction($db);
    $row=cms_media_record_by_address($db,$source['address']);
    if (!$row||$row['name']!==$source['name']||$row['mime']!==$source['mime']||
        (int)$row['bytes']!==$source['bytes']||(int)$row['head_version']!==$source['version']||
        (int)$row['revision']!==$source['revision']||!hash_equals($source['sha256'],$row['sha256']))
        throw new DomainException('The retained source is no longer current.');
    cms_file_record_verify($db,$row+['version'=>(int)$row['head_version']]);
}
function cms_document_vision_import_projection(array $archive,array $type,string $locale,string $id): array {
    cms_content_import_hash($id);
    if (!hash_equals($id,hash('sha256',cms_document_vision_archive_encode($archive['result'],$archive['retained_at']))))
        throw new DomainException('Recognition receipt changed.');
    $result=cms_document_vision_archive_result($archive['result']);$source=$result['source'];
    if (!in_array($type['enabled']??null,[1,'1',true],true)) throw new DomainException('Material type unavailable.');
    $key=cms_content_key($type['type_key']??null);$revision=cms_content_revision($type['revision']??null,1);$locale=cms_language($locale);
    $document=$result['document'];$body=cms_content_import_structured_body($document);
    if ($body==='') throw new CmsDocumentTextUnavailable('No recognized text to import.');
    $title=cms_plain_text($source['name'].' #'.$source['page'],4096);
    // One logical file/page/target type, not one draft for every paid call.
    $identity=hash('sha256',json_encode([CMS_DOCUMENT_VISION_IMPORT_SOURCE,cms_media_record_id_from_address($source['address']),$source['page'],$key],JSON_THROW_ON_ERROR));
    $input=['type_key'=>$key,'type_revision'=>$revision,'title'=>$title,'locale'=>$locale,'document'=>$document];
    $digest=hash('sha256',json_encode([$id,$identity,$input,hash('sha256',$body)],JSON_THROW_ON_ERROR));
    return ['archive_id'=>$id,'address'=>$source['address'],'identity'=>$identity,'digest'=>$digest,'input'=>$input,'result'=>$result];
}
function cms_document_vision_import_preview_inside(PDO $db,int $actor,string $id,string $key,string $locale): array {
    $archive=cms_document_vision_archive_open_inside($db,$actor,$id);
    cms_document_vision_import_current_inside($db,$archive['result']['source']);
    $type=cms_content_type($db,cms_content_key($key));
    if (!$type) throw new DomainException('Material type unavailable.');
    return cms_document_vision_import_projection($archive,$type,$locale,$id);
}
function cms_document_vision_import_preview(PDO $db,int $actor,string $id,string $key,string $locale): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_vision_import_preview_inside($db,$actor,$id,$key,$locale));
}
function cms_document_vision_import_ticket(array $preview,int $actor,string $origin,int $now): array {
    if (!str_starts_with($origin,'https://')) throw new DomainException('Secure origin required.');
    return cms_document_import_ticket($preview,$actor,$origin,$now)+['archive_id'=>$preview['archive_id']];
}
// Caller consumes the one-shot session ticket after CSRF and live owner
// checks. The domain also validates review, actor, origin, receipt and expiry.
function cms_document_vision_import_confirm(PDO $db,int $actor,string $origin,$ticket,$id,$token,$reviewed,int $now): array {
    if ($reviewed!=='1'||!str_starts_with($origin,'https://')||!is_string($id)||
        !cms_document_import_ticket_valid($ticket,$token,$actor,$origin,$now)||($ticket['archive_id']??null)!==$id)
        throw new DomainException('Review the recognized page again.');
    return cms_transaction($db,static function(PDO $db)use($actor,$ticket,$id): array {
        cms_store_reserve_inside($db);
        $p=cms_document_vision_import_preview_inside($db,$actor,$id,$ticket['type'],$ticket['locale']);
        if (!hash_equals(cms_content_import_hash($ticket['digest']??null),$p['digest']))
            throw new DomainException('The source or target definition changed.');
        return cms_content_import_draft($db,CMS_DOCUMENT_VISION_IMPORT_SOURCE,$p['identity'],$id,$p['input'],$actor);
    });
}
