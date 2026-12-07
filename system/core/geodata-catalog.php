<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/geodata-catalog-format.php';
require_once __DIR__.'/block-datasets.php';
// Fixed private logical record in the existing store. The external review
// SHA is a content CAS token, not a permission or proof of licensing.
function cms_geodata_catalog_address(): array {
    $a=cms_store_address(sps_data_path('private/geodata/catalog.json'));
    if(!$a||$a['space']!=='private'||$a['key']!=='geodata/catalog.json')
        throw new LogicException('Geographic catalogue address unavailable.');
    return $a;
}
function cms_geodata_catalog_snapshot(PDO $db): array {
    if(PHP_SAPI!=='cli'||!$db->inTransaction()) throw new DomainException('Operator catalogue snapshot required.');
    $raw=cms_store_read(cms_geodata_catalog_address(),$db);
    return ['sha256'=>hash('sha256',$raw??''),'sources'=>$raw===null?[]:cms_geodata_catalog_decode($raw)];
}
function cms_geodata_catalog_terrain(PDO $db,array $source): array {
    $r=cms_block_dataset_load($db,'block.position.terrain_heights',$source['dataset_sha256']);
    if($r['record']['data']['terrain']['source_sha256']!==$r['record']['provenance']['sha256'])
        throw new DomainException('Terrain source provenance mismatch.');
    return $r;
}
function cms_geodata_catalog_replace(PDO $db,string $bytes,string $digest,string $expected): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator CLI required.');
    if(!preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new InvalidArgumentException('Catalogue revision required.');
    $sources=cms_geodata_catalog_review($bytes,$digest);
    return cms_transaction($db,static function(PDO $db)use($bytes,$digest,$expected,$sources):array {
        cms_store_reserve_inside($db);
        $before=cms_geodata_catalog_snapshot($db);
        if(!hash_equals($before['sha256'],$expected)) throw new DomainException('Geographic catalogue changed.');
        // Verify installed DEM references, not untrusted external grid data.
        foreach($sources as $s) if($s['kind']==='terrain-heights') cms_geodata_catalog_terrain($db,$s);
        if($before['sha256']!==$digest) cms_store_write_inside($db,cms_geodata_catalog_address(),$bytes);
        return ['sha256'=>$digest,'sources'=>array_keys($sources)];
    });
}
function cms_geodata_catalog_map_plan(PDO $db,array $extent,?string $id,int $now,bool $download): array {
    if($now<1) throw new InvalidArgumentException('Catalogue clock required.');
    if($id!==null) cms_geodata_catalog_id($id);
    // Validate the request even for an empty catalogue.
    cms_core_api_call('block.position.web_map_tiles',$extent,null,1);
    return cms_transaction($db,static function(PDO $db)use($extent,$id,$now,$download):array {
        $snapshot=cms_geodata_catalog_snapshot($db);$candidates=[];
        if(cms_core_service_block_state('position',$db)!=='ready')
            return ['catalogue_sha256'=>$snapshot['sha256'],'candidates'=>[],'state'=>'unavailable'];
        foreach($snapshot['sources'] as $s) {
            if($s['kind']!=='xyz'||($id!==null&&$id!==$s['id'])||$now>=$s['valid_until']||
                !$s['allow_display']||($download&&!$s['allow_download'])) continue;
            $review=cms_geodata_catalog_tile_subset($s,$extent);
            if($review===null) continue;
            $candidates[]=['id'=>$s['id'],'valid_until'=>$s['valid_until'],'review'=>$review];
        }
        return ['catalogue_sha256'=>$snapshot['sha256'],'candidates'=>$candidates,
            'state'=>$candidates?'available':'unavailable'];
    });
}
// Select by actual samples, explicit compatible vertical datum and DTM/DSM.
// This is point coverage only, not certification of a complete area.
function cms_geodata_catalog_terrain_plan(PDO $db,array $request,?string $id,int $now): array {
    cms_geodata_tile_keys($request,['source_kind','vertical_reference','vertical_datum','points']);
    if($id!==null) cms_geodata_catalog_id($id);
    if($now<1||!in_array($request['source_kind'],['dtm','dsm'],true)||
        !in_array($request['vertical_reference'],['ellipsoidal','orthometric'],true)||
        !is_string($request['vertical_datum'])||!is_array($request['points'])||
        !array_is_list($request['points'])||!$request['points']||count($request['points'])>512)
        throw new InvalidArgumentException('Invalid terrain selection.');
    foreach($request['points'] as $p)
        if(!is_array($p)||!cms_core_api_type($p,['latitude'=>'string','longitude'=>'string']))
            throw new InvalidArgumentException('Invalid terrain point.');
    return cms_transaction($db,static function(PDO $db)use($request,$id,$now):array {
        $snapshot=cms_geodata_catalog_snapshot($db);$available=[];$partial=[];
        foreach($snapshot['sources'] as $s) {
            if($s['kind']!=='terrain-heights'||($id!==null&&$id!==$s['id'])||
                $now>=$s['valid_until']||!$s['allow_display']) continue;
            $r=cms_geodata_catalog_terrain($db,$s);$tile=$r['record']['data']['terrain'];
            foreach(['source_kind','vertical_reference','vertical_datum'] as $key)
                if($tile[$key]!==$request[$key]) continue 2;
            $result=cms_block_dataset_execute($db,$r['record'],['points'=>$request['points']]);
            $counts=['ok'=>0,'outside'=>0,'nodata'=>0];
            foreach($result['samples'] as $row) ++$counts[$row['state']];
            $candidate=['id'=>$s['id'],'dataset_sha256'=>$s['dataset_sha256'],'valid_until'=>$s['valid_until'],
                'license'=>$s['license'],'attribution'=>$s['attribution'],'reference'=>$result['reference'],'counts'=>$counts];
            if($counts['ok']===count($request['points'])) $available[]=$candidate;
            else $partial[]=$candidate;
        }
        return ['catalogue_sha256'=>$snapshot['sha256'],'candidates'=>$available,'incomplete'=>$partial,
            'state'=>$available?'available':($partial?'partial':'unavailable')];
    });
}
// No network while holding a DB transaction. Check the same review and
// source expiry at request boundaries, including before publishing returned
// bytes. Already staged immutable files are not a live permission.
// The optional callables are trusted fixture seams, never request inputs.
function cms_geodata_catalog_stage_map(PDO $db,array $extent,string $id,string $directory,
    ?callable $read=null,?callable $clock=null): array {
    $clock??='time';$read??='cms_net_public_read';
    $p=cms_geodata_catalog_map_plan($db,$extent,$id,$clock(),true);
    if(count($p['candidates'])!==1) throw new DomainException('Approved map coverage unavailable.');
    $candidate=$p['candidates'][0];
    $guard=static function()use($db,$p,$candidate,$clock):void {
        if($clock()>=$candidate['valid_until']) throw new DomainException('Geographic source review expired.');
        $same=cms_transaction($db,static function(PDO $db)use($p):bool {
            return cms_core_service_block_state('position',$db)==='ready'&&hash_equals($p['catalogue_sha256'],
                hash('sha256',cms_store_read(cms_geodata_catalog_address(),$db)??''));
        });
        if(!$same) throw new DomainException('Geographic source policy changed during staging.');
    };
    $guard();
    $r=cms_geodata_tile_stage($candidate['review'],$directory,
        static function(...$args)use($guard,$read):array {
            $guard();$result=$read(...$args);$guard();return $result;
        });
    $guard();
    return $r+['catalogue_sha256'=>$p['catalogue_sha256'],'source_id'=>$id,'valid_until'=>$candidate['valid_until']];
}
