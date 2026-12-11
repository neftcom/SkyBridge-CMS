<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/sky-spatial.php';
function frame_batch_check(bool $ok,string $label): void {
    if(!$ok)throw new LogicException($label);
    ++$GLOBALS['frame_batch_checks'];
}
$GLOBALS['frame_batch_checks']=0;
(static function(): void {
    $pointBatch=[['0','0','0'],['10','20','30'],['-1000000','2000000','-3000000'],['0.00001','-0.1','0.2']];
    foreach(['WGS84','GRS80'] as $model) foreach([['0','0','0'],['51.4779','-0.123','20'],['90','180','-10000'],['-90','-180','35786000']] as [$lat,$lon,$h]) {
        $origin=['ellipsoid'=>$model,'latitude_origin'=>$lat,'longitude_origin'=>$lon,'height_origin_m'=>$h];
        $forward=$pointBatch;
        foreach(['enu_to_ecef','ecef_to_enu'] as $direction) {
            $in=$origin+['direction'=>$direction];
            $batch=cms_core_api_call('block.position.local_frame_points',$in+['points_m'=>$forward],null,1)['points_m'];
            $scalar=[];foreach($forward as $v)$scalar[]=cms_core_api_call('block.position.local_frame',$in+['vector_m'=>$v],null,1)['vector_m'];
            frame_batch_check($batch===$scalar,'Scalar and batch coordinates must be identical');
            if($direction==='enu_to_ecef')$forward=$batch;
            else foreach($batch as $i=>$v)foreach($v as $j=>$x)
                frame_batch_check(abs((float)$x-(float)$pointBatch[$i][$j])<1e-6,'Round trip within one micrometre');
        }
    }
    $origin=['ellipsoid'=>'WGS84','latitude_origin'=>'51.4779','longitude_origin'=>'-0.123','height_origin_m'=>'20','direction'=>'enu_to_ecef'];
    foreach([[],array_fill(0,513,['0','0','0']),[['0','0']],[['0','NaN','0']],[['200000001','0','0']]] as $bad) {
        try {cms_core_api_call('block.position.local_frame_points',$origin+['points_m'=>$bad],null,1);}
        catch(InvalidArgumentException|DomainException $e){frame_batch_check(true,'Invalid batch rejected');continue;}
        throw new LogicException('Invalid batch accepted');
    }
    $observer=['latitude'=>'51.4779','longitude'=>'-0.123','height_m'=>'20'];
    $v=[];for($i=0;$i<1024;$i++)$v[]=[(string)($i*100),(string)($i*-200),(string)($i*50)];
    foreach([0,1,511,512,513,1024] as $n) {
        $points=array_slice($v,0,$n);$batch=cms_visualizer_spatial_sky_ecef($points,$observer,null);
        frame_batch_check(count($batch)===$n,'Chunk boundaries retain every point');
        if($n)foreach(array_unique([0,$n-1,min($n-1,511),min($n-1,512)]) as $i)
            frame_batch_check($batch[$i]===cms_core_api_call('block.position.local_frame',$origin+['vector_m'=>$points[$i]],null,1)['vector_m'],'Chunk order and identity');
        $inverse=cms_visualizer_spatial_sky_frame($batch,$observer,'ecef_to_enu',null);
        foreach($inverse as $i=>$point)foreach($point as $j=>$x)frame_batch_check(abs((float)$x-(float)$points[$i][$j])<1e-6,'Chunked inverse');
    }
    echo 'POSITION_LOCAL_FRAME_BATCH=PASS checks='.$GLOBALS['frame_batch_checks']."\n";
})();
