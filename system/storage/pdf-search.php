<?php
require_once __DIR__.'/derived-cache.php';
require_once __DIR__.'/pdf-process.php';
require_once dirname(__DIR__).'/storage-atomic.php';

// Rebuildable text cache, never a source of authorization or a public URL.
function sps_pdf_search_read(string $site,string $relative): string {
    // Every consumer must check the original file's current public visibility
    // before calling. A missing/stale cache is a title-only result.
    try {
        $source=sps_derived_cache_source($site,$relative,'pdf');
        if (!$source) return '';
        return sps_pdf_search_cached_text($site,$source)??'';
    } catch (Throwable $error) {return '';}
}
function sps_pdf_search_cached_text(string $site,array $source): ?string {
    $in=cms_file_open_regular(sps_derived_cache_file($site,'pdf',$source));
    if ($in===null) return null;
    try {
        $stat=fstat($in);if (!$stat||$stat['size']>2097152) return null;
        $text=stream_get_contents($in,2097153);
        return is_string($text)&&strlen($text)===$stat['size']&&cms_file_utf8_valid($text)?$text:null;
    } finally {fclose($in);}
}
function sps_pdf_search_binary(): ?string {
    foreach (['/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $path)
        if (is_file($path) && is_executable($path)) return $path;
    return null;
}
function sps_pdf_search_extract(string $path,string $binary,float $timeout=30.0,bool $pages=false): ?string {
    $out=cms_pdf_process_output([$binary,'-q','-enc','UTF-8',$pages?'-layout':'-nopgbrk',$path,'-'],2097152,$timeout);
    if ($out===null||!preg_match('//u',$out)) return null;
    if ($pages) return $out; // Keep exact page boundaries for the document processor.
    return trim(preg_replace('/[\s\p{Z}]+/u',' ',str_replace("\0",'',$out)) ?? '');
}
function sps_pdf_search_prepare(string $site,string $relative,string $binary): string {
    if (PHP_SAPI!=='cli') throw new RuntimeException('Только CLI.');
    $source=sps_derived_cache_source($site,$relative,'pdf');
    if (!$source) return 'unsupported';
    sps_derived_cache_dir($site,'pdf',true);$cache=sps_derived_cache_file($site,'pdf',$source);
    $lock=sps_derived_cache_lock($site,'pdf');
    if ($lock===null) return 'busy';
    $projection=null;
    try {
        if (is_link($cache)) throw new RuntimeException('Недопустимый кеш PDF.');
        if (sps_pdf_search_cached_text($site,$source)!==null) return 'ready';
        $projection=sps_derived_cache_source($site,$relative,'pdf',true);
        if ($projection===null||$projection['key']!==$source['key']) return 'changed';
        if ((new finfo(FILEINFO_MIME_TYPE))->file($projection['path'])!=='application/pdf') return 'unsupported';
        $text=sps_pdf_search_extract($projection['path'],$binary);
        if ($text===null) return 'failed';
        if (!sps_derived_cache_current($site,$relative,'pdf',$source)) return 'changed';
        sps_storage_atomic($cache,$text);
        return $text===''?'no-text':'created';
    } finally {
        try {if (isset($projection['path'])) CmsMediaProjections::release($projection['path']);}
        finally {fclose($lock);}
    }
}
