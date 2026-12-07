<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
$encoded='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII=';
$image=['mime'=>'image/png','sha256'=>hash('sha256',base64_decode($encoded,true)),'base64'=>$encoded];
$raster=['id'=>'raster-image','type'=>'raster','style'=>['fill'=>'none','stroke'=>'none','stroke_width'=>'0','opacity'=>'1'],
    'x'=>'0','y'=>'0','width'=>'100','height'=>'100','image'=>$image];
$rs=['format'=>1,'title'=>'Raster','description'=>'Authorized bytes','width'=>100,'height'=>100,
    'layers'=>[['id'=>'raster-layer','visible'=>true,'objects'=>[$raster]]]];
$out=cms_core_api_call('visualizer.svg',['scene'=>$rs],null,1);
visual_check(str_contains($out['svg'],'href="data:image/png;base64,'.$encoded.'"'),'Inert validated raster payload');
foreach([['mime'=>'image/svg+xml'],['sha256'=>str_repeat('0',64)],['base64'=>'https://example.test/x'],
    ['base64'=>$encoded."\n"],['url'=>'https://example.test']] as $patch) {
    $bad=$rs;$bad['layers'][0]['objects'][0]['image']=array_replace($image,$patch);
    visual_reject(fn()=>cms_visualizer_svg($bad));
}
$bad=$rs;$bad['layers'][0]['objects'][0]['width']='0';visual_reject(fn()=>cms_visualizer_svg($bad));
$bad=$rs;$bad['layers'][0]['objects'][0]['image']['base64']=str_repeat('A',349532);
visual_reject(fn()=>cms_visualizer_svg($bad));
echo "CORE_VISUALIZER_RASTER=PASS\n";
