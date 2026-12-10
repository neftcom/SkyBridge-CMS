<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/content-import.php';
require_once __DIR__.'/media-records.php';
require_once __DIR__.'/access.php';
require_once dirname(__DIR__).'/storage/pdf-document.php';

// A bounded interactive projection, not a limit on stored originals. No
// truncation or remote model calls. Larger/structured inputs need a job API.
const CMS_DOCUMENT_IMPORT_TEXT_BYTES=524288;
const CMS_DOCUMENT_IMPORT_SOURCE='media-document-v1';
final class CmsDocumentTextUnavailable extends DomainException {}
function cms_document_import_paragraphs($raw): array {
    if (!is_string($raw)||strlen($raw)>CMS_DOCUMENT_IMPORT_TEXT_BYTES)
        throw new InvalidArgumentException('Document text exceeds the interactive import budget.');
    if (str_starts_with($raw,"\xef\xbb\xbf")) $raw=substr($raw,3);
    $text=cms_plain_text(str_replace(["\r\n","\r"],"\n",$raw),CMS_DOCUMENT_IMPORT_TEXT_BYTES,true);
    if ($text==='') throw new CmsDocumentTextUnavailable('No document text.');
    // Blank lines are paragraph boundaries; keep the intervening lines.
    $parts=preg_split('/\n[ \t]*\n(?:[ \t]*\n)*/u',$text);
    if ($parts===false) throw new InvalidArgumentException('Invalid document paragraphs.');
    $out=[];foreach($parts as $part) if (($part=trim($part))!=='') $out[]=$part;
    cms_content_import_body($out); // Validate the actual escaped body budget too.
    return $out;
}
function cms_document_import_address($url): string {
    $address=cms_file_url_relative($url,'/files/','media-public');
    if (cms_media_record_id_from_address($address)===null||!preg_match('/\.(txt|pdf)$/D',$address))
        throw new InvalidArgumentException('Choose a TXT or PDF media file.');
    return $address;
}
// Pure projection contract shared by all document consumers. A stable logical
// file/type pair has one import receipt; revisions never overwrite a draft.
function cms_document_import_projection(array $row,array $type,string $locale,string $raw,string $method): array {
    $address=cms_media_record_address($row);cms_document_import_address(cms_media_url($address));
    $expected=match($row['mime']??null) {'text/plain'=>['utf8-text'],'application/pdf'=>['pdf-index-text','pdf-layout-text'],default=>[]};
    if (!in_array($method,$expected,true)||cms_media_record_extensions()[pathinfo($address,PATHINFO_EXTENSION)]!==$row['mime'])
        throw new InvalidArgumentException('Unsupported document extraction.');
    if (!in_array($type['enabled']??null,[1,'1',true],true)) throw new DomainException('Content type unavailable.');
    $key=cms_content_key($type['type_key']??null);$schema=cms_content_revision($type['revision']??null,1);
    $version=cms_content_revision($row['head_version']??null,1);$revision=cms_content_revision($row['revision']??null,1);
    $sha=cms_content_import_hash($row['sha256']??null);$locale=cms_language($locale);
    if ($method==='utf8-text'&&((int)($row['bytes']??-1)!==strlen($raw)||!hash_equals($sha,hash('sha256',$raw))))
        throw new DomainException('Document text receipt mismatch.');
    $title=cms_plain_text($row['name'],4096);$document=null;
    if ($method==='pdf-layout-text') {
        if (strlen($raw)>CMS_DOCUMENT_JSON_LIMIT) throw new InvalidArgumentException('Document structure budget exceeded.');
        $document=cms_document_structure(json_decode($raw,true,32,JSON_THROW_ON_ERROR));
        $paragraphs=cms_document_structure_pdf_paragraphs($document);
        if (!$paragraphs) throw new CmsDocumentTextUnavailable('No extracted page text.');
        cms_content_import_body($paragraphs);
        $raw=json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } else $paragraphs=cms_document_import_paragraphs($raw);
    $identity=hash('sha256',json_encode([CMS_DOCUMENT_IMPORT_SOURCE,$row['node_id'],$key],JSON_THROW_ON_ERROR));
    $evidence=hash('sha256',json_encode([$version,$sha,$method,hash('sha256',$raw)],JSON_THROW_ON_ERROR));
    $input=['type_key'=>$key,'type_revision'=>$schema,'title'=>$title,'locale'=>$locale,'paragraphs'=>$paragraphs];
    $digest=hash('sha256',json_encode([$address,$revision,$identity,$evidence,$input],JSON_THROW_ON_ERROR));
    return compact('address','version','revision','method','identity','evidence','digest','input')+($document===null?[]:['document'=>$document]);
}
// Internal adapter: caller must authenticate and authorize the site owner.
// The current owner is rechecked in the same transaction as the file and type.
function cms_document_import_preview_inside(PDO $db,int $actor,string $address,string $key,string $locale,string $site): array {
    cms_file_record_transaction($db);
    if ($actor<1||cms_owner_id($db)!==$actor||!cms_access_current($db,$actor)) throw new DomainException('Document import denied.');
    cms_document_import_address(cms_media_url($address));
    $row=cms_media_record_by_address($db,$address);$type=cms_content_type($db,cms_content_key($key));
    if (!$row||!$type||!(int)$type['enabled']) throw new DomainException('Document or material type unavailable.');
    $version=$row+['version'=>(int)$row['head_version']];
    if ($row['mime']==='text/plain') {
        if ((int)$row['bytes']>CMS_DOCUMENT_IMPORT_TEXT_BYTES) throw new InvalidArgumentException('Document text exceeds the interactive import budget.');
        $file=cms_file_record_open($db,$version);
        try {
            $raw=stream_get_contents($file['stream'],CMS_DOCUMENT_IMPORT_TEXT_BYTES+1);
            if (!is_string($raw)||strlen($raw)!==(int)$row['bytes']) throw new RuntimeException('Document read failed.');
        } finally {fclose($file['stream']);}
        $method='utf8-text';
    } elseif ($row['mime']==='application/pdf') {
        // Prefer a complete current page projection. A missing derivative
        // may use the explicitly labelled, older flattened search text.
        $source=sps_derived_cache_descriptor($row,$address,'pdf-document');
        $document=$source===null?null:cms_pdf_document_cached($site,$source);
        if ($document!==null) {
            $raw=json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$method='pdf-layout-text';
        } else {
            $source=sps_derived_cache_descriptor($row,$address,'pdf');
            $raw=$source===null?null:sps_pdf_search_cached_text($site,$source);$method='pdf-index-text';
            if ($raw===null||$raw==='') throw new CmsDocumentTextUnavailable('PDF text index unavailable.');
            if (strlen($raw)>CMS_DOCUMENT_IMPORT_TEXT_BYTES) throw new InvalidArgumentException('Document text exceeds the interactive import budget.');
        }
        cms_file_record_verify($db,$version);
    } else throw new InvalidArgumentException('Unsupported document type.');
    return cms_document_import_projection($row,$type,$locale,$raw,$method);
}
function cms_document_import_preview(PDO $db,int $actor,string $address,string $key,string $locale,string $site): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_import_preview_inside($db,$actor,$address,$key,$locale,$site));
}
// Short-lived reviewed selection. Stored server-side, never store source text
// in the session. Session/CSRF/origin are additional HTTP controller guards.
function cms_document_import_ticket(array $preview,int $actor,string $origin,int $now): array {
    return ['token'=>bin2hex(random_bytes(32)),'actor'=>$actor,'origin'=>$origin,'expires'=>$now+900,
        'address'=>$preview['address'],'type'=>$preview['input']['type_key'],'locale'=>$preview['input']['locale'],'digest'=>$preview['digest']];
}
function cms_document_import_ticket_valid($ticket,$token,int $actor,string $origin,int $now): bool {
    return is_array($ticket)&&is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1&&
        is_string($ticket['token']??null)&&hash_equals($ticket['token'],$token)&&($ticket['actor']??null)===$actor&&
        ($ticket['origin']??null)===$origin&&is_int($ticket['expires']??null)&&$ticket['expires']>$now;
}
function cms_document_import_confirm(PDO $db,array $ticket,int $actor,string $site): array {
    // Caller has already verified the session ticket and explicit confirmation.
    // Re-read and bind the actual current projection and draft receipt atomically.
    return cms_transaction($db,static function(PDO $db)use($ticket,$actor,$site){
        if (($ticket['actor']??null)!==$actor) throw new DomainException('Document import denied.');
        $p=cms_document_import_preview_inside($db,$actor,$ticket['address'],$ticket['type'],$ticket['locale'],$site);
        if (!hash_equals(cms_content_import_hash($ticket['digest']??null),$p['digest']))
            throw new DomainException('Document or target definition changed. Preview again.');
        return cms_content_import_draft($db,CMS_DOCUMENT_IMPORT_SOURCE,$p['identity'],$p['evidence'],$p['input'],$actor);
    });
}
