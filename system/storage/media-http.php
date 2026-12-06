<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/image-variants.php';
require_once __DIR__.'/media-location.php';
require_once __DIR__.'/file-transport.php';
require_once dirname(__DIR__).'/page-routes.php';
// An exact current-version precondition is not authority to retrieve historical
// bytes. Normal media access is checked first, and a changed head is refused.
function cms_media_expected_head(array $row,array $query): bool {
    if(!array_key_exists('file_version',$query)&&!array_key_exists('file_sha256',$query)) return true;
    $v=$query['file_version']??null;$hash=$query['file_sha256']??null;
    return is_string($v)&&preg_match('/^[1-9][0-9]*$/D',$v)&&$v===(string)$row['head_version']&&is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)&&hash_equals($row['sha256'],$hash);
}
// Stable /files/ URLs. No PHP session or application bootstrap for static media.
function sps_serve_media(string $site,string $url,bool $adminPreview=false): void {
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    try {$rel=cms_file_url_relative($url,'/files/','media-public');}
    catch(InvalidArgumentException $e) {http_response_code(404);return;}
    $types=cms_media_record_extensions();$types['txt'].='; charset=utf-8';
    $ext=strtolower(pathinfo($rel,PATHINFO_EXTENSION));
    if (!isset($types[$ext])) {http_response_code(404);return;}
    // A pinned source is the exact original, never a derived image.
    $preset=array_key_exists('file_version',$_GET)||array_key_exists('file_sha256',$_GET)?null:($_GET['variant'] ?? null);
    if (!is_string($preset) || !isset(sps_image_presets()[$preset])) $preset=null;
    $file=null;$readLocks=[];
    try {
        if (!$adminPreview) $readLocks=sps_public_content_read_locks($site);
        $file=cms_media_snapshot($site,static function(PDO $db) use($site,$rel,$adminPreview,$preset) {
            if ($adminPreview) {
                // Only the authenticated owner preview endpoint enters this branch.
                // A public pin remains a current-head precondition, not a grant.
                if(array_key_exists('file_version',$_GET)||array_key_exists('file_sha256',$_GET)) {
                    $v=$_GET['file_version']??null;$hash=$_GET['file_sha256']??null;
                    if(!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v)||(string)(int)$v!==$v||!is_string($hash)) return null;
                    $historical=cms_media_record_version($db,$rel,(int)$v,$hash);
                    if(!$historical) return null;
                    return cms_file_record_open($db,$historical)+['modified'=>(int)$historical['created_at'],'controlled'=>true,'variant'=>false];
                }
                $row=cms_media_record_by_address($db,$rel);$controlled=true;
            } else {
                $access=sps_media_access_records($site,[$rel],true,$db)[$rel];
                $row=$access['record'];$controlled=$access['controlled'];
            }
            if (!$row||!cms_media_expected_head($row,$_GET)) return null;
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
