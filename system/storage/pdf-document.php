<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/pdf-search.php';
require_once dirname(__DIR__).'/core/document-structure.php';
// The derivative is private and revision-keyed, just like the search cache.
// A missing or corrupt result is not proof of empty source content.
function cms_pdf_document_encode(array $source,array $structure): string {
    $s=cms_document_structure($structure);
    if ($s['method']!=='pdf-layout-text'||!is_string($source['key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$source['key']))
        throw new InvalidArgumentException('Invalid PDF derivative.');
    return json_encode(['key'=>$source['key'],'document'=>$s],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function cms_pdf_document_cached(string $site,array $source): ?array {
    $in=cms_file_open_regular(sps_derived_cache_file($site,'pdf-document',$source));
    if ($in===null) return null;
    $limit=CMS_DOCUMENT_JSON_LIMIT+128;
    try {
        $stat=fstat($in);if (!$stat||$stat['size']>$limit) return null;
        $raw=stream_get_contents($in,$limit+1);
        if (!is_string($raw)||strlen($raw)!==$stat['size']) return null;
        $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($v)||!cms_document_structure_keys($v,['key','document'])||($v['key']??null)!==$source['key']) return null;
        $doc=cms_document_structure($v['document']);
        return $doc['method']==='pdf-layout-text'?$doc:null;
    } catch (InvalidArgumentException|JsonException) {return null;}
    finally {fclose($in);}
}
function cms_pdf_document_prepare(string $site,string $relative): string {
    if (PHP_SAPI!=='cli') throw new RuntimeException('CLI only.');
    $binary=sps_pdf_search_binary();if (!$binary||!function_exists('proc_open')) return 'unavailable';
    $source=sps_derived_cache_source($site,$relative,'pdf-document');if (!$source) return 'unsupported';
    sps_derived_cache_dir($site,'pdf-document',true);$cache=sps_derived_cache_file($site,'pdf-document',$source);
    $lock=sps_derived_cache_lock($site,'pdf-document');if ($lock===null) return 'busy';
    $projection=null;
    try {
        if (is_link($cache)) throw new RuntimeException('Invalid PDF document cache.');
        if (cms_pdf_document_cached($site,$source)!==null) return 'ready';
        $projection=sps_derived_cache_source($site,$relative,'pdf-document',true);
        if ($projection===null||$projection['key']!==$source['key']) return 'changed';
        if ((new finfo(FILEINFO_MIME_TYPE))->file($projection['path'])!=='application/pdf') return 'unsupported';
        $raw=sps_pdf_search_extract($projection['path'],$binary,30.0,true);
        if ($raw===null) return 'failed';
        try {$document=cms_document_structure_pdf_pages($raw);} catch (InvalidArgumentException) {return 'unavailable';}
        if (!sps_derived_cache_current($site,$relative,'pdf-document',$source)) return 'changed';
        sps_storage_atomic($cache,cms_pdf_document_encode($source,$document));
        return cms_document_structure_pdf_paragraphs($document)?'created':'no-text';
    } finally {
        try {if (isset($projection['path'])) CmsMediaProjections::release($projection['path']);}
        finally {fclose($lock);}
    }
}
