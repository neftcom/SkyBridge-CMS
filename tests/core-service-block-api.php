<?php
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function block_api_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function block_api_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}
    throw new LogicException('Expected API rejection.');
}
$op='block.geometry.normalize';$def=cms_core_api_catalog()[$op]??[];
block_api_check($def['service']==='geometry'&&$def['version']===1&&$def['effect']==='read'&&
    !isset($def['handler'],$def['block_operation'],$def['ai_public'],$def['ai_account']),'Typed internal operation');
block_api_check(!function_exists('cms_geometry_angle'),'Catalogue does not execute code');
block_api_check(cms_core_api_requirements(['geometry'],[$op=>1])===[$op=>1],'Declared service and version');
block_api_reject(fn()=>cms_core_api_requirements([],[$op=>1]));
block_api_reject(fn()=>cms_core_api_requirements(['geometry'],[$op=>2]));
$root=dirname(__DIR__);$caller=$root.'/modules/geometry-consumer-fixture/model.php';
block_api_reject(fn()=>cms_core_block_api_assert_caller($op,$caller)); // existing low-level consumer has not declared this operation
block_api_reject(fn()=>cms_core_block_api_assert_caller($op,$root.'/modules/text-library/model.php'));
if(($argv[1]??'')==='disabled'||($argv[1]??'')==='missing') {
    block_api_check($def['available']===false,'Known unavailable operation');
    block_api_reject(fn()=>cms_core_api_call($op,['degrees'=>'30']));
    block_api_reject(fn()=>cms_core_api_call('block.geometry.normalize_exact',['degrees'=>'30'],null,1));
    block_api_reject(fn()=>cms_core_api_call('block.geometry.vector_metrics',['a'=>['1','0'],'b'=>['0','1']],null,1));
    block_api_reject(fn()=>cms_core_api_call('block.geometry.circular_partition',['starts'=>['0','180'],'angles'=>['0'],'minimum_width'=>'0'],null,1));
    block_api_check(!function_exists('cms_geometry_angle'),'Unavailable code not executed');
    echo "CORE_BLOCK_API_UNAVAILABLE=PASS\n";exit;
}
block_api_check($def['available']===true,'Ready operation');
$r=cms_core_api_call($op,['degrees'=>'-30'],null,1);
block_api_check($r===['unsigned'=>'330.0000000000','signed'=>'-30.0000000000'],'Scalar API result');
$batch=cms_core_api_read_many($op,[['degrees'=>'180'],['degrees'=>'359.99999999999']]);
block_api_check($batch===[['unsigned'=>'180.0000000000','signed'=>'-180.0000000000'],['unsigned'=>'0.0000000000','signed'=>'0.0000000000']],'Batch and rounded boundary');
$sep=cms_core_api_call('block.geometry.separation',['longitude_a'=>'359','latitude_a'=>'0','longitude_b'=>'1','latitude_b'=>'0']);
block_api_check($sep===['degrees'=>'2.0000000000'],'Spherical geometry API');
$points=cms_core_api_call('block.geometry.circle_points',['angles'=>['0','90','180','270'],'radius'=>'3','center_x'=>'5','center_y'=>'7']);
block_api_check($points['points']===[['x'=>'8.0000000000','y'=>'7.0000000000'],['x'=>'5.0000000000','y'=>'4.0000000000'],['x'=>'2.0000000000','y'=>'7.0000000000'],['x'=>'5.0000000000','y'=>'10.0000000000']],'Circle projection API');
foreach([['degrees'=>30],['degrees'=>'NaN'],['degrees'=>'1e99'],['degrees'=>'30','handler'=>'phpinfo']] as $in)
    block_api_reject(fn()=>cms_core_api_call($op,$in));
block_api_reject(fn()=>cms_core_api_call($op,['degrees'=>'30'],null,2));
block_api_reject(fn()=>cms_core_api_call('block.geometry.separation',['longitude_a'=>'0','latitude_a'=>'91','longitude_b'=>'0','latitude_b'=>'0']));
$jobs=cms_core_api_read_jobs([['first'=>['operation'=>$op,'input'=>['degrees'=>'-30']],
    'second'=>['operation'=>$op,'input'=>[],'bindings'=>['degrees'=>['request'=>'first','field'=>'unsigned']]]]]);
// The existing compiler, not a second block executor, validates the graph.
block_api_check(!$jobs['failed']&&$jobs['results'][0]['second']===$r,'Existing read graph composition');
// Lossless transport is not the public calculation/display format. Keep the
// established rounded contract while preserving every binary64 result bit.
$exact='block.geometry.normalize_exact';
block_api_check(!isset(cms_core_api_definitions()[$exact]['calculation']),'Exact geometry is internal only');
foreach([0.0,-0.0,1.0,0.1,1e-14,-1e-14,1e-13,1e-300,5e-324,180.0-1e-12,180.0+1e-12,
    359.99999999999,360.0,360.00000000001,-359.99999999999,PHP_FLOAT_MIN,PHP_FLOAT_MAX,-PHP_FLOAT_MAX] as $v) {
    $out=cms_core_api_call($exact,['degrees'=>sprintf('%.17H',$v)],null,1);
    block_api_check(pack('E',(float)$out['unsigned'])===pack('E',cms_geometry_angle($v)),'Exact unsigned binary64');
    block_api_check(pack('E',(float)$out['signed'])===pack('E',cms_geometry_signed_angle($v)),'Exact signed binary64');
}
block_api_check((float)cms_core_api_call($exact,['degrees'=>'359.99999999999'])['unsigned']===359.99999999999,
    'No display rounding in exact normalization');
foreach(['-1e-14','1e-14','-1e-300','1e-300','-179.99999999999997'] as $tiny) {
    $signed=cms_core_api_call($exact,['degrees'=>$tiny],null,1)['signed'];
    block_api_check((float)$signed===(float)$tiny,'Canonical signed angle survives normalization');
}
block_api_check((float)cms_core_api_call($exact,['degrees'=>'180'],null,1)['signed']===-180.0,'Signed half-open seam');
foreach(['NaN','INF','1e999','1e-999','1e-324',' 1','1 ','1e','0x1','1.2.3',str_repeat('9',41)] as $v)
    block_api_reject(fn()=>cms_core_api_call($exact,['degrees'=>$v],null,1));
block_api_reject(fn()=>cms_core_api_call($exact,['degrees'=>30]));
block_api_reject(fn()=>cms_core_api_call($exact,['degrees'=>'1'],null,2));
// Shared geometry operations. Inputs/outputs are explicit decimal strings;
// comparisons of computed quantities use documented tolerances, not exact
// equality of transcendental functions across PHP/libm versions.
$g=static fn(string $name,array $in):array=>cms_core_api_call('block.geometry.'.$name,$in,null,1);
$near=static fn($a,$b,float $eps=1e-10):bool=>abs((float)$a-(float)$b)<=$eps;
$vecNear=static function(array $a,array $b,float $eps=1e-10)use($near):bool {
    if(count($a)!==count($b)) return false;
    foreach($a as $i=>$v) if(!$near($v,$b[$i],$eps)) return false;
    return true;
};
foreach(['circular_partition','vector_metrics','matrix_product','affine_transform','spherical_to_cartesian','cartesian_to_spherical','line_line_2d','line_plane','plane_plane','line_sphere','plane_sphere'] as $name)
    block_api_check(!isset(cms_core_api_definitions()['block.geometry.'.$name]['calculation']),'No unreviewed external calculation registration');
$sectorCases=0;
for($n=2;$n<=24;++$n) {
    $starts=[];$angles=[];$want=[];
    // Integral sector boundaries and a deliberately wrapped first start.
    for($i=0;$i<$n;++$i) $starts[]=(string)((17+intdiv(360*$i,$n))%360);
    for($i=0;$i<$n;++$i) {
        $a=(int)$starts[$i];$b=(int)$starts[($i+1)%$n];$w=($b-$a+360)%360;
        $angles[]=$starts[$i];$angles[]=(string)(($a+1)%360);$angles[]=(string)(($a+$w-1)%360);
        array_push($want,$i+1,$i+1,$i+1);
    }
    $r=$g('circular_partition',['starts'=>$starts,'angles'=>$angles,'minimum_width'=>'0']);
    block_api_check($r['sectors']===$want&&$near(array_sum($r['widths']),360),'Partition boundaries, wrap and coverage');
    $sectorCases+=count($angles);
}
$r=$g('circular_partition',['starts'=>['350','5','90','180'],'angles'=>['350','359.99999999999','0','360','5','89.999999999','90','180','349.999999999'],'minimum_width'=>'0']);
block_api_check($r['sectors']===[1,1,1,1,2,2,3,4,4],'Irregular partition and half-open boundary');
foreach([['starts'=>['0','180','90']],['starts'=>['0','0']],['starts'=>['0','360']],['starts'=>['0']],
    ['starts'=>['0','0.000000001','180'],'minimum_width'=>'1e-8'],['angles'=>['361']],['minimum_width'=>'-1']] as $bad)
    block_api_reject(fn()=>$g('circular_partition',array_replace(['starts'=>['0','180'],'angles'=>['0'],'minimum_width'=>'0'],$bad)));
$v=$g('vector_metrics',['a'=>['3','4'],'b'=>['0','2']]);
block_api_check($v['sum']===['3','6']&&$v['difference']===['3','2']&&$v['dot']==='8'&&$v['cross']===['0','0','6']&&
    $v['norm_a']==='5'&&$near($v['distance'],sqrt(13))&&$vecNear($v['projection_a_on_b'],[0,4]),'2D vector metrics');
$v=$g('vector_metrics',['a'=>['1','0','0'],'b'=>['0','1','0']]);
block_api_check($v['cross']===['0','0','1']&&$v['dot']==='0'&&$v['angle_degrees']==='90','3D cross and right angle');
$v=$g('vector_metrics',['a'=>['0','0'],'b'=>['0','0']]);
block_api_check($v['angle_degrees']===null&&$v['unit_a']===[]&&$v['projection_a_on_b']===[],'Undefined zero-vector operations');
$v=$g('vector_metrics',['a'=>['1e-100','0'],'b'=>['-1e-100','0']]);
block_api_check($near($v['angle_degrees'],180)&&$v['unit_a']===['1','0'],'Small vector normalization');
$v=$g('vector_metrics',['a'=>['0','0','0'],'b'=>['3','4','12']]);
block_api_check($v['norm_a']==='0'&&$v['norm_b']==='13'&&$v['unit_a']===[]&&
    $v['angle_degrees']===null&&$v['distance']==='13'&&$vecNear($v['unit_b'],[3/13,4/13,12/13]),
    'Reuse of norm preserves zero/nonzero vector semantics');
$v=$g('vector_metrics',['a'=>['3','4','12'],'b'=>['3','4','12']]);
block_api_check($v['norm_a']==='13'&&$v['norm_b']==='13'&&$v['unit_a']===$v['unit_b']&&
    $v['difference']===['0','0','0']&&$v['distance']==='0'&&$v['angle_degrees']==='0',
    'Exact repeated vector norm and difference');
foreach([['a'=>['1']],['b'=>['1','2','3']],['a'=>['NaN','0']],['a'=>['1e13','0']],['a'=>['1e-101','0']]] as $bad)
    block_api_reject(fn()=>$g('vector_metrics',array_replace(['a'=>['1','0'],'b'=>['0','1']],$bad)));
$matrix=[['0','-2','0'],['3','0','0'],['0','0','4']];
$points=[['1','2','3'],['-2','0','1'],['0','0','0']];
$off=['10','20','30'];
$forward=$g('affine_transform',['matrix'=>$matrix,'offset'=>$off,'points'=>$points,'mode'=>'forward']);
block_api_check($forward['points']===[['6','23','42'],['10','14','34'],['10','20','30']],'3D affine column-vector convention');
$back=$g('affine_transform',['matrix'=>$matrix,'offset'=>$off,'points'=>$forward['points'],'mode'=>'inverse']);
foreach($back['points'] as $i=>$p) block_api_check($vecNear($p,$points[$i]),'Affine round trip');
$prod=$g('matrix_product',['a'=>[['1','2'],['3','4']],'b'=>[['5','6'],['7','8']]]);
block_api_check($prod['matrix']===[['19','22'],['43','50']],'Matrix multiplication orientation');
$project=$g('affine_transform',['matrix'=>[['1','0'],['0','0']],'offset'=>['0','0'],'points'=>[['2','3']],'mode'=>'forward']);
block_api_check($project['points']===[['2','0']],'Singular forward projection is valid');
foreach([[['1','1'],['1','1']],[['1','0'],['0','1e-13']]] as $m)
    block_api_reject(fn()=>$g('affine_transform',['matrix'=>$m,'offset'=>['0','0'],'points'=>[['2','3']],'mode'=>'inverse']));
block_api_reject(fn()=>$g('affine_transform',['matrix'=>[['1','0'],['0','1']],'offset'=>['0','0'],'points'=>[['2','3']],'mode'=>'unknown']));
$sphericalCases=0;
foreach([-89.0,-60.0,-30.0,0.0,30.0,60.0,89.0] as $lat) foreach(range(0,330,30) as $lon) {
    $cart=$g('spherical_to_cartesian',['longitude'=>(string)$lon,'latitude'=>(string)$lat,'radius'=>'5'])['vector'];
    $sph=$g('cartesian_to_spherical',['vector'=>$cart]);
    $d=abs((float)$sph['longitude']-$lon);$d=min($d,360-$d);
    block_api_check($near($sph['radius'],5)&&$near($sph['latitude'],$lat)&&$d<1e-10,'Spherical round trip');
    ++$sphericalCases;
}
foreach([-90,90] as $lat) {
    $cart=$g('spherical_to_cartesian',['longitude'=>'123','latitude'=>(string)$lat,'radius'=>'2'])['vector'];
    $sph=$g('cartesian_to_spherical',['vector'=>$cart]);
    block_api_check($cart===['0','0',$lat<0?'-2':'2']&&$sph['longitude']===null&&$near($sph['latitude'],$lat),'Polar longitude undefined');
}
block_api_check($g('cartesian_to_spherical',['vector'=>['0','0','0']])===['radius'=>'0','longitude'=>null,'latitude'=>null],'Origin angles undefined');
block_api_reject(fn()=>$g('spherical_to_cartesian',['longitude'=>'0','latitude'=>'91','radius'=>'1']));
block_api_reject(fn()=>$g('spherical_to_cartesian',['longitude'=>'0','latitude'=>'0','radius'=>'-1']));
$line=['point_a'=>['0','0'],'direction_a'=>['2','0'],'point_b'=>['3','-1'],'direction_b'=>['0','4']];
$r=$g('line_line_2d',$line);
block_api_check($r===['state'=>'point','point'=>['3','0'],'distance_a'=>'3','distance_b'=>'1'],'2D lines unique point and unit parameters');
foreach([[['0','1'],['2','0'],'parallel'],[['1','0'],['-3','0'],'coincident'],[['0','1'],['1','1e-13'],'near-parallel']] as [$p,$u,$state])
    block_api_check($g('line_line_2d',array_replace($line,['point_b'=>$p,'direction_b'=>$u]))['state']===$state,'2D nonunique and near-parallel cases');
$linePlane=['point'=>['0','0','-2'],'direction'=>['0','0','2'],'plane_point'=>['0','0','0'],'normal'=>['0','0','3']];
$r=$g('line_plane',$linePlane);
block_api_check($r===['state'=>'point','point'=>['0','0','0'],'distance'=>'2'],'Line plane unique point');
block_api_check($g('line_plane',array_replace($linePlane,['direction'=>['1','0','0']]))['state']==='parallel','Line plane parallel');
block_api_check($g('line_plane',array_replace($linePlane,['point'=>['1','2','0'],'direction'=>['1','0','0']]))['state']==='contained','Line contained in plane');
$planes=['point_a'=>['1','0','0'],'normal_a'=>['1','0','0'],'point_b'=>['0','2','0'],'normal_b'=>['0','1','0']];
$r=$g('plane_plane',$planes);
block_api_check($r===['state'=>'line','point'=>['1','2','0'],'direction'=>['0','0','1']],'Two plane intersection line');
block_api_check($g('plane_plane',array_replace($planes,['normal_b'=>['1','0','0']]))['state']==='parallel','Distinct parallel planes');
block_api_check($g('plane_plane',array_replace($planes,['point_b'=>['1','2','0'],'normal_b'=>['-1','0','0']]))['state']==='coincident','Coincident planes');
$sphere=['point'=>['-3','0','0'],'direction'=>['2','0','0'],'center'=>['0','0','0'],'radius'=>'2'];
$r=$g('line_sphere',$sphere);
block_api_check($r===['state'=>'two-points','points'=>[['-2','0','0'],['2','0','0']],'distances'=>['1','5']],'Two ordered sphere intersections');
foreach([['2','tangent'],['3','disjoint'],['2.0000000000001','near-tangent']] as [$y,$state]) {
    $r=$g('line_sphere',array_replace($sphere,['point'=>['-3',$y,'0']]));
    block_api_check($r['state']===$state&&count($r['points'])===($state==='tangent'?1:0),'Line sphere degeneracy');
}
$ps=['plane_point'=>['0','0','3'],'normal'=>['0','0','2'],'center'=>['0','0','0'],'radius'=>'5'];
$r=$g('plane_sphere',$ps);
block_api_check($r['state']==='circle'&&$r['center']===['0','0','3']&&$r['normal']===['0','0','1']&&$r['radius']==='4','Plane sphere circle');
block_api_check($g('plane_sphere',array_replace($ps,['plane_point'=>['0','0','5']]))['state']==='tangent','Plane sphere tangent');
block_api_check($g('plane_sphere',array_replace($ps,['plane_point'=>['0','0','6']]))['state']==='disjoint','Plane sphere disjoint');
block_api_reject(fn()=>$g('line_sphere',array_replace($sphere,['radius'=>'0'])));
block_api_reject(fn()=>$g('line_plane',array_replace($linePlane,['normal'=>['0','0','0']])));
block_api_reject(fn()=>$g('line_line_2d',array_replace($line,['direction_a'=>['0','0']])));
echo "GEOMETRY_SPATIAL=PASS SECTOR_CASES=".$sectorCases." SPHERICAL_ROUNDTRIPS=".$sphericalCases."\n";

// Planar topology is generic and not implemented again in geographic code.
$v2=static fn($x,$y):array=>[(string)$x,(string)$y];
$shell=[$v2(0,0),$v2(10,0),$v2(10,10),$v2(0,10)];
$hole=[$v2(3,3),$v2(7,3),$v2(7,7),$v2(3,7)];
$r=$g('polygon_topology',['rings'=>[$shell,$hole],'points'=>[$v2(1,1),$v2(5,5),$v2(0,5),$v2(3,5),$v2(12,5)]]);
block_api_check($r===['orientations'=>['ccw','ccw'],'classifications'=>['inside','outside','boundary','boundary','outside']],'Planar hole classification and explicit orientation');
$clip=$g('polygon_clip_slab',['rings'=>[$shell,$hole],'min_x'=>'0','max_x'=>'5'])['polygons'];
block_api_check(count($clip)===1&&count($clip[0])===1,'Clipped hole becomes a notch');
$r=$g('polygon_topology',['rings'=>$clip[0],'points'=>[$v2(4,5),$v2(1,5),$v2(5,1)]]);
block_api_check($r['classifications']===['outside','inside','boundary'],'Notch remains outside');
$c=[$v2(0,0),$v2(10,0),$v2(10,2),$v2(2,2),$v2(2,8),$v2(10,8),$v2(10,10),$v2(0,10)];
$r=$g('polygon_clip_slab',['rings'=>[$c],'min_x'=>'5','max_x'=>'10']);
block_api_check(count($r['polygons'])===2,'Concave slab creates two separate shells');
$r=$g('polygon_clip_slab',['rings'=>[$shell,$hole],'min_x'=>'0','max_x'=>'10']);
block_api_check(count($r['polygons'])===1&&count($r['polygons'][0])===2,'Uncut hole preserved');
$r=$g('polygon_clip_slab',['rings'=>[$shell],'min_x'=>'11','max_x'=>'12']);
block_api_check($r['polygons']===[],'Disjoint slab has no area');
foreach([[[$v2(0,0),$v2(10,10),$v2(0,10),$v2(10,0)]],[$shell,[$v2(10,2),$v2(12,2),$v2(12,4),$v2(10,4)]],
    [$shell,$hole,[$v2(4,4),$v2(6,4),$v2(6,6),$v2(4,6)]],[$shell,[$v2(0,2),$v2(2,2),$v2(2,4),$v2(0,4)]]] as $bad)
    block_api_reject(fn()=>$g('polygon_topology',['rings'=>$bad,'points'=>[]]));
block_api_check(!isset(cms_core_api_definitions()['block.geometry.polygon_topology']['calculation']),'No unreviewed external geometry grant');
echo "GEOMETRY_POLYGON_TOPOLOGY=PASS\n";


// A chart on the unit sphere: pole and longitude do not have special roles.
$unit=static fn($x,$y,$z):array=>[(string)$x,(string)$y,(string)$z];
$spherical=['center'=>$unit(0,0,1),'rings'=>[[$unit(1,1,1),$unit(-1,1,1),$unit(-1,-1,1),$unit(1,-1,1)]],
    'points'=>[$unit(0,0,1),$unit(1,0,1),$unit(1,0,0),$unit(0,0,-1)],'boundary_degrees'=>'0'];
$r=$g('spherical_polygon_topology',$spherical);
block_api_check($r['orientations']===['ccw']&&$r['classifications']===['inside','boundary','outside','outside'],'Spherical hemisphere, boundary and opposite pole');
block_api_check(abs((float)$r['boundary_distance_degrees'][0]-45)<1e-10&&abs((float)$r['boundary_distance_degrees'][1])<1e-10,'Minor-arc angular distance');
$h=[$unit(0.2,0.2,1),$unit(-0.2,0.2,1),$unit(-0.2,-0.2,1),$unit(0.2,-0.2,1)];
$r=$g('spherical_polygon_topology',array_replace($spherical,['rings'=>[$spherical['rings'][0],$h],
    'points'=>[$unit(0,0,1),$unit(0.5,0,1),$unit(0.2,0,1)]]));
block_api_check($r['classifications']===['outside','inside','boundary'],'Spherical holes');
$bad=$spherical;$bad['rings'][0][0]=$unit(1,0,0);
block_api_reject(fn()=>$g('spherical_polygon_topology',$bad));
$bad=$spherical;$bad['rings'][0][0]=$bad['rings'][0][1];
block_api_reject(fn()=>$g('spherical_polygon_topology',$bad));
block_api_reject(fn()=>$g('spherical_polygon_topology',array_replace($spherical,['boundary_degrees'=>'2'])));
echo "GEOMETRY_SPHERICAL_POLYGON=PASS\n";

echo "CORE_BLOCK_API=PASS\n";

$ellLine=['point'=>['-5','0','0'],'direction'=>['7','0','0'],'semi_axes'=>['2','3','4']];
$r=$g('line_ellipsoid',$ellLine);
block_api_check($r['state']==='two-points'&&$vecNear($r['distances'],[3,7])&&
    $vecNear($r['points'][0],[-2,0,0])&&$vecNear($r['points'][1],[2,0,0]),'Ellipsoid signed distances');
$r=$g('line_ellipsoid',array_replace($ellLine,['point'=>['0','0','0'],'direction'=>['0','0','2']]));
block_api_check($vecNear($r['distances'],[-4,4]),'Ellipsoid centre and polar axis');
foreach(['3'=>'near-tangent','3.1'=>'disjoint'] as $y=>$want)
    block_api_check($g('line_ellipsoid',array_replace($ellLine,['point'=>['-5',(string)$y,'0']]))['state']===$want,'Ellipsoid '.$want);
foreach([['semi_axes'=>['0','3','4']],['semi_axes'=>['1e-7','3','4']],['direction'=>['0','0','0']],['point'=>['1e8','0','0']]] as $bad)
    block_api_reject(fn()=>$g('line_ellipsoid',array_replace($ellLine,$bad)));
block_api_check(!isset(cms_core_api_definitions()['block.geometry.line_ellipsoid']['calculation']),'No unreviewed ellipsoid calculation grant');
echo "GEOMETRY_LINE_ELLIPSOID=PASS\n";

// Analytic finite-sphere cone fixtures: rs=3, ro=1, L=20, apex=10.
$coneIn=['source_center'=>['20','0','0'],'target_center'=>['-5','0','0'],
    'source_radius'=>'3','occluder_radius'=>'1','target_radius'=>'0.1'];
$c=$g('sphere_tangent_cones',$coneIn);
block_api_check($c['domain']==='forward'&&$c['inner_region']==='umbra'&&$c['inner_state']==='contained'&&
    $c['outer_state']==='contained'&&$near($c['inner_apex_distance'],10)&&$near($c['inner_margin'],0.5)&&$near($c['outer_margin'],2),
    'Analytic umbra and outer cone');
foreach([[0.5,'partial','contained'],[1.2,'disjoint','contained'],[2.05,'disjoint','partial'],[3.0,'disjoint','disjoint']] as [$rho,$inner,$outer]) {
    $v=$g('sphere_tangent_cones',array_replace($coneIn,['target_center'=>['-5',(string)$rho,'0']]));
    block_api_check($v['inner_state']===$inner&&$v['outer_state']===$outer,'Finite target sphere cone relations');
}
$v=$g('sphere_tangent_cones',array_replace($coneIn,['target_center'=>['-15','0','0']]));
block_api_check($v['inner_region']==='antumbra'&&$v['inner_state']==='contained','Antumbra');
$v=$g('sphere_tangent_cones',array_replace($coneIn,['target_center'=>['-10','0','0']]));
block_api_check($v['inner_region']==='apex-spanning'&&$v['inner_state']==='not-evaluated','Apex spanning');
$v=$g('sphere_tangent_cones',array_replace($coneIn,['target_center'=>['5','0','0']]));
block_api_check($v['domain']==='outside-forward-domain'&&$v['outer_margin']===null,'No backward extension');
$v=$g('sphere_tangent_cones',array_replace($coneIn,['target_radius'=>'0.5']));
block_api_check($v['inner_state']==='near-contact','Near contact is not classified');
foreach([['source_radius'=>'1'],['target_radius'=>'-0.1'],['source_center'=>['4','0','0']],['source_center'=>['0','0','0']]] as $bad)
    block_api_reject(fn()=>$g('sphere_tangent_cones',array_replace($coneIn,$bad)));
block_api_check(!isset(cms_core_api_definitions()['block.geometry.sphere_tangent_cones']['calculation']),'Private cone contract');
echo "GEOMETRY_TANGENT_CONES=PASS\n";

$ext=$g('sampled_extrema',['values'=>['3','1','1','4','2','5','5','2']]);
block_api_check($ext['coverage']==='sampled-interior-only'&&$ext['sample_count']===8&&$ext['extrema']===[
    ['kind'=>'minimum','left_index'=>0,'first_index'=>1,'last_index'=>2,'right_index'=>3,'value'=>'1'],
    ['kind'=>'maximum','left_index'=>2,'first_index'=>3,'last_index'=>3,'right_index'=>4,'value'=>'4'],
    ['kind'=>'minimum','left_index'=>3,'first_index'=>4,'last_index'=>4,'right_index'=>5,'value'=>'2'],
    ['kind'=>'maximum','left_index'=>4,'first_index'=>5,'last_index'=>6,'right_index'=>7,'value'=>'5']
],'Interior sampled extrema and plateaus');
foreach([['1'],['1','2'],['1','2','3'],['3','3','3'],['0','-0','1']] as $values)
    block_api_check($g('sampled_extrema',['values'=>$values])['extrema']===[],'No fabricated endpoint extrema');
foreach([[],['NaN'],['1e999'],array_fill(0,513,'0')] as $values)
    block_api_reject(fn()=>$g('sampled_extrema',['values'=>$values]));
block_api_check(!isset(cms_core_api_definitions()['block.geometry.sampled_extrema']['calculation']),'Private extrema API');
echo "GEOMETRY_SAMPLED_EXTREMA=PASS\n";

// Analytic aligned finite-sphere cones. Check the original ellipsoid and
// tangent equation directly rather than invoking a second contour solver.
$coneIn=['source_center'=>['30','0','0'],'occluder_center'=>['10','0','0'],
    'source_radius'=>'3','occluder_radius'=>'1','semi_axes'=>['4','4','4'],'samples_per_cone'=>24];
$r=$g('tangent_cone_contours',$coneIn);
block_api_check($r['coverage']==='sampled-generators-only'&&$r['axis']===['-1','0','0']&&count($r['contours'])===2,'Cone axes and sampling');
foreach($r['contours'] as $i=>$cone) {
    $sin=$i===0?-0.1:0.2;$cos=sqrt(1-$sin*$sin);
    block_api_check(count($cone['rays'])===24,'Complete generator inventory');
    foreach($cone['rays'] as $j=>$ray) {
        block_api_check($ray['state']==='hit'&&$ray['branch']===($i===0?'inner-before-apex':'outer')&&
            $near($ray['azimuth_degrees'],15*$j),'First forward generator hit');
        [$x,$y,$z]=array_map('floatval',$ray['point']);$axial=10-$x;
        block_api_check($x>0&&$near(hypot(hypot($x,$y),$z),4,1e-10)&&
            $near(hypot($y,$z),abs(1+$axial*$sin)/$cos,1e-10),'Sphere and tangent equation residual');
    }
}
$anti=$g('tangent_cone_contours',array_replace($coneIn,['source_center'=>['40','0','0'],'occluder_center'=>['20','0','0']]));
foreach($anti['contours'][0]['rays'] as $ray)
    block_api_check($ray['state']==='hit'&&$ray['branch']==='inner-after-apex','Antumbral branch');
$miss=$g('tangent_cone_contours',array_replace($coneIn,['source_center'=>['30','20','0'],'occluder_center'=>['10','20','0']]));
foreach($miss['contours'] as $cone) foreach($cone['rays'] as $ray)
    block_api_check($ray['state']==='disjoint'&&$ray['point']===[]&&$ray['distance']===null,'Missed ray stays empty');
foreach([['samples_per_cone'=>11],['samples_per_cone'=>181],['source_radius'=>'1'],['semi_axes'=>['4','0','4']]] as $bad)
    block_api_reject(fn()=>$g('tangent_cone_contours',array_replace($coneIn,$bad)));
echo "GEOMETRY_TANGENT_CONTOURS=PASS\n";

// Partial cone hit with observed transitions; verify all old generator
// samples are retained and every reported angular bracket meets the budget.
$partial=array_replace($coneIn,['source_center'=>['30','4','0'],'occluder_center'=>['10','4','0']]);
$base=$g('tangent_cone_contours',$partial);
$refined=$g('tangent_cone_contours_refined',$partial+['refinement_depth'=>5]);
block_api_check($refined['coverage']==='sampled-transition-refinement-only'&&$refined['refinement_depth']===5,'Explicit refinement coverage');
$transitions=0;
foreach($refined['contours'] as $i=>$cone) {
    $rays=array_column($cone['rays'],null,'azimuth_degrees');
    block_api_check($cone['evaluations']===count($cone['rays'])&&count($rays)===$cone['evaluations']&&
        $cone['evaluations']<=1024,'Unique cyclic generator samples');
    foreach($base['contours'][$i]['rays'] as $ray)
        block_api_check($rays[$ray['azimuth_degrees']]===$ray,'Coarse generator parity');
    foreach($cone['transition_brackets'] as $bracket) {
        ++$transitions;$lo=$rays[$bracket['from_azimuth_degrees']];
        $hi=$rays[(float)$bracket['to_azimuth_degrees']===360.0?'0':$bracket['to_azimuth_degrees']];
        block_api_check((float)$bracket['to_azimuth_degrees']-(float)$bracket['from_azimuth_degrees']<=(float)$refined['transition_step_degrees']+1e-10&&
            $lo['state']===$bracket['from_state']&&$hi['state']===$bracket['to_state']&&
            $lo['branch']===$bracket['from_branch']&&$hi['branch']===$bracket['to_branch']&&
            ($lo['state']!==$hi['state']||$lo['branch']!==$hi['branch']),'Refined observed transition');
    }
}
block_api_check($transitions>0,'Nonempty partial-cone transitions');
$uniform=$g('tangent_cone_contours_refined',$coneIn+['refinement_depth'=>6]);
foreach($uniform['contours'] as $cone)
    block_api_check($cone['evaluations']===24&&$cone['transition_brackets']===[],'Uniform coarse states do not invent boundaries');
foreach([0,7] as $depth) block_api_reject(fn()=>$g('tangent_cone_contours_refined',$coneIn+['refinement_depth'=>$depth]));
echo "GEOMETRY_REFINED_TANGENT_CONTOURS=PASS\n";

$circle=static fn(string $a,string $b,string $d):array=>$g('disc_overlap',[
    'radius_a'=>$a,'radius_b'=>$b,'center_distance'=>$d]);
foreach([['1','1','0','coincident',1.0,1.0],['1','2','0','contained',1.0,0.25],
    ['2','1','1','internal-tangent',0.25,1.0],['1','1','2','external-tangent',0.0,0.0],
    ['1','1','3','disjoint',0.0,0.0]] as [$a,$b,$d,$state,$fa,$fb]) {
    $r=$circle($a,$b,$d);
    block_api_check($r['state']===$state&&$near($r['fraction_a'],$fa,1e-14)&&
        $near($r['fraction_b'],$fb,1e-14),'Disc overlap classification');
}
$analytic=2*M_PI/3-sqrt(3)/2;
$r=$circle('1','1','1');
block_api_check($r['state']==='partial-overlap'&&$near($r['overlap_area'],$analytic,1e-14),'Analytic lens');
$scaled=$circle('1e8','1e8','1e8');
block_api_check($near($scaled['fraction_a'],$r['fraction_a'],1e-14),'Scale invariance');
$sliver=$circle('1','1','1.9999999999');$area=(float)$sliver['overlap_area'];
block_api_check($area>0.0&&abs($area/((4.0/3.0)*(2.0-1.9999999999)**1.5)-1.0)<1e-5,'Small lens stability');
foreach([['1','0.001','0.9995'],['2','1','2.1'],['1','2','2.1']] as [$a,$b,$d]) {
    $x=$circle($a,$b,$d);$y=$circle($b,$a,$d);
    block_api_check($near($x['overlap_area'],$y['overlap_area'],1e-12)&&
        $near($x['fraction_a'],$y['fraction_b'],1e-12)&&$near($x['fraction_b'],$y['fraction_a'],1e-12),'Symmetric overlap');
}
foreach([['0','1','0'],['1','1','-1'],['1','1e-7','1']] as $bad)
    block_api_reject(fn()=>$circle(...$bad));
block_api_check(!isset(cms_core_api_definitions()['block.geometry.disc_overlap']['calculation']),'Private overlap API');
echo "GEOMETRY_DISC_OVERLAP=PASS\n";
