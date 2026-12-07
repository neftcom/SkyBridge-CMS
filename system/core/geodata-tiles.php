<?php
// SPDX-License-Identifier: MIT
// Operator-reviewed tile collection. Numerical coverage belongs to Position;
// network and private immutable bytes reuse the existing acquisition service.
require_once __DIR__.'/api.php';
require_once __DIR__.'/geodata-acquisition.php';
const CMS_GEODATA_TILE_MAX_BYTES=1048576;
const CMS_GEODATA_TILE_BATCH_BYTES=33554432;
function cms_geodata_tile_keys(array $v,array $keys): void {
    if(count($v)!==count($keys)||array_diff($keys,array_keys($v)))
        throw new InvalidArgumentException('Invalid reviewed tile descriptor.');
}
function cms_geodata_tile_plan(array $review): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    return cms_geodata_tile_plan_checked($review);
}
// Pure descriptor validation: no DNS lookup, download or local file access.
// A trusted caller authorizes the reviewed source before invoking this plan.
function cms_geodata_tile_plan_checked(array $review,?CmsCoreApiContext $context=null): array {
    cms_geodata_tile_keys($review,['format','provider','revision','license','attribution',
        'url_template','kind','tile_pixels','extent','tiles']);
    if($review['format']!==1||!is_array($review['extent'])||!is_array($review['tiles'])||
        !array_is_list($review['tiles'])||count($review['tiles'])>64||
        !in_array($review['kind'],['map-png','map-jpeg','map-webp'],true)||
        !in_array($review['tile_pixels'],[256,512],true))
        throw new InvalidArgumentException('Invalid reviewed tile collection.');
    foreach(['provider','revision'] as $k)
        if(!is_string($review[$k])||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D',$review[$k]))
            throw new InvalidArgumentException('Invalid tile provider identity.');
    $template=$review['url_template'];
    if(!is_string($template)||strlen($template)>2048) throw new InvalidArgumentException('Invalid tile URL template.');
    foreach(['{z}','{x}','{y}'] as $token) if(substr_count($template,$token)!==1)
        throw new InvalidArgumentException('Invalid tile URL template.');
    $pathStart=strpos($template,'/',8);
    if(!str_starts_with($template,'https://')||$pathStart===false||
        strpbrk(substr($template,0,$pathStart),'{}')!==false)
        throw new InvalidArgumentException('Tile URL tokens belong to the path.');
    $base=strtr($template,['{z}'=>'0','{x}'=>'0','{y}'=>'0']);
    if(strpbrk($base,'{}')!==false) throw new InvalidArgumentException('Unknown tile URL token.');
    $host=cms_net_public_host($base);
    $coverage=cms_core_api_call('block.position.web_map_tiles',$review['extent'],$context,1);
    $required=[];foreach($coverage['tiles'] as $tile) $required[$tile['x'].':'.$tile['y']]=true;
    $specs=[];$total=0;$zoom=$coverage['zoom'];
    foreach($review['tiles'] as $item) {
        if(!is_array($item)) throw new InvalidArgumentException('Invalid tile.');
        cms_geodata_tile_keys($item,['x','y','bytes','sha256']);
        if(!is_int($item['x'])||!is_int($item['y'])||!is_int($item['bytes'])||
            $item['bytes']<1||$item['bytes']>CMS_GEODATA_TILE_MAX_BYTES)
            throw new InvalidArgumentException('Invalid tile coordinates or budget.');
        $key=$item['x'].':'.$item['y'];
        if(!isset($required[$key])||isset($specs[$key])||($total+=$item['bytes'])>CMS_GEODATA_TILE_BATCH_BYTES)
            throw new InvalidArgumentException('Unexpected, duplicate or oversized tile.');
        $url=strtr($template,['{z}'=>(string)$zoom,'{x}'=>(string)$item['x'],'{y}'=>(string)$item['y']]);
        if(cms_net_public_host($url)!==$host) throw new InvalidArgumentException('Tile template changes host.');
        $specs[$key]=cms_geodata_review(['format'=>1,'kind'=>$review['kind'],'url'=>$url,
            'bytes'=>$item['bytes'],'sha256'=>$item['sha256'],'source'=>$review['provider'].'@'.$review['revision'],
            'license'=>$review['license'],'attribution'=>$review['attribution']]);
    }
    if(array_diff_key($required,$specs)) throw new InvalidArgumentException('Reviewed tile coverage is incomplete.');
    ksort($specs,SORT_STRING);
    return ['coverage'=>$coverage,'specs'=>$specs,'provider'=>$review['provider'],'revision'=>$review['revision'],
        'tile_pixels'=>$review['tile_pixels'],'attribution'=>$review['attribution'],'license'=>$review['license'],
        'review_sha256'=>hash('sha256',json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))];
}
function cms_geodata_tile_path(array $spec,string $directory): string {
    $suffix=cms_geodata_suffix($spec['kind']);$path=$directory.'/'.$spec['sha256'].'.'.$suffix;
    cms_file_private_evidence_path($path,$suffix);
    return $path;
}
function cms_geodata_tile_validate(array $spec,string $body,int $pixels): void {
    $header=cms_geodata_check_bytes($spec,$body);
    if($header['width']!==$pixels||$header['height']!==$pixels)
        throw new InvalidArgumentException('Reviewed tile pixel dimensions differ.');
}
function cms_geodata_tile_read(array $spec,string $directory,int $pixels): string {
    $body=cms_file_read_private_bytes(cms_geodata_tile_path($spec,$directory),
        $spec['bytes'],$spec['sha256'],CMS_GEODATA_TILE_MAX_BYTES,cms_geodata_suffix($spec['kind']));
    cms_geodata_tile_validate($spec,$body,$pixels);
    return $body;
}
// Preflight the complete reviewed plan before any network access. Already
// staged bytes are reverified and reused. An interrupted batch can resume;
// a failed item never overwrites a file or publishes a complete receipt.
function cms_geodata_tile_stage(array $review,string $directory,?callable $read=null): array {
    $plan=cms_geodata_tile_plan($review);$files=[];$downloaded=0;$reused=0;
    foreach($plan['specs'] as $spec) {
        $path=cms_geodata_tile_path($spec,$directory);
        if(file_exists($path)||is_link($path)) cms_geodata_tile_read($spec,$directory,$plan['tile_pixels']);
    }
    foreach($plan['specs'] as $key=>$spec) {
        $path=cms_geodata_tile_path($spec,$directory);
        if(file_exists($path)||is_link($path)) {
            cms_geodata_tile_read($spec,$directory,$plan['tile_pixels']);++$reused;
        } else {
            $r=cms_geodata_fetch($spec,$read);
            cms_geodata_tile_validate($spec,$r['body'],$plan['tile_pixels']);
            $expected=['bytes'=>$spec['bytes'],'sha256'=>$spec['sha256']];
            if(cms_file_publish_private_bytes($path,$r['body'],cms_geodata_suffix($spec['kind']))!==$expected)
                throw new RuntimeException('Tile publication mismatch.');
            ++$downloaded;
        }
        $files[$key]=['file'=>basename($path),'sha256'=>$spec['sha256'],'bytes'=>$spec['bytes']];
    }
    return ['state'=>'verified-staged','review_sha256'=>$plan['review_sha256'],'provider'=>$plan['provider'],
        'revision'=>$plan['revision'],'attribution'=>$plan['attribution'],'license'=>$plan['license'],
        'coverage'=>$plan['coverage'],'files'=>$files,'downloaded'=>$downloaded,'reused'=>$reused];
}
