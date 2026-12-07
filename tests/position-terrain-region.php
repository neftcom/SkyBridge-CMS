<?php
// SPDX-License-Identifier: MIT
// Reviewed regional preparation with the native private dataset store.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require_once $source.'/system/core/geodata-terrain-region.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;
function region_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function region_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException|DomainException|RuntimeException $e) {region_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function region_install(PDO $db,array $tile,string $id): array {
    $record=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
        'provenance'=>['source'=>'synthetic terrain '.$id,'sha256'=>$tile['source_sha256']],
        'data'=>['terrain'=>$tile],'probe'=>['points'=>[['latitude'=>$tile['grid']['latitude_south'],
            'longitude'=>$tile['grid']['longitude_west']]]]];
    $raw=cms_calculation_json($record);$sha=hash('sha256',$raw);
    cms_block_dataset_install($db,$raw,$sha);
    return ['id'=>$id,'kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,
        'dataset_sha256'=>$sha,'license'=>'Fixture license','attribution'=>'Synthetic tile '.$id];
}
$a=['model_id'=>'region-fixture','revision'=>'a','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,
    'values_m'=>[['10','20','30'],['40','50','60']]]];
$b=$a;$b['revision']='b';$b['source_sha256']=str_repeat('b',64);$b['grid']['longitude_west']='-179';
$b['grid']['values_m']=[['30','31','32'],['60','61','62']];
$east=region_install($db,$b,'east');$west=region_install($db,$a,'west');
$catalogue=['format'=>1,'sources'=>[$west,$east]];
$raw=cms_calculation_json($catalogue);$hash=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$hash,hash('sha256',''));
$window=['latitude_south'=>'0','longitude_west'=>'-180','latitude_step'=>'1','longitude_step'=>'1','rows'=>2,'columns'=>4];
$request=['catalogue_sha256'=>$hash,'sources'=>['west','east'],'anchor_longitude'=>'179','window'=>$window,
    'operation'=>'terrain_heights','probe'=>['points'=>[['latitude'=>'0','longitude'=>'-178']]]];
$before=cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn();
$candidate=cms_geodata_region_prepare($db,$request,1000);$r=$candidate['receipt'];$bytes=$candidate['envelope_bytes'];
$record=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);$sha=hash('sha256',$bytes);
region_check($r['state']==='prepared-not-installed'&&$r['dataset']['state']==='reviewed-not-installed'&&
    $r['dataset']['sha256']===$sha&&$r['mosaic_state']==='complete'&&$r['available_nodes']===8&&
    $r['catalogue_sha256']===$hash&&array_column($r['sources'],'id')===['east','west'],
    'Source selection, exact envelope and coverage receipt');
region_check($r['sources'][0]['dataset_sha256']===$east['dataset_sha256']&&$r['sources'][0]['license']==='Fixture license'&&
    $r['sources'][1]['attribution']==='Synthetic tile west'&&$r['valid_until']===2000,
    'Original installed digests, attribution and expiry retained');
region_check($record['data']['terrain']['grid']['values_m']===[['20','30','31','32'],['50','60','61','62']]&&
    $record['provenance']['sha256']===$r['mosaic_input_sha256']&&
    $record['data']['terrain']['source_sha256']===$r['mosaic_input_sha256']&&
    cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn()===$before,
    'No automatic installation or mutation');
$again=cms_geodata_region_prepare($db,array_replace($request,['sources'=>['east','west']]),1000);
region_check($again===$candidate,'Canonical source order produces identical candidate and receipt');
$dir=DR.'/regional-output';if(!mkdir($dir,0700)) throw new RuntimeException('Fixture directory.');
$path=$dir.'/region.json';
$published=cms_geodata_region_publish($db,$request,$path,static fn():int=>1000);
region_check($published['dataset']['sha256']===$sha&&file_get_contents($path)===$bytes&&
    $published['file']==='region.json'&&($published['state']==='prepared-not-installed'),
    'Common protected immutable publication');
region_reject(fn()=>cms_geodata_region_publish($db,$request,$path,static fn():int=>1000),'No overwrite of reviewed candidate');
$now=1000;$calls=0;
$clock=static function()use(&$calls):int {return ++$calls===1?1000:2000;};
region_reject(fn()=>cms_geodata_region_publish($db,$request,$dir.'/expired.json',$clock),'Expiry before publication');
region_check(!file_exists($dir.'/expired.json'),'Expired preparation publishes nothing');
$installed=cms_block_dataset_install($db,$bytes,$sha);
$result=cms_block_dataset_run($db,'block.position.terrain_heights',$sha,$request['probe']);
region_check($installed['state']==='installed'&&$result['result']['samples'][0]===['state'=>'ok','height_m'=>'31']&&
    cms_calculation_digest($result['result'])===$r['probe_result_sha256'],'Candidate installs and executes through the ordinary dataset API');
foreach([['catalogue_sha256'=>str_repeat('0',64)],['sources'=>['east','east']],['sources'=>['missing']],
    ['operation'=>'terrain_normalize'],['probe'=>['terrain'=>$a]],
    ['window'=>array_replace($window,['longitude_west'=>'20'])]] as $patch)
    region_reject(fn()=>cms_geodata_region_prepare($db,array_replace($request,$patch),1000),'Invalid or unavailable region request');
$catalogue['sources'][0]['allow_display']=false;$raw=cms_calculation_json($catalogue);$next=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$next,$hash);
region_reject(fn()=>cms_geodata_region_prepare($db,$request,1000),'Changed catalogue invalidates earlier request');
region_reject(fn()=>cms_geodata_region_prepare($db,array_replace($request,['catalogue_sha256'=>$next]),1000),'Revoked source refused');
region_reject(fn()=>cms_geodata_region_prepare($db,array_replace($request,['catalogue_sha256'=>$next,'sources'=>['east']]),2000),
    'Expired installed source refused');
unlink($path);rmdir($dir);
echo "POSITION_TERRAIN_REGION=PASS checks=$n\n";
