<?php
// SPDX-License-Identifier: MIT
// Read-only routing of installed, reviewed DEM sources. Geographic
// coverage and lattice subdivision belong to the typed Position API.
// No new persistent registry, automatic download, rights or installation.
require_once __DIR__.'/geodata-terrain-region.php';

function cms_geodata_region_plan_request(array $r): array {
    cms_geodata_tile_keys($r,['catalogue_sha256','model_id','source_kind','anchor_longitude',
        'region','window_rows','window_columns']);
    if(!is_string($r['catalogue_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['catalogue_sha256'])||
        !is_string($r['model_id'])||$r['model_id']===''||strlen($r['model_id'])>128||
        !preg_match('//u',$r['model_id'])||preg_match('/[\x00-\x1f\x7f]/',$r['model_id'])||
        !in_array($r['source_kind'],['dtm','dsm'],true))
        throw new InvalidArgumentException('Invalid reviewed regional plan request.');
    $def=cms_core_block_api_definitions()['block.position.terrain_region_plan']??null;
    if(!$def) throw new DomainException('Position regional planning unavailable.');
    $input=array_intersect_key($r,$def['fields'])+['sources'=>[]];
    cms_core_api_input_definition($def,$input);
    return cms_calculation_canonical($r);
}
function cms_geodata_region_plan(PDO $db,array $request,int $now): array {
    if(PHP_SAPI!=='cli'||$now<1) throw new DomainException('Operator regional planning required.');
    $r=cms_geodata_region_plan_request($request);
    return cms_transaction($db,static function(PDO $db)use($r,$now):array {
        $snapshot=cms_geodata_catalog_snapshot($db);
        if(!hash_equals($r['catalogue_sha256'],$snapshot['sha256'])||
            cms_core_service_block_state('position',$db)!=='ready')
            throw new DomainException('Reviewed catalogue changed or Position unavailable.');
        $footprints=[];$sources=[];$excluded=[];$seen=[];$scanned=0;
        // Parse and verify one installed dataset at a time; keep only its
        // small footprint and immutable receipt, never the region's heights.
        foreach($snapshot['sources'] as $id=>$s) {
            if($s['kind']!=='terrain-heights') continue;
            $reason=null;
            if(!$s['allow_display']) $reason='display-disabled';
            elseif($now>=$s['valid_until']) $reason='expired';
            elseif(isset($seen[$s['dataset_sha256']])) $reason='duplicate-dataset';
            if($reason!==null) {$excluded[]=['id'=>$id,'reason'=>$reason];continue;}
            $review=cms_geodata_catalog_terrain($db,$s);$receipt=$review['receipt'];
            $scanned+=$receipt['bytes'];
            $t=$review['record']['data']['terrain'];$g=$t['grid'];
            if($t['model_id']!==$r['model_id']||$t['source_kind']!==$r['source_kind']||
                $t['vertical_reference']!=='ellipsoidal'||$t['vertical_datum']!=='WGS84-ellipsoid') {
                $excluded[]=['id'=>$id,'reason'=>'incompatible-reference'];
                unset($review,$receipt,$t,$g);continue;
            }
            $seen[$s['dataset_sha256']]=true;
            $window=array_intersect_key($g,array_fill_keys(['latitude_south','longitude_west',
                'latitude_step','longitude_step'],true))+['rows'=>count($g['values_m']),
                'columns'=>count($g['values_m'][0]??[])];
            $footprints[]=['id'=>$id,'window'=>$window,'periodic_longitude'=>$g['periodic_longitude']];
            $sources[$id]=['id'=>$id,'dataset_sha256'=>$receipt['sha256'],'bytes'=>$receipt['bytes'],
                'provenance'=>$receipt['provenance'],'valid_until'=>$s['valid_until'],
                'license'=>$s['license'],'attribution'=>$s['attribution']];
            unset($review,$receipt,$t,$g);
        }
        $input=['region'=>$r['region'],'anchor_longitude'=>$r['anchor_longitude'],
            'window_rows'=>$r['window_rows'],'window_columns'=>$r['window_columns'],'sources'=>$footprints];
        $plan=cms_core_api_call('block.position.terrain_region_plan',$input,CmsCoreApiContext::session($db),1);
        $excluded=[...$excluded,...$plan['rejected']];
        usort($excluded,static fn($a,$b)=>strcmp($a['id'],$b['id']));
        foreach($plan['rejected'] as $s) unset($sources[$s['id']]);
        foreach($plan['windows'] as &$w) {
            $bytes=0;$expiry=null;
            foreach($w['sources'] as $id) {
                $source=$sources[$id];
                $bytes+=$source['bytes'];
                $expiry=$expiry===null?$source['valid_until']:min($expiry,$source['valid_until']);
            }
            $w['source_bytes']=$bytes;$w['valid_until']=$expiry;
            $w['preparable']=$w['footprint_nodes']>0&&$w['within_node_budget']&&$bytes<=CMS_GEODATA_REGION_SOURCE_BYTES;
        }
        unset($w);
        $out=['format'=>1,'request'=>$r,'catalogue_sha256'=>$snapshot['sha256'],'algorithm'=>$plan['algorithm'],
            'coverage'=>'source-footprints-only','state'=>$plan['state'],'total_nodes'=>$plan['total_nodes'],
            'footprint_nodes'=>$plan['footprint_nodes'],'scanned_bytes'=>$scanned,
            'sources'=>array_values($sources),'excluded'=>$excluded,'windows'=>$plan['windows']];
        return $out+['plan_sha256'=>cms_calculation_digest($out)];
    });
}
// A selected planned window still uses the existing immutable envelope
// preparation/publication. Recompute the routing receipt to detect changed
// sources/expiry; then the ordinary preparation revalidates the catalogue,
// all selected bytes, actual elevations and the operation's semantic probe.
function cms_geodata_region_publish_planned(PDO $db,array $request,string $path,?callable $clock=null): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator planned window publication required.');
    cms_geodata_tile_keys($request,['plan_request','plan_sha256','window_index','operation','probe']);
    if(!is_array($request['plan_request'])||!is_string($request['plan_sha256'])||
        !preg_match('/^[a-f0-9]{64}$/D',$request['plan_sha256'])||
        !is_int($request['window_index'])||$request['window_index']<0||$request['window_index']>=64||
        !is_string($request['operation'])||!in_array($request['operation'],CMS_GEODATA_REGION_OPERATIONS,true)||
        !is_array($request['probe']))
        throw new InvalidArgumentException('Invalid planned window request.');
    $clock??='time';$p=cms_geodata_region_plan($db,$request['plan_request'],$clock());
    if(!hash_equals($p['plan_sha256'],$request['plan_sha256']))
        throw new DomainException('Reviewed region plan changed.');
    $w=$p['windows'][$request['window_index']]??null;
    if(!$w||!$w['preparable']) throw new DomainException('Planned window unavailable or exceeds preparation budget.');
    $r=cms_geodata_region_publish($db,['catalogue_sha256'=>$p['catalogue_sha256'],'sources'=>$w['sources'],
        'anchor_longitude'=>$p['request']['anchor_longitude'],'window'=>$w['window'],
        'operation'=>$request['operation'],'probe'=>$request['probe']],$path,$clock);
    return $r+['plan_sha256'=>$p['plan_sha256'],'window_index'=>$w['index'],
        'footprint_nodes'=>$w['footprint_nodes'],'coverage'=>'measured-nodes-in-selected-window'];
}
