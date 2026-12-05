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
    $file=null;$readLocks=[];
    try {
        if (!$adminPreview) $readLocks=sps_public_content_read_locks($site);
        $file=cms_media_snapshot($site,static function(PDO $db) use($site,$rel,$adminPreview,$preset) {
            $row=cms_media_record_by_address($db,$rel);
            if (!$row) return null;
            $marks=$adminPreview?[]:cms_media_marks($site,[$rel],$db,true);
            $access=$adminPreview?['allowed'=>true,'controlled'=>true]:sps_media_access_flags($rel,$marks);
            if (!$adminPreview&&!empty($row['controlled_root'])&&!array_key_exists(cms_media_url($rel),$marks)) return null;
            if (!$access['allowed']) return null;
            $controlled=$access['controlled'];
            // Resolve any derivative under the same authorization snapshot;
            // a cache hit is not itself proof of public access.
            if ($preset!==null) {
                $source=sps_derived_cache_descriptor($row,$rel,'image');
                $variant=$source===null?null:sps_image_variant_cached_path($site,$source,$preset);
                if ($variant!==null&&($preview=cms_file_open_regular($variant))!==null) {
                    $stat=fstat($preview);
                    if ($stat) return ['stream'=>$preview,'name'=>$row['name'],'mime'=>'image/webp','bytes'=>$stat['size'],
                        'sha256'=>hash('sha256',$row['sha256'].':'.basename($variant)), 'version'=>(int)$row['head_version'],
                        'modified'=>(int)$row['updated_at'],'controlled'=>$controlled,'variant'=>true];
                    fclose($preview);
                }
            }
            return cms_file_record_open($db,$row+['version'=>(int)$row['head_version']])+['modified'=>(int)$row['updated_at'],'controlled'=>$controlled,'variant'=>false];
        });
    } catch(Throwable $e) {header('Cache-Control: private, no-store');http_response_code(404);return;}
    finally {foreach(array_reverse($readLocks) as $lock) fclose($lock);}
    try {
        if (!$file) {header('Cache-Control: private, no-store');http_response_code(404);return;}
        $tag='W/"'.hash('sha256',$rel.':'.$file['sha256'].':'.$file['version']).'"';
        $headers=['Content-Type'=>$file['variant']?'image/webp':$types[$ext], 'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>$file['controlled']?'private, no-store':'public, no-cache',
            'ETag'=>$tag,'Last-Modified'=>gmdate('D, d M Y H:i:s',$file['modified']).' GMT'];
        if ($adminPreview) $headers['Cross-Origin-Resource-Policy']='same-origin';
        if (in_array($ext,['zip','txt'],true)) $headers['Content-Disposition']=cms_file_http_disposition('attachment',$file['name']);
        cms_file_http_deliver($file['stream'],$file['bytes'],$headers,$method,$_SERVER,true,$tag);
    } finally {if (isset($file['stream'])&&is_resource($file['stream'])) fclose($file['stream']);}
}
