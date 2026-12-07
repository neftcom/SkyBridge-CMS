<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/geodata-acquisition.php';
function geodata_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function geodata_reject(callable $fn): void {
    try {$fn();} catch(InvalidArgumentException|DomainException $e) {return;}
    throw new LogicException('Invalid geographic source accepted.');
}
$body=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII=',true);
$spec=['format'=>1,'kind'=>'map-png','url'=>'https://maps.example.test/reviewed.png',
    'bytes'=>strlen($body),'sha256'=>hash('sha256',$body),'source'=>'Test image','license'=>'Fixture',
    'attribution'=>'Synthetic fixture'];
$read=static function($url,$authorize,$ms,$limit,$agent,$family,$resolve,$attempt,$clock,$hops)use($body):array {
    geodata_check($authorize($url)===$url&&$hops===1&&$limit===strlen($body),'Exact public source read budget');
    geodata_reject(fn()=>$authorize('https://other.example.test/other.png'));
    return ['url'=>$url,'body'=>$body,'type'=>'image/png'];
};
$r=cms_geodata_fetch($spec,$read);
geodata_check($r['receipt']['validation']['width']===1&&$r['receipt']['state']==='verified-not-installed','Verified raster header');
foreach([['url'=>'http://maps.example.test/x.png'],['url'=>'https://maps.example.test/x.png?token=secret'],
    ['url'=>'https://127.0.0.1/x.png'],['bytes'=>CMS_GEODATA_MAX_BYTES+1],['attribution'=>''],
    ['sha256'=>str_repeat('0',64)],['kind'=>'terrain-geotiff']] as $patch)
    geodata_reject(fn()=>cms_geodata_fetch(array_replace($spec,$patch),$read));
$tiff="II\x2a\x00".str_repeat("\x00",8);
$t=array_replace($spec,['kind'=>'terrain-geotiff','bytes'=>strlen($tiff),'sha256'=>hash('sha256',$tiff)]);
geodata_check(cms_geodata_check_bytes($t,$tiff)['validation']==='tiff-signature-only','TIFF metadata remains preparation responsibility');
$directory=sys_get_temp_dir().'/cms-geodata-'.bin2hex(random_bytes(8));
if(!mkdir($directory,0700)) throw new RuntimeException('Fixture directory');
try {
    $out=cms_geodata_fetch_private($spec,$directory,$read);
    $file=$directory.'/'.$out['file'];
    geodata_check($out['state']==='verified-staged'&&hash_file('sha256',$file)===$spec['sha256']&&
        (fileperms($file)&0077)===0,'Shared private immutable file publication');
    geodata_reject(fn()=>cms_geodata_fetch_private($spec,$directory,$read));
} finally {foreach(glob($directory.'/*')?:[] as $file) unlink($file);rmdir($directory);}
echo "GEODATA_ACQUISITION=PASS\n";
