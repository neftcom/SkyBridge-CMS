<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/derived-cache.php';
require_once __DIR__.'/pdf-process.php';
const CMS_PDF_RASTER_BYTES=3145728;
const CMS_PDF_RASTER_PIXELS=1800;
function cms_pdf_raster_page($page): int {
    if ((!is_int($page)&&(!is_string($page)||!preg_match('/^[1-9][0-9]{0,9}$/D',$page)))||(int)$page<1||(int)$page>2147483647)
        throw new InvalidArgumentException('Invalid PDF page.');
    return (int)$page;
}
function cms_pdf_raster_binary(): ?string {
    foreach(['/usr/bin/pdftoppm','/usr/local/bin/pdftoppm'] as $path)
        if (is_file($path)&&is_executable($path)) return $path;
    return null;
}
// Check the bounded PNG container before serving or submitting it. This is
// structural validation, not a proof of correct PDF interpretation.
function cms_pdf_raster_info(string $bytes): ?array {
    $size=strlen($bytes);
    if ($size<45||$size>CMS_PDF_RASTER_BYTES||!str_starts_with($bytes,"\x89PNG\r\n\x1a\n")) return null;
    $at=8;$header=false;$data=false;
    while ($at+12<=$size) {
        $n=unpack('N',substr($bytes,$at,4))[1];$type=substr($bytes,$at+4,4);
        if ($n>$size-$at-12||!preg_match('/^[A-Za-z]{4}$/D',$type)) return null;
        if (!$header&&($type!=='IHDR'||$n!==13)) return null;
        if ($header&&$type==='IHDR') return null;
        $header=true;$chunk=substr($bytes,$at+4,$n+4);
        if (!hash_equals(hash('crc32b',$chunk,true),substr($bytes,$at+8+$n,4))) return null;
        $at+=12+$n;
        if ($type==='IDAT') $data=true;
        if ($type==='IEND') {
            if ($n!==0||!$data||$at!==$size) return null;
            $info=@getimagesizefromstring($bytes);
            if (!$info||($info['mime']??null)!=='image/png'||min($info[0],$info[1])<1||max($info[0],$info[1])>CMS_PDF_RASTER_PIXELS) return null;
            return ['width'=>$info[0],'height'=>$info[1],'bytes'=>$size,'sha256'=>hash('sha256',$bytes)];
        }
    }
    return null;
}
function cms_pdf_raster_extract(string $path,int $page,float $timeout=30.0): ?string {
    $page=cms_pdf_raster_page($page);$binary=cms_pdf_raster_binary();
    if (!$binary||!is_file($path)||is_link($path)||realpath($path)!==$path) return null;
    // Absolute private verified projection, fixed args, one selected page.
    $png=cms_pdf_process_output([$binary,'-q','-f',(string)$page,'-l',(string)$page,'-singlefile',
        '-scale-to',(string)CMS_PDF_RASTER_PIXELS,'-png',$path],CMS_PDF_RASTER_BYTES,$timeout);
    return $png!==null&&cms_pdf_raster_info($png)!==null?$png:null;
}
function cms_pdf_raster_cached(string $site,array $source,int $page): ?array {
    $path=sps_derived_cache_file($site,'pdf-raster',$source,(string)cms_pdf_raster_page($page));
    $in=cms_file_open_regular($path);if ($in===null) return null;
    try {
        $before=fstat($in);if (!$before||$before['size']>CMS_PDF_RASTER_BYTES) return null;
        $bytes=stream_get_contents($in,CMS_PDF_RASTER_BYTES+1);$after=fstat($in);
        if (!is_string($bytes)||strlen($bytes)!==$before['size']||!$after||cms_file_stat_identity($before)!==cms_file_stat_identity($after)) return null;
        $info=cms_pdf_raster_info($bytes);return $info===null?null:['image'=>$bytes,'info'=>$info];
    } finally {fclose($in);}
}
// CLI only. Source and current check callbacks are a test seam; the production
// operator path always uses the existing verified media projection.
function cms_pdf_raster_prepare(string $site,string $relative,int $page,?callable $resolve=null,?callable $current=null): string {
    if (PHP_SAPI!=='cli') throw new RuntimeException('CLI only.');
    $page=cms_pdf_raster_page($page);
    if (!cms_pdf_raster_binary()||!function_exists('proc_open')) return 'unavailable';
    $resolve??=static fn(bool $materialize)=>sps_derived_cache_source($site,$relative,'pdf-raster',$materialize);
    $current??=static fn(array $source)=>sps_derived_cache_current($site,$relative,'pdf-raster',$source);
    $source=$resolve(false);if (!$source) return 'unsupported';
    sps_derived_cache_dir($site,'pdf-raster',true);
    $cache=sps_derived_cache_file($site,'pdf-raster',$source,(string)$page);
    $lock=sps_derived_cache_lock($site,'pdf-raster');if ($lock===null) return 'busy';
    $projection=null;
    try {
        if (is_link($cache)) throw new RuntimeException('Invalid PDF raster cache.');
        if (!$current($source)) return 'changed';
        if (cms_pdf_raster_cached($site,$source,$page)!==null) return 'ready';
        $projection=$resolve(true);
        if ($projection===null||$projection['key']!==$source['key']) return 'changed';
        if ((new finfo(FILEINFO_MIME_TYPE))->file($projection['path'])!=='application/pdf') return 'unsupported';
        $png=cms_pdf_raster_extract($projection['path'],$page);
        if ($png===null) return 'failed';
        if (!$current($source)) return 'changed';
        sps_storage_atomic($cache,$png);
        return 'created';
    } finally {
        try {if (isset($projection['path'])) CmsMediaProjections::release($projection['path']);}
        finally {fclose($lock);}
    }
}
