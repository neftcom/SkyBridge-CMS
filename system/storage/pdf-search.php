<?php
require_once __DIR__.'/derived-cache.php';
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
    if (PHP_SAPI!=='cli' || !function_exists('proc_open')) return null;
    // Fixed argv, no shell, no network, bounded time/output, no OCR.
    $process=proc_open([$binary,'-q','-enc','UTF-8',$pages?'-layout':'-nopgbrk',$path,'-'],
        [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);
    if (!is_resource($process)) return null;
    $out='';$ok=false;$exit=null;$start=hrtime(true);
    stream_set_blocking($pipes[1],false);
    try {
        // The child can close stdout before it exits. Do not call a blocking
        // proc_close until it has actually stopped, or the timeout fired.
        while (true) {
            if ((hrtime(true)-$start)/1e9>$timeout || strlen($out)>2097152) return null;
            if (!feof($pipes[1])) {
                $read=[$pipes[1]];$write=null;$except=null;
                $n=stream_select($read,$write,$except,0,50000);
                if ($n===false) return null;
                if ($n>0) {
                    $chunk=fread($pipes[1],65536);
                    if ($chunk===false) return null;
                    $out.=$chunk;
                }
            }
            $status=proc_get_status($process);
            if (!$status['running']) {
                if ($exit===null) $exit=$status['exitcode'];
                if (feof($pipes[1])) {$ok=true;break;}
            } elseif (feof($pipes[1])) usleep(20000);
        }
    } finally {
        fclose($pipes[1]);if (!$ok) proc_terminate($process,9);
        $closed=proc_close($process);
    }
    // PHP 8.2 can report -1 from proc_close after proc_get_status reaped it.
    $code=$exit!==null && $exit>=0?$exit:$closed;
    if ($code!==0 || strlen($out)>2097152 || !preg_match('//u',$out)) return null;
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
