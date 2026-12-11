<?php
// SPDX-License-Identifier: MIT
// Transport fixture uses TIFF signature bytes only. Real raster metadata
// and elevation decoding are tested independently by the optional importer.
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/system/core/geodata-observer-acquisition.php';
require_once dirname(__DIR__).'/system/core/geodata-observer-normalize.php';
function dem_check(bool $ok,string $why): void {if(!$ok)throw new LogicException($why);}
function dem_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}
    throw new LogicException('Expected rejected DEM input.');
}
$now=1000;$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$body="II\x2a\x00".str_repeat("\x00",8);$hash=hash('sha256',$body);
$source=['id'=>'fixture-dem','valid_until'=>2000,'allow_download'=>true,
    'footprint'=>['south'=>'-1','north'=>'1','west'=>'-1','east'=>'1'],
    'review'=>['format'=>1,'kind'=>'terrain-geotiff','url'=>'https://terrain.example.test/fixture.tif',
        'bytes'=>strlen($body),'sha256'=>$hash,'source'=>'Synthetic transport fixture',
        'license'=>'Fixture','attribution'=>'Synthetic source'],
    'preparation'=>['model_id'=>'fixture','revision'=>'1','source_kind'=>'dtm','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','tide_system'=>'not-applicable','registration'=>'Point',
        'row'=>0,'column'=>0,'rows'=>3,'columns'=>3,'target_grid'=>null]];
$encode=static fn(array $sources):string=>cms_calculation_json(['format'=>1,'sources'=>$sources]);
$raw=$encode([$source]);$sha=hash('sha256',$raw);
$review=cms_geodata_observer_dem_review($raw,$sha);
dem_check(array_keys($review)===['fixture-dem'],'Closed reviewed inventory');
dem_reject(fn()=>cms_geodata_observer_dem_review($raw,str_repeat('0',64)));
foreach([['allow_download'=>'yes'],['footprint'=>['south'=>'0','north'=>'1','west'=>'0','east'=>'180']],
    ['review'=>array_replace($source['review'],['url'=>'https://127.0.0.1/x.tif'])],
    ['preparation'=>array_replace($source['preparation'],['vertical_reference'=>'orthometric'])]] as $patch) {
    $b=$encode([array_replace($source,$patch)]);dem_reject(fn()=>cms_geodata_observer_dem_review($b,hash('sha256',$b)));
}
$seam=['south'=>'-1','north'=>'1','west'=>'179','east'=>'-179'];
dem_check(cms_geodata_observer_dem_contains($seam,['latitude'=>'0','longitude'=>'-180'])&&
    cms_geodata_observer_dem_contains($seam,['latitude'=>'0','longitude'=>'180'])&&
    !cms_geodata_observer_dem_contains($seam,['latitude'=>'0','longitude'=>'0']),'Antimeridian routing');
$left=$source;$left['id']='a-left';$left['footprint']['east']='0';
$right=$source;$right['id']='b-right';$right['footprint']['west']='0';
$off=$source;$off['id']='a-disabled';$off['allow_download']=false;
$expired=$source;$expired['id']='a-expired';$expired['valid_until']=$now;
$b=$encode([$right,$left,$off,$expired]);$bs=hash('sha256',$b);
$coverage=['catalogue_sha256'=>hash('sha256',''),'plan_sha256'=>str_repeat('a',64),'missing'=>[
    ['latitude'=>'0','longitude'=>'-0.5'],['latitude'=>'0','longitude'=>'0.5'],['latitude'=>'4','longitude'=>'4']]];
$p=cms_geodata_observer_dem_plan($coverage,cms_geodata_observer_dem_review($b,$bs),$bs,$now);
dem_check($p['state']==='partial'&&array_column($p['selected'],'id')===['a-left','b-right']&&
    $p['routed_stations']===2&&$p['unrouted_stations']===[2]&&$p['unique_source_bytes']===strlen($body),
    'Select useful windows, count shared raw bytes once, retain uncovered stations');
$request=['latitude'=>'0','longitude'=>'0','radius_m'=>'1000'];
$plan=cms_geodata_observer_dem_request($db,$request,$raw,$sha,$now);
dem_check($plan['state']==='planned'&&$plan['routed_stations']===577,'Missing observer stations route to reviewed footprint');
$reads=0;$clock=static fn():int=>$now;
$read=static function($url,$authorize,$ms,$limit,$agent,$family,$resolve,$attempt,$time,$hops)use($body,&$reads,$source):array {
    ++$reads;
    dem_check($url===$source['review']['url']&&$authorize($url)===$url&&$hops===1&&$limit===strlen($body),
        'Shared transport uses exact reviewed URL and byte budget');
    dem_reject(fn()=>$authorize('https://other.example.test/fixture.tif'));
    return ['url'=>$url,'body'=>$body,'type'=>'image/tiff'];
};
$directory=sys_get_temp_dir().'/cms-observer-dem-'.bin2hex(random_bytes(8));mkdir($directory,0700);
try {
    dem_reject(fn()=>cms_geodata_observer_dem_stage($db,$request,$raw,$sha,str_repeat('f',64),$directory,$read,$clock));
    dem_check($reads===0&&!glob($directory.'/*'),'Wrong confirmation cannot fetch');
    $r=cms_geodata_observer_dem_stage($db,$request,$raw,$sha,$plan['plan_sha256'],$directory,$read,$clock);
    dem_check($r['state']==='verified-staged-not-installed'&&$r['downloaded']===1&&$r['reused']===0&&$reads===1&&
        hash_file('sha256',$directory.'/'.$hash.'.tif')===$hash,'Reviewed immutable download');
    $r=cms_geodata_observer_dem_stage($db,$request,$raw,$sha,$plan['plan_sha256'],$directory,$read,$clock);
    dem_check($r['downloaded']===0&&$r['reused']===1&&$reads===1,'Verified source reused');
    file_put_contents($directory.'/'.$hash.'.tif',str_repeat('x',strlen($body)));
    dem_reject(fn()=>cms_geodata_observer_dem_stage($db,$request,$raw,$sha,$plan['plan_sha256'],$directory,$read,$clock));
    dem_check($reads===1,'Corrupt local bytes are not silently replaced');
    dem_reject(fn()=>cms_geodata_observer_dem_stage($db,$request,$raw,$sha,$plan['plan_sha256'],$directory,$read,static fn()=>2000));
    $empty=$encode([]);cms_geodata_catalog_replace($db,$empty,hash('sha256',$empty),$plan['catalogue_sha256']);
    dem_reject(fn()=>cms_geodata_observer_dem_stage($db,$request,$raw,$sha,$plan['plan_sha256'],$directory,$read,$clock));
    dem_check($reads===1,'Expiry and catalogue changes block old plan');
} finally {foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);}

// Use native Position's actual normalization, with a matching synthetic geoid.
$grid=['latitude_south'=>'0','longitude_west'=>'8.388333333479','latitude_step'=>'1','longitude_step'=>'1',
    'periodic_longitude'=>false,'values_m'=>[['10',null],['20','30']]];
$tile=['model_id'=>'fixture-dem','revision'=>'1','source_sha256'=>str_repeat('b',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'orthometric','vertical_datum'=>'fixture-geoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>'5','grid'=>$grid];
$gHash=str_repeat('c',64);
$geoid=['model_id'=>'fixture-geoid','revision'=>'sha256:'.$gHash,'horizontal_frame'=>'WGS84',
    'vertical_datum'=>'fixture-geoid','tide_system'=>'tide_free',
    'grid'=>array_replace($grid,['values_m'=>[['2','2'],['2','2']]])];
$dem=['receipt'=>['source_sha256'=>$tile['source_sha256'],'terrain_sha256'=>cms_calculation_digest($tile),
    'terrain_tide_system'=>'tide_free'],'terrain'=>$tile];
$geo=['receipt'=>['source_sha256'=>$gHash,'tile_sha256'=>cms_calculation_digest($geoid)],'input'=>$geoid];
$dr=cms_calculation_json($dem);$gr=cms_calculation_json($geo);
$result=cms_geodata_observer_normalize($db,$dr,hash('sha256',$dr),$gr,hash('sha256',$gr));
$env=json_decode($result['envelope_bytes'],true,32,JSON_THROW_ON_ERROR);
dem_check((float)$env['probe']['points'][0]['longitude']===(float)$grid['longitude_west'],'A decimal western edge probes the first known node');
dem_check($result['receipt']['normalization_state']==='partial'&&$result['receipt']['counts']['converted']===3&&
    $env['data']['terrain']['grid']['values_m']===[['12',null],['22','32']]&&
    $env['data']['terrain']['vertical_reference']==='ellipsoidal'&&
    $env['data']['terrain']['vertical_accuracy_m']===null,'Normalize only measured values with the existing geoid kernel');
dem_reject(fn()=>cms_geodata_observer_normalize($db,$dr,str_repeat('f',64),$gr,hash('sha256',$gr)));
$geo['input']['tide_system']='mean_tide';$geo['receipt']['tile_sha256']=cms_calculation_digest($geo['input']);
$wrong=cms_calculation_json($geo);
dem_reject(fn()=>cms_geodata_observer_normalize($db,$dr,hash('sha256',$dr),$wrong,hash('sha256',$wrong)));
echo "GEODATA_OBSERVER_ACQUISITION=PASS\n";
