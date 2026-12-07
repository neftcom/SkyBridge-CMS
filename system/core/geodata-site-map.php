<?php
// SPDX-License-Identifier: MIT
// Read-only site map selection from the existing reviewed catalogue and
// fixed protected tile cache. No new store, external requests or asset URL.
require_once __DIR__.'/geodata-catalog.php';

function cms_geodata_site_map_guard(PDO $db): void {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()||
        (PHP_SAPI!=='cli'&&(!defined('HTTPS')||!HTTPS||!cms_module_owner_session($db)))||
        cms_core_service_block_state('position',$db)!=='ready')
        throw new DomainException('Owner map preview unavailable.');
}
function cms_geodata_site_map_snapshot_inside(PDO $db): array {
    cms_geodata_site_map_guard($db);
    $raw=cms_store_read(cms_geodata_catalog_address(),$db);
    return ['sha256'=>hash('sha256',$raw??''),'sources'=>$raw===null?[]:
        cms_geodata_catalog_decode_checked($raw,CmsCoreApiContext::session($db))];
}
function cms_geodata_site_map_inventory(PDO $db,int $now): array {
    if($now<1) throw new InvalidArgumentException('Map clock required.');
    return cms_transaction($db,static function(PDO $db)use($now):array {
        $snapshot=cms_geodata_site_map_snapshot_inside($db);$out=[];
        foreach($snapshot['sources'] as $s) if($s['kind']==='xyz'&&$s['allow_display']&&$now<$s['valid_until']) {
            $r=$s['review'];
            $out[]=['id'=>$s['id'],'provider'=>$r['provider'],'revision'=>$r['revision'],
                'zoom'=>$r['extent']['zoom'],'attribution'=>$r['attribution']];
        }
        return ['sha256'=>$snapshot['sha256'],'sources'=>$out];
    });
}
function cms_geodata_site_map_select_inside(PDO $db,string $id,string $expected,int $now): array {
    cms_geodata_catalog_id($id);
    if($now<1||!preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new InvalidArgumentException('Map catalogue revision required.');
    $snapshot=cms_geodata_site_map_snapshot_inside($db);
    $s=$snapshot['sources'][$id]??null;
    if(!hash_equals($expected,$snapshot['sha256'])||!$s||$s['kind']!=='xyz'||!$s['allow_display']||$now>=$s['valid_until'])
        throw new DomainException('Reviewed map source unavailable or changed.');
    return ['id'=>$id,'catalogue_sha256'=>$snapshot['sha256'],'review'=>$s['review'],'valid_until'=>$s['valid_until'],
        'plan'=>cms_geodata_tile_plan_checked($s['review'],CmsCoreApiContext::session($db))];
}
function cms_geodata_site_tile_read(array $spec,int $pixels): string {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    // All selectors originate in the reviewed plan. Validate again before
    // using the digest-derived name, and never accept a browser path.
    $spec=cms_geodata_review($spec);
    if($spec['kind']==='terrain-geotiff'||$spec['bytes']>262144) throw new InvalidArgumentException('visualizer_tile_preview_budget');
    $dir=sps_data_path('private/geodata-tiles');$mode=@fileperms($dir);
    if(!is_dir($dir)||realpath($dir)!==$dir||!is_int($mode)||($mode&0077)!==0)
        throw new DomainException('Stage the reviewed map in the private site cache first.');
    $path=sps_data_path('private/geodata-tiles/'.$spec['sha256'].'.'.cms_geodata_suffix($spec['kind']));
    $in=cms_file_open_regular($path);
    if($in===null) throw new DomainException('Reviewed map tile is not staged.');
    $sink=cms_file_stream_temp();
    try {
        $before=fstat($in);
        if(!$before||($before['mode']&0077)!==0||$before['size']!==$spec['bytes'])
            throw new DomainException('Unsafe reviewed map tile.');
        // Reuse the common bounded file measurement with a private stream
        // sink: the bytes displayed are the bytes whose identity was checked.
        $measured=cms_file_measure_open_regular($path,$in,$spec['bytes'],$sink);
        $after=fstat($in);$live=cms_file_regular_stat($path);
        if(!$after||!$live||($after['mode']&0077)!==0||($live['mode']&0077)!==0||
            cms_file_stat_identity($before)!==cms_file_stat_identity($after)||
            cms_file_stat_identity($after)!==cms_file_stat_identity($live)||
            $measured!==['bytes'=>$spec['bytes'],'sha256'=>$spec['sha256']]||!rewind($sink))
            throw new DomainException('Reviewed map tile changed.');
        $raw=stream_get_contents($sink,$spec['bytes']);
        if(!is_string($raw)||strlen($raw)!==$spec['bytes']) throw new DomainException('Reviewed map tile unavailable.');
        cms_geodata_tile_validate($spec,$raw,$pixels);
        return $raw;
    } finally {fclose($sink);fclose($in);}
}
