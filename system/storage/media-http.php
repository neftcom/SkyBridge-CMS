<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/image-variants.php';
require_once __DIR__.'/media-location.php';
require_once __DIR__.'/file-transport.php';
require_once dirname(__DIR__).'/page-routes.php';
// Stable /files/ URLs. No PHP session or application bootstrap for static media.
function sps_serve_media(string $site,string $url,bool $adminPreview=false): void {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    try {$rel=cms_file_url_relative($url,'/files/','media-public');}
    catch(InvalidArgumentException $e) {http_response_code(404);return;}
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
        $candidate=cms_media_existing($rel,$site);
        if ($candidate===null) {
            header('Cache-Control: no-store');http_response_code(404);return;
        }
        if (!$adminPreview) $readLocks=sps_public_content_read_locks($site);
        clearstatcache(true);
        $path=cms_media_existing($rel,$site);
        if ($path===null) {http_response_code(404);return;}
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
        $headers=['Content-Type'=>$types[$ext],'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>$access['controlled']?'private, no-store':'public, no-cache',
            'ETag'=>$tag,'Last-Modified'=>gmdate('D, d M Y H:i:s',$mtime).' GMT'];
        if ($adminPreview) $headers['Cross-Origin-Resource-Policy']='same-origin';
        if (in_array($ext,['zip','txt'],true)) $headers['Content-Disposition']=cms_file_http_disposition('attachment',basename($rel));
        // Authorization was checked before considering a conditional response.
        cms_file_http_deliver($in,$size,$headers,$method,$_SERVER,true,$tag);
    }finally{fclose($in);}
}
