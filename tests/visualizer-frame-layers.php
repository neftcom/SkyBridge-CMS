<?php
// SPDX-License-Identifier: MIT
// An independent consumer using only the common visualizer and typed block operations.
if (PHP_SAPI !== 'cli') exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/sky-spatial.php';
require_once dirname(__DIR__).'/system/core/visualizer/sky-request.php';
require_once dirname(__DIR__).'/system/core/visualizer/frame-layer.php';

function layer_check(bool $ok, string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function layer_reject(callable $run): void {
    try { $run(); } catch (InvalidArgumentException|DomainException $e) { return; }
    throw new LogicException('Expected invalid layer to be refused.');
}

$camera = ['position'=>['3','3','3'], 'target'=>['0','0','0'], 'up'=>['0','0','1']];
$columns = [];
foreach (['id','x','y','z'] as $key) $columns[] = ['id'=>$key, 'label'=>$key, 'kind'=>$key==='id'?'text':'number'];
$data = ['format'=>1,'columns'=>$columns,'rows'=>[['station','0','0','0'],['sensor','1','0','0']]];
$source = hash('sha256',cms_visualizer_dataset_bytes($data));
$groups = [['id'=>'equipment','objects'=>['sensor']]];
$layers = ['format'=>1,'frame'=>'local-ENU-m','source_sha256'=>$source,'groups'=>$groups];
$build = static fn($layers)=>cms_visualizer_spatial_spatial($data,'local-ENU-m',$camera,[],null,null,$layers);
$scene = $build($layers);
layer_check($scene['layers']===$layers,'Neutral static layer');
layer_reject(fn()=>$build(array_replace($layers,['frame'=>'WGS84-ECEF-m'])));
layer_reject(fn()=>$build(array_replace($layers,['groups'=>[...$groups,['id'=>'other','objects'=>['sensor']]]])));
layer_reject(fn()=>$build(array_replace($layers,['groups'=>[['id'=>'foreign','objects'=>['unknown']]]])));
$panel = $scene['model_sha256'];
$timeline = cms_visualizer_timeline_model([['scene_sha256'=>$panel,'objects'=>$scene['points']]], [100,200], [
    ['panel'=>0,'scene_sha256'=>$panel,'epoch'=>100,'object_id'=>'station'],
    ['panel'=>0,'scene_sha256'=>$panel,'epoch'=>200,'object_id'=>'sensor']
]);
$layer = ['format'=>1,'track_sha256'=>$source,'scene_sha256'=>$panel,'coordinate_frame'=>'local-ENU-m',
    'frames'=>[['epoch'=>100,'members'=>['station']],['epoch'=>200,'members'=>['sensor']]]];
$bind = static fn($layer)=>cms_visualizer_bind_frame_layer($timeline,0,$source,$layer,static fn($f)=>$f['members']);
layer_check($bind($layer)===$layer,'Neutral time layer');
foreach (['format'=>2,'track_sha256'=>str_repeat('0',64),'scene_sha256'=>str_repeat('1',64)] as $key=>$value)
    layer_reject(fn()=>$bind(array_replace($layer,[$key=>$value])));
$bad=$layer;$bad['frames'][0]['members']=['sensor'];layer_reject(fn()=>$bind($bad));
$bad=$layer;$bad['frames']=array_reverse($bad['frames']);layer_reject(fn()=>$bind($bad));
$bad=$layer;array_pop($bad['frames']);layer_reject(fn()=>$bind($bad));
echo "NEUTRAL_SPATIAL_AND_TIME_LAYERS=PASS\n";

$mode=$argv[1]??'--neutral';
if ($mode==='--zero-blocks') {
    layer_check(cms_core_service_block_selection()===[], 'Neutral distribution selected a thematic block');
    layer_reject(fn()=>cms_core_api_call('block.astrology.divisions',[],null,1));
}
if (in_array($mode,['--provider','--physical'],true)) {
    $observer=['latitude'=>'51.4779','longitude'=>'0','height_m'=>'20'];
    $start=946728000;
    $overview=cms_core_api_call('block.astronomy.sky_overview',['utc'=>$start,'bodies'=>['sun','moon']],null,1);
    layer_check($overview['utc']===$start&&$overview['frame']==='earth-rotating-equatorial'&&
        array_column($overview['directions'],'id')===['sun','moon'],'Opening sky epoch, reference frame and identities');
    foreach($overview['directions'] as $row)
        layer_check(abs(array_sum(array_map(static fn($v)=>(float)$v**2,$row['vector']))-1)<1e-8,'Celestial unit direction');
    $axes=cms_core_api_call('block.astronomy.ecliptic_bases',['utc'=>$start,'latitude'=>'0','longitude'=>'0','offset_degrees'=>'24'],null,1);
    layer_check($axes['utc']===$start&&count($axes['earth'])===4&&count($axes['local'])===4,'Dated axes without Veda');
    $input=['start_utc'=>$start,'end_utc'=>$start+7200,'step_seconds'=>3600,'observer'=>$observer,
        'mode'=>'topocentric-geometric','bodies'=>['sun','moon']];
    $track=cms_core_api_call('block.astronomy.observer_track',$input,null,1);
    $labels=['sky_title'=>'Sky','description'=>'Observer directions','altitude_title'=>'Altitude',
        'elapsed_seconds'=>'Seconds','cardinal_labels'=>['N','E','S','W']];
    $options=cms_visualizer_sky_owner_options($input,$labels,['sun'=>'Sun','moon'=>'Moon']);
    $fallback=null;
    $model=cms_visualizer_spatial_sky($track,null,$options['options'],$options['labels'],'5000',null,$fallback,true);
    $earth=$model['earth'];
    layer_check(in_array('observer',array_column($earth['points'],'id'),true)&&$earth['frame']==='WGS84-ECEF-m','Earth observer');
    $groups=array_column($earth['layers']['groups'],'objects','id');
    layer_check(isset($groups['bodies'],$groups['equator'],$groups['ecliptic'])&&!isset($model['astrology']),'Physical view alone');
    layer_check($earth['layers']['source_sha256']===$model['binding']['observation_sha256'],'Spatial observation binding');
    $raw=cms_core_api_call('block.astronomy.celestial_transform',['source_frame'=>'true-ecliptic-of-date',
        'target_frame'=>'earth-rotating-equatorial','utc'=>$start,'directions'=>array_map(
            static fn($i)=>['id'=>'ring-'.$i,'longitude_degrees'=>(string)($i*10),'latitude_degrees'=>'0'],range(0,35))],null,1);
    layer_check(hash('sha256',cms_visualizer_dataset_bytes($raw))===$model['observation']['reference_rings']['ecliptic_sha256'],'Original numerical receipt');
    if ($mode==='--physical') {
        layer_check(cms_core_service_block_state('astrology')==='disabled', 'Astrology still enabled');
        layer_reject(fn()=>cms_core_api_call('block.astrology.divisions',[],null,1));
        echo "INDEPENDENT_OBSERVER_WITHOUT_ASTROLOGY=PASS\n";
        exit;
    }
    $frames=[];
    foreach ($model['timeline']['frames'] as $frame) {
        $epoch=$frame['epoch'];
        $angular=cms_core_api_call('block.astronomy.angular_sample',['utc'=>$epoch,'ayanamsa'=>'lahiri','bodies'=>$input['bodies']],null,1);
        $longitudes=array_column($angular['positions'],'longitude','body');
        $positions=[];
        foreach ($model['samples'] as $row) if ($row['epoch']===$epoch)
            $positions[]=['body'=>$row['body'],'object_id'=>$row['object_id'],'longitude'=>$longitudes[$row['body']]];
        $request=['epoch'=>$epoch,'positions'=>$positions,'ayanamsa'=>$angular['ayanamsa']];
        $result=cms_core_api_call('block.astrology.scene_frame',$request,null,1);
        layer_check(cms_core_api_read_many('block.astrology.scene_frame',[$request])===[$result],'Scalar and batch agree');
        $frames[]=$result;
    }
    $source=$model['observation']['track_sha256'];
    $layer=['format'=>1,'scene_sha256'=>$earth['model_sha256'],'track_sha256'=>$source,
        'coordinate_frame'=>'geocentric-ecliptic-longitude','frames'=>$frames];
    $attached=cms_visualizer_bind_frame_layer($model['timeline'],0,$source,$layer,static fn($f)=>array_column($f['positions'],'object_id'));
    layer_check(count($attached['frames'])===count($model['timeline']['frames']),'Thematic contribution covers the same timeline');
    foreach (get_included_files() as $path) layer_check(!str_contains($path,'/modules/veda/'),'Veda was loaded');
    echo "INDEPENDENT_OBSERVER_WITH_OPTIONAL_ASTROLOGY=PASS\n";
}
