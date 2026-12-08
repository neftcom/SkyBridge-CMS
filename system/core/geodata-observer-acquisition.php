<?php
// SPDX-License-Identifier: MIT
// Operator-only acquisition of reviewed, bounded raster windows. Footprints
// route missing stations; they do not prove measured coverage. Reuse the
// existing HTTPS transport, private file service and installed catalogue.
require_once __DIR__.'/geodata-observer-terrain.php';
require_once __DIR__.'/calculation-format.php';
const CMS_OBSERVER_DEM_REVIEW_BYTES=262144;
const CMS_OBSERVER_DEM_BATCH_BYTES=67108864;
const CMS_OBSERVER_DEM_BATCH_WINDOWS=8;

function cms_geodata_observer_dem_decimal($value,float $min,float $max): float {
    if(!is_string($value)||strlen($value)>40||!preg_match('/^-?(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,16})?$/D',$value))
        throw new InvalidArgumentException('Invalid reviewed geographic coordinate.');
    $n=(float)$value;
    if($n<$min||$n>$max)throw new InvalidArgumentException('Reviewed coordinate outside range.');
    return $n;
}
function cms_geodata_observer_dem_preparation(array $p): void {
    cms_geodata_tile_keys($p,['model_id','revision','source_kind','vertical_reference','vertical_datum',
        'tide_system','registration','row','column','rows','columns','target_grid']);
    foreach(['model_id','revision','vertical_datum'] as $k)
        if(!is_string($p[$k])||!preg_match('~^[A-Za-z0-9][A-Za-z0-9_.:+/-]{0,95}$~D',$p[$k]))
            throw new InvalidArgumentException('Invalid reviewed raster identity.');
    if($p['source_kind']!=='dtm'||!in_array($p['registration'],['Point','Area'],true)||
        !is_int($p['rows'])||!is_int($p['columns'])||$p['rows']<2||$p['rows']>256||
        $p['columns']<2||$p['columns']>256||$p['rows']*$p['columns']>16384)
        throw new InvalidArgumentException('Invalid reviewed DTM window.');
    if($p['vertical_reference']==='ellipsoidal') {
        if($p['vertical_datum']!=='WGS84-ellipsoid'||$p['tide_system']!=='not-applicable')
            throw new InvalidArgumentException('Invalid ellipsoidal height reference.');
    } elseif($p['vertical_reference']==='orthometric') {
        if($p['vertical_datum']==='WGS84-ellipsoid'||!in_array($p['tide_system'],['tide_free','zero_tide','mean_tide'],true))
            throw new InvalidArgumentException('Invalid orthometric height reference.');
    } else throw new InvalidArgumentException('Explicit height reference required.');
    if($p['target_grid']===null) {
        foreach(['row','column'] as $k)if(!is_int($p[$k])||$p[$k]<0||$p[$k]>10000000)
            throw new InvalidArgumentException('Invalid source raster window.');
    } else {
        if($p['row']!==null||$p['column']!==null||!is_array($p['target_grid'])||
            !array_is_list($p['target_grid'])||count($p['target_grid'])!==4)
            throw new InvalidArgumentException('Explicit target grid required.');
        [$s,$w,$dy,$dx]=$p['target_grid'];
        $s=cms_geodata_observer_dem_decimal($s,-90,90);$w=cms_geodata_observer_dem_decimal($w,-180,180);
        $dy=cms_geodata_observer_dem_decimal($dy,1e-9,180);$dx=cms_geodata_observer_dem_decimal($dx,1e-9,360);
        if($s+$dy*($p['rows']-1)>90||$w+$dx*($p['columns']-1)>180)
            throw new InvalidArgumentException('Reviewed target grid outside geographic range.');
    }
}
function cms_geodata_observer_dem_review(string $bytes,string $expected): array {
    if(PHP_SAPI!=='cli')throw new DomainException('Operator DEM review required.');
    if(strlen($bytes)>CMS_OBSERVER_DEM_REVIEW_BYTES||!preg_match('/^[a-f0-9]{64}$/D',$expected)||
        !hash_equals($expected,hash('sha256',$bytes)))throw new InvalidArgumentException('DEM inventory digest mismatch.');
    $r=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($r))throw new InvalidArgumentException('DEM inventory required.');
    cms_geodata_tile_keys($r,['format','sources']);
    if($r['format']!==1||!is_array($r['sources'])||!array_is_list($r['sources'])||count($r['sources'])>32)
        throw new InvalidArgumentException('Invalid DEM source inventory.');
    $out=[];$files=[];
    foreach($r['sources'] as $s) {
        if(!is_array($s))throw new InvalidArgumentException('DEM source required.');
        cms_geodata_tile_keys($s,['id','valid_until','allow_download','footprint','review','preparation']);
        $id=cms_geodata_catalog_id($s['id']);
        if(isset($out[$id])||!is_int($s['valid_until'])||$s['valid_until']<1||!is_bool($s['allow_download'])||
            !is_array($s['footprint'])||!is_array($s['review'])||!is_array($s['preparation']))
            throw new InvalidArgumentException('Invalid DEM source policy.');
        $f=$s['footprint'];cms_geodata_tile_keys($f,['south','north','west','east']);
        $south=cms_geodata_observer_dem_decimal($f['south'],-90,90);
        $north=cms_geodata_observer_dem_decimal($f['north'],-90,90);
        $west=cms_geodata_observer_dem_decimal($f['west'],-180,180);
        $east=cms_geodata_observer_dem_decimal($f['east'],-180,180);
        $width=$east-$west;if($width<0)$width+=360;
        if($south>=$north||$width<=0||$width>=180)throw new InvalidArgumentException('Invalid DEM footprint.');
        $spec=cms_geodata_review($s['review']);
        if($spec['kind']!=='terrain-geotiff'||strlen($spec['source'])>512)
            throw new InvalidArgumentException('Reviewed terrain raster required.');
        $digest=$spec['sha256'];
        if(isset($files[$digest])&&$files[$digest]!==$spec)throw new InvalidArgumentException('Inconsistent reviewed raster identity.');
        $files[$digest]=$spec;$s['review']=$spec;
        cms_geodata_observer_dem_preparation($s['preparation']);$out[$id]=$s;
    }
    ksort($out,SORT_STRING);return $out;
}

function cms_geodata_observer_dem_contains(array $f,array $p): bool {
    $lat=(float)$p['latitude'];$lon=(float)$p['longitude'];
    if($lat<(float)$f['south']||$lat>(float)$f['north'])return false;
    $span=(float)$f['east']-(float)$f['west'];if($span<0)$span+=360;
    $dx=fmod($lon-(float)$f['west']+360.0,360.0);
    return $dx<=$span;
}

// Greedy coverage of missing stations within a closed window/byte budget.
// Deterministic catalogue ID tie-break, unique immutable file accounting.
// Selection is planning only: verified rasters may still contain no-data.
function cms_geodata_observer_dem_plan(array $coverage,array $sources,string $reviewDigest,int $now): array {
    if(PHP_SAPI!=='cli'||$now<1)throw new DomainException('Operator DEM plan required.');
    $missing=$coverage['missing'];$remaining=array_fill_keys(array_keys($missing),true);
    $matches=[];
    foreach($sources as $id=>$s) {
        if(!$s['allow_download']||$now>=$s['valid_until'])continue;
        foreach($missing as $i=>$p)if(cms_geodata_observer_dem_contains($s['footprint'],$p))$matches[$id][$i]=true;
    }
    $selected=[];$files=[];$bytes=0;$expiry=null;
    while($remaining&&count($selected)<CMS_OBSERVER_DEM_BATCH_WINDOWS) {
        $best=null;$hit=[];$cost=0;
        foreach($matches as $id=>$indices) {
            $s=$sources[$id];$r=$s['review'];
            $add=isset($files[$r['sha256']])?0:$r['bytes'];
            if($add>CMS_OBSERVER_DEM_BATCH_BYTES-$bytes)continue;
            $covered=array_intersect_key($indices,$remaining);
            if(count($covered)>count($hit)){$best=$id;$hit=$covered;$cost=$add;}
        }
        if($best===null)break;
        $s=$sources[$best];$r=$s['review'];$bytes+=$cost;$files[$r['sha256']]=true;
        $expiry=$expiry===null?$s['valid_until']:min($expiry,$s['valid_until']);
        $selected[]=$s+['missing_stations'=>array_keys($hit)];
        $remaining=array_diff_key($remaining,$hit);unset($matches[$best]);
    }
    $total=count($missing);$left=count($remaining);
    $out=['format'=>1,'algorithm'=>'reviewed-dem-missing-station-plan-v1','coverage'=>'reviewed-footprints-only',
        'catalogue_sha256'=>$coverage['catalogue_sha256'],'observation_plan_sha256'=>$coverage['plan_sha256'],
        'review_sha256'=>$reviewDigest,'state'=>$total===0?'not-needed':(!$selected?'unavailable':($left?'partial':'planned')),
        'requested_stations'=>$total,'routed_stations'=>$total-$left,'unrouted_stations'=>array_keys($remaining),
        'unique_source_bytes'=>$bytes,'valid_until'=>$expiry,'selected'=>$selected];
    return $out+['plan_sha256'=>cms_calculation_digest($out)];
}
function cms_geodata_observer_dem_request(PDO $db,array $request,string $reviewBytes,string $reviewDigest,int $now): array {
    $sources=cms_geodata_observer_dem_review($reviewBytes,$reviewDigest);
    $coverage=cms_geodata_observer_terrain_plan($db,$request,$now);
    return cms_geodata_observer_dem_plan($coverage,$sources,$reviewDigest,$now);
}

// Recompute the exact operator-approved plan before any fetch. Network
// I/O is outside a DB transaction. Recheck catalogue/expiry before and
// after each read; verified immutable cached bytes can resume an attempt.
function cms_geodata_observer_dem_stage(PDO $db,array $request,string $reviewBytes,string $reviewDigest,
    string $confirm,string $directory,?callable $read=null,?callable $clock=null): array {
    $clock??='time';$plan=cms_geodata_observer_dem_request($db,$request,$reviewBytes,$reviewDigest,$clock());
    if(!hash_equals($plan['plan_sha256'],$confirm)||!$plan['selected'])
        throw new DomainException('DEM plan changed or no reviewed downloads required.');
    $guard=static function()use($db,$plan,$clock):void {
        if($clock()>=$plan['valid_until'])throw new DomainException('DEM review expired.');
        $same=cms_transaction($db,static fn(PDO $db):bool=>hash_equals($plan['catalogue_sha256'],
            cms_geodata_catalog_snapshot($db)['sha256'])&&cms_core_service_block_state('position',$db)==='ready');
        if(!$same)throw new DomainException('Installed geographic catalogue changed.');
    };
    $specs=[];$paths=[];
    foreach($plan['selected'] as $s) {
        $r=$s['review'];$digest=$r['sha256'];$specs[$digest]=$r;
        $paths[$digest]=$directory.'/'.$digest.'.tif';
        cms_file_private_evidence_path($paths[$digest],'tif');
    }
    $existing=[];$files=[];$guard();
    foreach($specs as $digest=>$spec)if(file_exists($paths[$digest])||is_link($paths[$digest])) {
        $body=cms_file_read_private_bytes($paths[$digest],$spec['bytes'],$digest,CMS_GEODATA_MAX_BYTES,'tif');
        cms_geodata_check_bytes($spec,$body);unset($body);
        $existing[$digest]=true;
    }
    $read??='cms_net_public_read';$reused=0;$downloaded=0;
    foreach($specs as $digest=>$spec) {
        $guard();
        if(isset($existing[$digest])) {
            $body=cms_file_read_private_bytes($paths[$digest],$spec['bytes'],$digest,CMS_GEODATA_MAX_BYTES,'tif');
            cms_geodata_check_bytes($spec,$body);unset($body);++$reused;
        } else {
            cms_geodata_fetch_private($spec,$directory,static function(...$args)use($guard,$read):array {
                $guard();$reply=$read(...$args);$guard();return $reply;
            });
            ++$downloaded;
        }
        $guard();
        $files[]=['sha256'=>$digest,'bytes'=>$spec['bytes'],'file'=>basename($paths[$digest])];
    }
    $guard();
    return ['format'=>1,'state'=>'verified-staged-not-installed','plan'=>$plan,
        'files'=>$files,'downloaded'=>$downloaded,'reused'=>$reused];
}
