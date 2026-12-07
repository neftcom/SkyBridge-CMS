<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/geodata-catalog.php';
function gc_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function gc_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Expected geographic rejection');}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$encode=static fn(array $r)=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
$sourceHash=str_repeat('a',64);
$terrain=['model_id'=>'fixture','revision'=>'r1','source_sha256'=>$sourceHash,'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,'values_m'=>[['10','20','30'],['40','50','60'],['70','80','90']]]];
$dataset=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
    'provenance'=>['source'=>'reviewed synthetic','sha256'=>$sourceHash],'data'=>['terrain'=>$terrain],
    'probe'=>['points'=>[['latitude'=>'0','longitude'=>'179']]]];
$data=$encode($dataset);$digest=hash('sha256',$data);
cms_block_dataset_install($db,$data,$digest);
$extent=['south'=>'-10','north'=>'10','west'=>'170','east'=>'-170','zoom'=>2];
$review=['format'=>1,'provider'=>'fixture','revision'=>'r1','license'=>'Fixture','attribution'=>'Synthetic review',
    'url_template'=>'https://maps.example.test/{z}/{x}/{y}.png','kind'=>'map-png','tile_pixels'=>256,'extent'=>$extent,
    'tiles'=>[]];
foreach([[3,1],[0,1],[3,2],[0,2]] as [$x,$y]) $review['tiles'][]=['x'=>$x,'y'=>$y,'bytes'=>100,'sha256'=>hash('sha256',"$x:$y")];
$map=['id'=>'maps','kind'=>'xyz','valid_until'=>2000,'allow_display'=>true,'allow_download'=>true,'cache_bytes'=>400,'review'=>$review];
$dem=['id'=>'dem','kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,'dataset_sha256'=>$digest,
    'license'=>'Fixture','attribution'=>'Synthetic elevation'];
$record=['format'=>1,'sources'=>[$map,$dem]];
$bytes=$encode($record);$hash=hash('sha256',$bytes);$empty=hash('sha256','');
gc_check(cms_geodata_catalog_replace($db,$bytes,$hash,$empty)['sources']===['dem','maps'],'Reviewed sources installed');
gc_check(cms_transaction($db,'cms_geodata_catalog_snapshot')['sha256']===$hash,'Existing private record store');
gc_reject(fn()=>cms_geodata_catalog_replace($db,$bytes,$hash,$empty));
gc_reject(fn()=>cms_geodata_catalog_replace($db,$bytes,$empty,$hash));
$sub=['south'=>'0','north'=>'10','west'=>'170','east'=>'-170','zoom'=>2];
$p=cms_geodata_catalog_map_plan($db,$sub,null,1000,true);
gc_check($p['state']==='available'&&count($p['candidates'])===1&&count($p['candidates'][0]['review']['tiles'])===2,'Exact reviewed tile subset');
gc_check(cms_geodata_catalog_map_plan($db,array_replace($sub,['west'=>'0','east'=>'90']),null,1000,true)['state']==='unavailable','No unreviewed tile fallback');
gc_check(cms_geodata_catalog_map_plan($db,$sub,null,2000,true)['state']==='unavailable','Expiry fails closed');
$request=['source_kind'=>'dtm','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'points'=>[['latitude'=>'0','longitude'=>'179'],['latitude'=>'1','longitude'=>'-180']]];
$p=cms_geodata_catalog_terrain_plan($db,$request,null,1000);
gc_check($p['state']==='available'&&$p['candidates'][0]['counts']['ok']===2&&$p['candidates'][0]['dataset_sha256']===$digest,'Installed terrain and exact datum selection');
$request['points'][]=['latitude'=>'10','longitude'=>'0'];
$p=cms_geodata_catalog_terrain_plan($db,$request,null,1000);
gc_check($p['state']==='partial'&&$p['candidates']===[]&&$p['incomplete'][0]['counts']['outside']===1,'Incomplete terrain is not complete coverage');
gc_check(cms_geodata_catalog_terrain_plan($db,array_replace($request,['source_kind'=>'dsm']),null,1000)['state']==='unavailable','No silent DTM/DSM switch');
$bad=$record;$bad['sources'][1]['dataset_sha256']=str_repeat('f',64);$b=$encode($bad);
gc_reject(fn()=>cms_geodata_catalog_replace($db,$b,hash('sha256',$b),$hash));
$bad=$record;$bad['sources'][0]['cache_bytes']=399;$b=$encode($bad);
gc_reject(fn()=>cms_geodata_catalog_replace($db,$b,hash('sha256',$b),$hash));
gc_check(cms_transaction($db,'cms_geodata_catalog_snapshot')['sha256']===$hash,'Failed replacement atomic');
$record['sources'][0]['allow_download']=false;$b=$encode($record);$h=hash('sha256',$b);
cms_geodata_catalog_replace($db,$b,$h,$hash);
gc_check(cms_geodata_catalog_map_plan($db,$sub,null,1000,true)['state']==='unavailable'&&
    cms_geodata_catalog_map_plan($db,$sub,null,1000,false)['state']==='available','Download and display policies separate');
// Full acquisition boundary with real small PNG bytes, no external traffic.
$chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
$png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',256,256,8,0,0,0,0)).
    $chunk('IDAT',gzcompress(str_repeat("\x00".str_repeat("\x55",256),256))).$chunk('IEND','');
$record['sources'][0]['allow_download']=true;
$record['sources'][0]['cache_bytes']=strlen($png);
foreach($record['sources'][0]['review']['tiles'] as &$tile) {$tile['bytes']=strlen($png);$tile['sha256']=hash('sha256',$png);}
unset($tile);
$b=$encode($record);$stageHash=hash('sha256',$b);cms_geodata_catalog_replace($db,$b,$stageHash,$h);
$dir=sys_get_temp_dir().'/cms-gc-'.bin2hex(random_bytes(8));if(!mkdir($dir,0700)) throw new RuntimeException('Fixture directory.');
$now=1000;$calls=0;$clock=static function()use(&$now):int {return $now;};
$reader=static function($url,$authorize,...$args)use($png,&$calls,&$now):array {
    ++$calls;$authorize($url);$now=2000;return ['url'=>$url,'body'=>$png,'type'=>'image/png'];
};
try {
    gc_reject(fn()=>cms_geodata_catalog_stage_map($db,$sub,'maps',$dir,$reader,$clock));
    gc_check($calls===1&&(glob($dir.'/*')?:[])===[],'Expired response never published');
    $now=1000;
    $okReader=static function($url,$authorize,...$args)use($png,&$calls):array {
        ++$calls;$authorize($url);return ['url'=>$url,'body'=>$png,'type'=>'image/png'];
    };
    $r=cms_geodata_catalog_stage_map($db,$sub,'maps',$dir,$okReader,$clock);
    gc_check($r['downloaded']===1&&$r['reused']===1&&$r['catalogue_sha256']===$stageHash&&$calls===2,'Exact policy-bound staging receipt');
    $now=2000;gc_reject(fn()=>cms_geodata_catalog_stage_map($db,$sub,'maps',$dir,$okReader,$clock));
    gc_check($calls===2,'Expired cache not granted by a new staging request');
} finally {foreach(glob($dir.'/*')?:[] as $path) unlink($path);rmdir($dir);}
echo "GEODATA_CATALOG=PASS\n";
