<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/image-variants.php';
require_once __DIR__.'/file-stream.php';
require_once dirname(__DIR__).'/page-routes.php';
// Stable /files/ URLs. No PHP session or application bootstrap for static media.
function sps_serve_media(string $site,string $url,bool $adminPreview=false): void {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    if (!str_starts_with($url,'/files/')) {http_response_code(404);return;}
    $rel=rawurldecode(substr($url,7));
    if (!cms_media_relative_valid($rel)) {http_response_code(404);return;}
    $types=['pdf'=>'application/pdf','png'=>'image/png','webp'=>'image/webp','jpg'=>'image/jpeg','jpeg'=>'image/jpeg',
        'gif'=>'image/gif','txt'=>'text/plain; charset=utf-8','zip'=>'application/zip','mp4'=>'video/mp4'];
    $ext=strtolower(pathinfo($rel,PATHINFO_EXTENSION));
    if (!isset($types[$ext])) {http_response_code(404);return;}
    $preset=$_GET['variant'] ?? null;
    if (!is_string($preset) || !isset(sps_image_presets()[$preset])) $preset=null;
    $variantKey='';$readLocks=[];
    try {
        // A miss must not take every editorial lock. Recheck the file
        // inside the snapshot before making any positive decision.
        $candidate=sps_data_path('media/'.$rel,$site);
        if (cms_file_regular_stat($candidate)===null) {
            header('Cache-Control: no-store');http_response_code(404);return;
        }
        if (!$adminPreview) $readLocks=sps_public_content_read_locks($site);
        clearstatcache(true);
        $path=sps_data_path('media/'.$rel,$site);
        if (cms_file_regular_stat($path)===null) {http_response_code(404);return;}
        $access=$adminPreview?['allowed'=>true,'controlled'=>true]:sps_media_access($site,$rel,true);
        if (!$access['allowed']) {header('Cache-Control: private, no-store');http_response_code(404);return;}
        // Pin the authorized original before releasing the content snapshot.
        if (($in=cms_file_open_regular($path))===null) {http_response_code(404);return;}
    }catch(Throwable $e){header('Cache-Control: private, no-store');http_response_code(404);return;}
    finally {foreach (array_reverse($readLocks) as $lock) fclose($lock);}
    // Do not hold editorial locks while streaming a large response.
    if ($preset!==null) {
        try {
            $variant=sps_image_variant_path($site,$rel,$preset);
            if ($variant!==null && ($preview=cms_file_open_regular($variant))!==null) {
                $previewStat=fstat($preview);
                $originalStat=fstat($in);
                $liveStat=cms_file_regular_stat($path);
                if ($previewStat && ($previewStat['mode']&0170000)===0100000 && $originalStat && $liveStat
                    && cms_file_stat_identity($originalStat)===cms_file_stat_identity($liveStat)) {
                    fclose($in);$in=$preview;$ext='webp';$variantKey=basename($variant);
                } else fclose($preview);
            }
        } catch (Throwable $error) { /* A missing or invalid cache never blocks the original. */ }
    }
    try {
        $stat=fstat($in);
        if (!$stat || ($stat['mode']&0170000)!==0100000) {http_response_code(404);return;}
        $size=$stat['size'];$mtime=$stat['mtime'];
        // Atomic replacement can preserve size and mtime. Distinguish file
        // identity and ctime without reading the entire file or exposing inode data.
        $tag='W/"'.hash('sha256',implode(':',[...cms_file_stat_identity($stat),$variantKey])).'"';
        header('Content-Type: '.$types[$ext]);header('X-Content-Type-Options: nosniff');
        if ($adminPreview) header('Cross-Origin-Resource-Policy: same-origin');
        header('Accept-Ranges: bytes');header('Cache-Control: '.($access['controlled']?'private, no-store':'public, no-cache'));
        header('ETag: '.$tag);header('Last-Modified: '.gmdate('D, d M Y H:i:s',$mtime).' GMT');
        if (in_array($ext,['zip','txt'],true)) header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode(basename($rel)));
        // GET and HEAD use weak ETag comparison. A generic legacy file may
        // become controlled after an edit; revalidate access before every 304.
        if (isset($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $tags=array_map(static fn($value)=>preg_replace('~^W/~','',trim($value)),explode(',',$_SERVER['HTTP_IF_NONE_MATCH']));
            if (in_array('*',$tags,true) || in_array(substr($tag,2),$tags,true)) {http_response_code(304);return;}
        }
        $start=0;$end=$size-1;
        $range=$_SERVER['HTTP_RANGE'] ?? '';
        if ($range!=='' && !isset($_SERVER['HTTP_IF_RANGE'])) {
            if ($size===0 || !preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$m) || ($m[1]==='' && $m[2]==='')) {
                header('Content-Range: bytes */'.$size);http_response_code(416);return;
            }
            if ($m[1]==='') $start=max(0,$size-(int)$m[2]);
            else {$start=(int)$m[1];if ($m[2]!=='') $end=min($end,(int)$m[2]);}
            if ($start>$end || $start>=$size) {header('Content-Range: bytes */'.$size);http_response_code(416);return;}
            http_response_code(206);header("Content-Range: bytes $start-$end/$size");
        }
        $left=max(0,$end-$start+1);header('Content-Length: '.$left);
        if ($method==='HEAD' || !$left) return;
        if (fseek($in,$start)!==0) return;
        cms_file_stream_send($in,$left);
    }finally{fclose($in);}
}
