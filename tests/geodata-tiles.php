<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/tile-preview.php';
function tile_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function tile_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid tile accepted');}
// Construct a real 256x256 grayscale PNG without a GD dependency.
$chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
$body="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',256,256,8,0,0,0,0)).
    $chunk('IDAT',gzcompress(str_repeat("\x00".str_repeat("\x7f",256),256))).$chunk('IEND','');
$receipt=['bytes'=>strlen($body),'sha256'=>hash('sha256',$body)];
$review=['format'=>1,'provider'=>'fixture','revision'=>'r1','license'=>'Fixture',
    'attribution'=>'Synthetic & reviewed','url_template'=>'https://maps.example.test/{z}/{x}/{y}.png',
    'kind'=>'map-png','tile_pixels'=>256,
    'extent'=>['south'=>'0','north'=>'10','west'=>'170','east'=>'-170','zoom'=>2],
    'tiles'=>[['x'=>3,'y'=>1]+$receipt,['x'=>0,'y'=>1]+$receipt]];
$plan=cms_geodata_tile_plan($review);
tile_check(count($plan['coverage']['tiles'])===2&&$plan['specs']['3:1']['url']==='https://maps.example.test/2/3/1.png','Reviewed wrapped tile URLs');
foreach([['tiles'=>[$review['tiles'][0]]],['tiles'=>[$review['tiles'][0],$review['tiles'][0]]],
    ['url_template'=>'https://{x}.example.test/{z}/{y}.png'],['url_template'=>'https://maps.example.test/{z}/{x}/{y}.png?token=x']] as $patch)
    tile_reject(fn()=>cms_geodata_tile_plan(array_replace($review,$patch)));
$reads=0;
$read=static function($url,$authorize,$ms,$limit,$agent,$family,$resolve,$attempt,$clock,$hops)use($body,&$reads):array {
    ++$reads;tile_check($authorize($url)===$url&&$hops===1,'Existing bounded reader');
    return ['url'=>$url,'body'=>$body,'type'=>'image/png'];
};
$directory=sys_get_temp_dir().'/cms-tiles-'.bin2hex(random_bytes(8));if(!mkdir($directory,0700)) throw new RuntimeException('Fixture directory.');
try {
    $r=cms_geodata_tile_stage($review,$directory,$read);
    tile_check($r['downloaded']===1&&$r['reused']===1&&$reads===1,'Identical bytes reuse immutable file');
    $again=cms_geodata_tile_stage($review,$directory,$read);
    tile_check($again['downloaded']===0&&$again['reused']===2&&$reads===1,'Resume verified files');
    $preview=cms_geodata_tile_preview($review,$directory);
    tile_check(substr_count($preview['svg'],'data:image/png;base64,')===2&&
        str_contains($preview['svg'],'Synthetic &amp; reviewed')&&!str_contains($preview['svg'],'https://maps.example.test'),
        'Same SVG renderer for raster tiles and attribution');
    tile_check(hash('sha256',$preview['svg'])===$preview['sha256']&&$preview['review_sha256']===$r['review_sha256'],'Preview receipt');
    require __DIR__.'/geodata-terrain-map.php';
    require __DIR__.'/geodata-astrocartography.php';
    $file=$directory.'/'.$receipt['sha256'].'.png';file_put_contents($file,'tampered');
    try {cms_geodata_tile_stage($review,$directory,$read);throw new LogicException('Tampered file accepted');}
    catch(RuntimeException $e) {tile_check($reads===1,'Corrupt cache must fail before network');}
} finally {foreach(glob($directory.'/*')?:[] as $file) unlink($file);rmdir($directory);}
echo "GEODATA_TILES=PASS\n";
