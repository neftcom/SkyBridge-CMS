<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/geodata-tiles.php';
require_once __DIR__.'/plain-text.php';
const CMS_GEODATA_CATALOG_MAX_BYTES=262144;
// Reviewed catalogue metadata only, not a second map/DEM byte store.
// No caller-defined operation, path, credential or free-form remote endpoint.
function cms_geodata_catalog_id($id): string {
    if(!is_string($id)||!preg_match('/^[a-z][a-z0-9-]{0,47}$/D',$id))
        throw new InvalidArgumentException('Invalid geographic source ID.');
    return $id;
}
function cms_geodata_catalog_decode(string $bytes): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    return cms_geodata_catalog_decode_checked($bytes);
}
// Only the fixed authorized owner adapter consumes the current stored
// catalogue through this pure decoder outside CLI. It grants no I/O rights.
function cms_geodata_catalog_decode_checked(string $bytes,?CmsCoreApiContext $context=null): array {
    if(strlen($bytes)<2||strlen($bytes)>CMS_GEODATA_CATALOG_MAX_BYTES)
        throw new InvalidArgumentException('Geographic catalogue size.');
    $r=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($r)) throw new InvalidArgumentException('Invalid geographic catalogue.');
    cms_geodata_tile_keys($r,['format','sources']);
    if($r['format']!==1||!is_array($r['sources'])||!array_is_list($r['sources'])||count($r['sources'])>32)
        throw new InvalidArgumentException('Invalid geographic catalogue inventory.');
    $out=[];
    foreach($r['sources'] as $s) {
        if(!is_array($s)||!in_array($s['kind']??null,['xyz','terrain-heights'],true))
            throw new InvalidArgumentException('Invalid geographic catalogue source.');
        $common=['id','kind','valid_until','allow_display'];
        $id=cms_geodata_catalog_id($s['id']??null);
        if(isset($out[$id])||!is_int($s['valid_until']??null)||$s['valid_until']<1||!is_bool($s['allow_display']??null))
            throw new InvalidArgumentException('Invalid geographic source policy.');
        if($s['kind']==='xyz') {
            cms_geodata_tile_keys($s,[...$common,'allow_download','cache_bytes','review']);
            if(!is_bool($s['allow_download'])||!is_int($s['cache_bytes'])||$s['cache_bytes']<1||
                $s['cache_bytes']>CMS_GEODATA_TILE_BATCH_BYTES||!is_array($s['review']))
                throw new InvalidArgumentException('Invalid tile cache policy.');
            $plan=cms_geodata_tile_plan_checked($s['review'],$context);
            $bytesByDigest=[];
            foreach($plan['specs'] as $spec) {
                if(isset($bytesByDigest[$spec['sha256']])&&$bytesByDigest[$spec['sha256']]!==$spec['bytes'])
                    throw new InvalidArgumentException('Inconsistent reviewed tile size.');
                $bytesByDigest[$spec['sha256']]=$spec['bytes'];
            }
            if(array_sum($bytesByDigest)>$s['cache_bytes']) throw new InvalidArgumentException('Reviewed source exceeds cache policy.');
        } else {
            cms_geodata_tile_keys($s,[...$common,'dataset_sha256','license','attribution']);
            if(!is_string($s['dataset_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$s['dataset_sha256']))
                throw new InvalidArgumentException('Invalid installed terrain dataset reference.');
            $s['license']=cms_plain_text($s['license'],1024);$s['attribution']=cms_plain_text($s['attribution'],1024);
        }
        $out[$id]=$s;
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_geodata_catalog_review(string $bytes,string $expected): array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals($expected,hash('sha256',$bytes)))
        throw new InvalidArgumentException('Geographic catalogue review digest mismatch.');
    return cms_geodata_catalog_decode($bytes);
}
// Match requested XYZ coverage by exact physical tile identity, including
// seam duplicates. Do not fetch a missing tile or silently change zoom.
function cms_geodata_catalog_tile_subset(array $source,array $extent): ?array {
    $review=$source['review'];
    if($extent['zoom']!==$review['extent']['zoom']) return null;
    $coverage=cms_core_api_call('block.position.web_map_tiles',$extent,null,1);
    $required=[];
    foreach($coverage['tiles'] as $t) $required[$t['x'].':'.$t['y']]=true;
    $tiles=[];$unique=[];
    foreach($review['tiles'] as $t) if(isset($required[$t['x'].':'.$t['y']])) {
        $tiles[]=$t;unset($required[$t['x'].':'.$t['y']]);$unique[$t['sha256']]=$t['bytes'];
    }
    if($required||array_sum($unique)>$source['cache_bytes']) return null;
    $review['extent']=$extent;$review['tiles']=$tiles;
    cms_geodata_tile_plan($review);
    return $review;
}
