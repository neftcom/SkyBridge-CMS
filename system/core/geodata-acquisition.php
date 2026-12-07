<?php
// SPDX-License-Identifier: MIT
// Operator-only acquisition of independently reviewed bytes. This is a
// consumer of existing network and file services, not another transport,
// map store, source of permission, GeoTIFF parser or tile renderer.
require_once dirname(__DIR__).'/network/transport.php';
require_once dirname(__DIR__).'/storage/file-stream.php';
require_once dirname(__DIR__).'/storage/raster-format.php';
const CMS_GEODATA_MAX_BYTES=16777216;
function cms_geodata_review(array $in): array {
    $keys=['format','kind','url','bytes','sha256','source','license','attribution'];
    if(count($in)!==count($keys)||array_diff($keys,array_keys($in))||$in['format']!==1||
        !in_array($in['kind'],['map-png','map-jpeg','map-webp','terrain-geotiff'],true)||
        !is_int($in['bytes'])||$in['bytes']<1||$in['bytes']>CMS_GEODATA_MAX_BYTES||
        !is_string($in['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$in['sha256'])||
        !is_string($in['url'])||strlen($in['url'])>2048)
        throw new InvalidArgumentException('Invalid reviewed geographic source.');
    cms_net_public_host($in['url']);$url=cms_net_url_parts($in['url']);
    // No query credentials, signed/private URLs, remote parameters or
    // automatic redirect to an unreviewed host/path.
    if(isset($url['query'])||empty($url['path'])||$url['path']==='/')
        throw new InvalidArgumentException('Reviewed public source file URL required.');
    foreach(['source','license','attribution'] as $key)
        if(!is_string($in[$key])||trim($in[$key])===''||strlen($in[$key])>1024||
            !preg_match('//u',$in[$key])||preg_match('/[\x00-\x1f\x7f]/',$in[$key]))
            throw new InvalidArgumentException('Geographic source provenance required.');
    $out=[];foreach($keys as $key) $out[$key]=$in[$key];
    return $out;
}
function cms_geodata_suffix(string $kind): string {
    return match($kind) {'map-png'=>'png','map-jpeg'=>'jpg','map-webp'=>'webp','terrain-geotiff'=>'tif',
        default=>throw new InvalidArgumentException('Unsupported geographic source.')};
}
function cms_geodata_check_bytes(array $spec,string $bytes): array {
    $spec=cms_geodata_review($spec);
    if(strlen($bytes)!==$spec['bytes']||!hash_equals($spec['sha256'],hash('sha256',$bytes)))
        throw new InvalidArgumentException('Geographic source bytes differ from review.');
    if($spec['kind']==='terrain-geotiff') {
        // Signature only. GDAL/rasterio validates the actual geographic
        // metadata, CRS, registration and numeric window at preparation.
        if(!in_array(substr($bytes,0,4),["II\x2a\x00","MM\x00\x2a","II\x2b\x00","MM\x00\x2b"],true))
            throw new InvalidArgumentException('Expected TIFF source bytes.');
        return ['width'=>null,'height'=>null,'validation'=>'tiff-signature-only'];
    }
    $mime=match($spec['kind']){'map-png'=>'image/png','map-jpeg'=>'image/jpeg','map-webp'=>'image/webp'};
    return cms_raster_header($bytes,$mime)+['validation'=>'raster-header-only'];
}
// The callable is a trusted test seam, never a request parameter. Reuse
// the public DNS-pinned bounded HTTPS reader; no credentials or user data.
function cms_geodata_fetch(array $spec,?callable $read=null): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    $spec=cms_geodata_review($spec);$url=$spec['url'];
    $authorize=static function(string $candidate)use($url):string {
        if(!hash_equals($url,$candidate)) throw new DomainException('Unreviewed geographic source URL.');
        return $url;
    };
    $read??='cms_net_public_read';
    $response=$read($url,$authorize,30000,$spec['bytes'],'SkyBridge-CMS reviewed geographic data','auto',null,null,null,1);
    if(!is_array($response)||($response['url']??null)!==$url||!is_string($response['body']??null))
        throw new RuntimeException('Invalid geographic download response.');
    $body=$response['body'];$validation=cms_geodata_check_bytes($spec,$body);
    return ['body'=>$body,'receipt'=>['format'=>1,'source'=>$spec,'validation'=>$validation,'state'=>'verified-not-installed']];
}
function cms_geodata_fetch_private(array $spec,string $directory,?callable $read=null): array {
    $spec=cms_geodata_review($spec);$suffix=cms_geodata_suffix($spec['kind']);
    $path=$directory.'/'.$spec['sha256'].'.'.$suffix;
    cms_file_private_evidence_path($path,$suffix);
    if(file_exists($path)||is_link($path)) throw new DomainException('Geographic source already exists; no replacement.');
    $r=cms_geodata_fetch($spec,$read);
    $expected=['bytes'=>$spec['bytes'],'sha256'=>$spec['sha256']];
    if(cms_file_publish_private_bytes($path,$r['body'],$suffix)!==$expected)
        throw new RuntimeException('Geographic source publication mismatch.');
    return array_replace($r['receipt'],['state'=>'verified-staged','file'=>basename($path)]);
}
