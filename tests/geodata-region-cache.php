<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();require_once $source.'/system/core/geodata-terrain-region.php';
function cache_check(bool $v):void {if(!$v)throw new LogicException('Window cache fixture');}
$a=['model_id'=>'cache-fixture','revision'=>'a','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>'0',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,'values_m'=>[['10','11'],['12','13']]]];
$window=['latitude_south'=>'0','longitude_west'=>'0','latitude_step'=>'1','longitude_step'=>'1','rows'=>2,'columns'=>2];
$r=['catalogue_sha256'=>str_repeat('a',64),'anchor_longitude'=>'0','window'=>$window];
$sources=[['dataset_sha256'=>str_repeat('b',64)]];
$key=cms_geodata_region_cache_key($r,$sources);
$m=cms_core_api_call('block.position.terrain_mosaic',['tiles'=>[$a],'anchor_longitude'=>'0','window'=>$window],null,1);
cache_check(cms_geodata_region_cache_read($key)===null);
cache_check(cms_geodata_region_cache_write($key,$m));
cache_check(cms_geodata_region_cache_read($key)===$m);
$dir=cms_geodata_region_cache_dir(false);$file=$dir.'/'.substr($key,0,1).'.json';
cache_check((fileperms($dir)&0077)===0&&(fileperms($file)&0077)===0);
foreach([array_replace($r,['catalogue_sha256'=>str_repeat('c',64)]),array_replace($r,['anchor_longitude'=>'1']),
    array_replace($r,['window'=>array_replace($window,['columns'=>3])])] as $other){
    $k=cms_geodata_region_cache_key($other,$sources);cache_check($k!==$key&&cms_geodata_region_cache_read($k)===null);
}
$k=cms_geodata_region_cache_key($r,[['dataset_sha256'=>str_repeat('d',64)]]);
cache_check($k!==$key&&cms_geodata_region_cache_read($k)===null);
file_put_contents($file,'{"format":1}');cache_check(cms_geodata_region_cache_read($key)===null);
cache_check(cms_geodata_region_cache_write($key,$m)&&cms_geodata_region_cache_read($key)===$m);
unlink($file);symlink('/dev/null',$file);
cache_check(cms_geodata_region_cache_read($key)===null&&!cms_geodata_region_cache_write($key,$m));
unlink($file);echo "GEODATA_WINDOW_CACHE=PASS\n";
