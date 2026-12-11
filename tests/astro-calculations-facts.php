<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/modules/astro-calculations/facts.php';
require dirname(__DIR__).'/modules/astro-calculations/charts.php';
// Reuse the production-independent synthetic domain fixture, not real birth data.
require __DIR__.'/astro-calculations-model.php';
$f=mod_astro_calculations__facts($a);$g=mod_astro_calculations__facts($b);
astro_check($f['divisions']['D1']['asc_sign']===2&&$f['divisions']['D9']['asc_sign']===1,'D1 and D9 ascendant');
astro_check($g['divisions']['D9']===null&&$g['vimshottari']===null,'Tropical does not inherit sidereal divisions or dashas');
$operations=require dirname(__DIR__).'/system/core/service-blocks/astrology/api.php';
foreach([
    'varga_table'=>[['longitudes'=>['30.0000000000']],['divisions','rows']],
    'domicile_positions'=>[['longitudes'=>['30.0000000000']],['rows']],
    'aspect_directions'=>[['profile'=>'major'],['targets']]
] as $operation=>[$operationInput,$keys]) {
    $result=$operations[$operation]($operationInput);
    astro_check(array_keys($result)===$keys&&$result===mod_astro_calculations__traditional_call($operation,$operationInput),
        'Native and dispatched responses match the declared contract for '.$operation);
}
foreach([['0',1,1,1],['6',1,2,1],['12',2,3,1],['359.9999999999',30,60,27],['360',1,1,1]] as [$angle,$tithi,$half,$mansion]) {
    $indices=mod_astro_calculations__traditional_call('panchang_indices',array_fill_keys(['elongation','nakshatra','yoga'],$angle));
    astro_check(array_values($indices)===[$tithi,$half,$mansion,$mansion],'Panchang boundary at '.$angle);
}
foreach($f['divisions'] as $d) {
    $n=mod_astro_calculations__north_cells($d);$s=mod_astro_calculations__south_cells($d);
    astro_check(count($n)===12&&count($s)===12&&$n[0]['asc']&&$s[0]['x']===150&&$s[0]['y']===50,'Chart topology');
    foreach([$n,$s] as $cells) astro_check(array_sum(array_map(static fn($c)=>count($c['bodies']),$cells))===12,'No omitted bodies');
}
$wheel=mod_astro_calculations__wheel($a);
astro_check(count($wheel['markers'])===12&&count($wheel['cusps'])===12&&$wheel['asc']===[39.0,210.0],'Wheel orientation and coverage');
$starts=[350,20,45,75,105,135,170,200,225,255,285,315];
$cusps=[];
foreach ($starts as $i=>$start) {
    $cusps[]=['house'=>$i+1, 'longitude'=>number_format($start,10,'.','')];
}
$frameInput=['ascendant'=>'5.0000000000','midheaven'=>'270.0000000000','cusps'=>$cusps];
$frame=mod_astro_calculations__traditional_call('house_frame',$frameInput);
$widths=array_map('floatval',array_column($frame['houses'],'width'));
astro_check($widths===[30.,25.,30.,30.,30.,35.,30.,25.,30.,30.,30.,35.]&&array_sum($widths)===360.,
    'Unequal sectors cover the circle exactly once');
astro_check((float)$frame['houses'][0]['midpoint']===5.&&array_column($frame['houses'],'longitude')===array_column($cusps,'longitude'),
    'House I midpoint wraps through Aries and each cusp keeps its exact supplied position');
astro_check(array_map('floatval',$frame['axes'])===['asc'=>5.,'dsc'=>185.,'mc'=>270.,'ic'=>90.],
    'Meridian and horizon axes are independent of cusp I and cusp X');
astro_check(array_column($frame['houses'],'kind')===array_merge(...array_fill(0,4,['angular','succedent','cadent'])),
    'All four quadrants use canonical house classes');
$unequalWheel=mod_astro_calculations__wheel(array_replace($a,$frameInput));
astro_check($unequalWheel['axes']===$frame['axes']&&$unequalWheel['cusps'][0]['label']===mod_astro_calculations__wheel_point(5,5,78)
    &&array_column($unequalWheel['cusps'],'width')===array_column($frame['houses'],'width'),'Wheel uses shared house table geometry');
foreach (['duplicate'=>'350.0000000000','unordered'=>'46.0000000000','too narrow'=>'350.0000000001'] as $longitude) {
    $invalid=$frameInput;
    $invalid['cusps'][1]['longitude']=$longitude;
    astro_reject(fn()=>mod_astro_calculations__traditional_call('house_frame',$invalid),'geometry_partition');
}
$invalid=$frameInput;
$invalid['cusps'][0]['house']=2;
astro_reject(fn()=>mod_astro_calculations__traditional_call('house_frame',$invalid),'astrology_house_order');
echo "ASTRO_SHARED_HOUSE_FRAME=PASS\n";
astro_check(mod_astro_calculations__wheel_point(90,0,171)===[210.0,381.0]&&
    mod_astro_calculations__wheel_point(270,0,171)===[210.0,39.0],'IC below and MC above an Aries ascendant');
astro_check(cms_geometry_circle_labels([10,60,182],11)===[10.0,60.0,182.0],'Sparse labels stay on their own radii');
astro_check(cms_geometry_circle_labels([1,50,359],10)===[5.0,50.0,355.0],'Joined markers straddle zero symmetrically');
$cluster=cms_geometry_circle_labels(array_fill(0,12,30.0),11);
foreach($cluster as $i=>$angle) astro_check(cms_geometry_angle($cluster[($i+1)%12]-$angle)>=11-1e-8,'Dense group includes the wrap gap');
$palette=['background'=>'#ffffff','foreground'=>'#263531','hard_aspect'=>'#a64c38','soft_aspect'=>'#36788a',
    'other_aspect'=>'#777777','marker'=>'#b78a45','marker_border'=>'#685021','asc'=>'#527a66','mc'=>'#aa783e'];
$scene=mod_astro_calculations__wheel_scene($a,$f,'Wheel <fixture>',$palette);
$svg=cms_visualizer_svg($scene);$layers=array_column($scene['layers'],'objects','id');
$bodyObjects=array_column($layers['wheel-bodies'],null,'id');$axes=array_column($layers['wheel-axes'],null,'id');
astro_check(count($layers['wheel-rings'])===3&&count($layers['wheel-aspects'])===count($f['aspects'])&&
    count(array_filter($bodyObjects,static fn($o)=>$o['type']==='circle'))===12&&
    $axes['asc-axis']['x2']==='39'&&$axes['asc-axis']['y2']==='210'&&
    $axes['dsc-axis']['x2']==='381'&&$axes['dsc-axis']['y2']==='210'&&
    str_contains($svg['svg'],'Wheel &lt;fixture&gt;'),'Shared wheel renderer and exact aspect/axis geometry');
$style=json_decode(file_get_contents(dirname(__DIR__).'/templates/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$atlas=$style['diagram']+array_map(static fn($v)=>$v['paper'],$style['elements']);
$styled=mod_astro_calculations__wheel_scene($a,$f,'Atlas',$atlas);
foreach([[359,1,0,359],[1,359,0,1],[310,8,60,10],[50,348,60,350],
         [30,212,180,210],[0,180,180,180],[0,269,90,270],[0,121,120,120]] as [$left,$right,$angle,$exact]) {
    foreach([0,179,357] as $asc) {
        [$arc,$target,$actual]=cms_visualizer_astro_orb_marks('test',$left,$right,$angle,$asc,$atlas);
        $expected=cms_visualizer_astro_wheel_point($exact,$asc,139);
        $observed=cms_visualizer_astro_wheel_point($right,$asc,139);
        $last=$arc['points'][array_key_last($arc['points'])];
        astro_check([(float)$last['x'],(float)$last['y']]===$expected&&
            [(float)$actual['cx'],(float)$actual['cy']]===$observed&&
            abs((float)$target['points'][0]['x']-$expected[0])<1e-6&&
            abs((float)$target['points'][0]['y']+5-$expected[1])<1e-6,'Arc endpoints and diamond in wheel coordinates');
    }
}
echo "ASTRO_ORB_GEOMETRY=PASS direct, reverse, zero crossing, conjunction and opposition at three rotations\n";
$bands=array_column($styled['layers'],'objects','id')['wheel-sign-bands'];
astro_check(count($bands)===12&&count(array_unique(array_map(static fn($b)=>$b['style']['fill'],$bands)))===4
    &&$bands[0]['style']['fill']===$bands[4]['style']['fill'],'Twelve sign bands share four element inks');
foreach(['north','south'] as $layout) {
    $scene=mod_astro_calculations__division_scene('D1',$f['divisions']['D1'],$layout,'Division '.$layout,$atlas);
    $tints=array_slice($scene['layers'][0]['objects'],1);$area=0;
    foreach($tints as $tint) {
        $points=$tint['points'];$twiceArea=0;
        foreach($points as $i=>$v) {
            $next=$points[($i+1)%count($points)];
            $twiceArea+=$v['x']*$next['y']-$v['y']*$next['x'];
        }
        $area+=abs($twiceArea)/2;
    }
    astro_check(count($tints)===12&&count(array_unique(array_column(array_column($tints,'style'),'fill')))===4
        &&$area==($layout==='north'?160000:120000),'Divisional sign tints cover the correct cells');
    $labels=$scene['layers'][2]['objects'];$signLabels=array_filter($labels,static fn($o)=>str_ends_with($o['id'],'-sign'));
    $bodyLabels=array_filter($labels,static fn($o)=>str_contains($o['id'],'-bodies-'));
    astro_check(count($signLabels)===12&&array_sum(array_map(static fn($o)=>count(explode(' ',$o['text'])),$bodyLabels))===12&&
        str_contains(cms_visualizer_svg($scene)['svg'],'Division '.$layout),'Shared divisional renderer '.$layout);
}
astro_check(!str_contains(file_get_contents(dirname(__DIR__).'/templates/base-minimal/modules/astro-calculations/visualizations.php'),'<svg '),
    'No independent SVG renderer in the chart template');
echo "ASTRO_COMMON_CHART_RENDERER=PASS\n";
$aspect=mod_astro_calculations__aspects([['body'=>'sun','longitude'=>'359','speed'=>'1'],['body'=>'moon','longitude'=>'2','speed'=>'0']]);
astro_check(count($aspect)===1&&$aspect[0]['aspect']===0&&$aspect[0]['orb']==='3.000000'&&$aspect[0]['phase']==='applying','Wrapped conjunction applying');
$aspect=mod_astro_calculations__aspects([['body'=>'sun','longitude'=>'0','speed'=>'1'],['body'=>'moon','longitude'=>'179','speed'=>'2']]);
astro_check($aspect[0]['aspect']===180&&$aspect[0]['phase']==='applying','Applying opposition');
$d=$f['vimshottari'];astro_check($d['year_seconds']===31557600&&count($d['periods'])===9&&$d['periods'][0]['start_utc']===$a['input']['utc'],'Dasha start and convention');
foreach($d['periods'] as $i=>$period) {
    $sub=$period['subperiods'];astro_check($sub[0]['start_utc']===$period['start_utc']&&end($sub)['end_utc']===$period['end_utc'],'Subperiod coverage');
    foreach($sub as $j=>$r) if($j) astro_check($sub[$j-1]['end_utc']===$r['start_utc'],'Subperiod continuity');
    if($i) astro_check($d['periods'][$i-1]['end_utc']===$period['start_utc'],'Major continuity');
}
$bad=$a;$bad['positions'][0]['longitude']='0.0000000000';
astro_reject(fn()=>mod_astro_calculations__facts($bad),'invalid_snapshot');
echo "ASTRO_FACTS_AND_CHART_GEOMETRY=PASS\n";

$western=mod_astro_calculations__chart(array_replace($input,['profile'=>'western-natal']),$provider);
$wf=mod_astro_calculations__facts($western);
astro_check($western['profile']['houses']==='placidus'&&$western['profile']['zodiac']==='tropical','Western natal profile');
astro_check($wf['western_natal']['body_count']===10&&array_sum($wf['western_natal']['elements'])===10&&array_sum($wf['western_natal']['modalities'])===10,'Western counts');
astro_check($wf['traditional']['horary']===null&&$wf['strength']===null&&$wf['ashtakavarga']===null&&$f['western_natal']===null&&$g['western_natal']===null,'Natal and horary separation');
astro_check(astro_test_aspect_pair(350,20,null,'minor',30)['aspect']===30,'Minor wrapped aspect');
astro_check(astro_test_aspect_pair(0,33,null,'minor',30)===null,'Minor aspect outside orb');
foreach($wf['western_natal']['angle_aspects'] as $row) astro_check($row['phase']==='static','No invented angle speed');
require_once dirname(__DIR__).'/modules/astro-calculations/comparison.php';
$western2=mod_astro_calculations__chart(array_replace($input,['profile'=>'western-natal','offset'=>'+01:00']),$provider);
astro_check(mod_astro_calculations__compare($western,$western2,'synastry')['ashtakuta']===null,'Western synastry without Kuta');
astro_reject(fn()=>mod_astro_calculations__compare($western,$a,'synastry'),'comparison_incompatible');
echo "ASTRO_WESTERN_NATAL=PASS\n";

    
// Synthetic exact figures, independent of the ephemeris and personal data.
$figure=static function(array $longitudes,int $shift=0,bool $reverse=false):array {
    $names=['sun','moon','mars','mercury','jupiter','venus'];$bodies=[];
    foreach($longitudes as $i=>$lon) $bodies[]=['body'=>$names[$i],'longitude'=>(string)mod_astro_calculations__angle($lon+$shift),'speed'=>'0'];
    if($reverse) $bodies=array_reverse($bodies);
    $major=mod_astro_calculations__aspects($bodies);$minor=[];
    foreach($bodies as $i=>$a) for($j=$i+1;$j<count($bodies);++$j) {
        $b=$bodies[$j];$e=astro_test_aspect_pair((float)$a['longitude'],(float)$b['longitude'],0.0,'minor',150);
        if($e!==null) $minor[]=['a'=>$a['body'],'b'=>$b['body']]+$e;
    }
    return cms_astrology_aspect_patterns($bodies,array_merge($major,$minor));
};
foreach(['grand-trine'=>[0,120,240],'t-square'=>[0,180,90],'yod'=>[0,60,210],
    'minor-trine'=>[0,60,120],'grand-cross'=>[0,90,180,270],
    'mystic-rectangle'=>[0,60,180,240],'kite'=>[0,120,240,180],
    'grand-sextile'=>[0,60,120,180,240,300]] as $id=>$degrees) {
    $actual=$figure($degrees);$hits=array_values(array_filter($actual,static fn($r)=>$r['id']===$id));
    astro_check(count($hits)===1,'Exact figure '.$id);
    $n=count($degrees);astro_check(count($hits[0]['edges'])===$n*($n-1)/2&&$hits[0]['max_orb']==='0.000000','Complete exact figure '.$id);
    foreach([1,179,359] as $rotation)
        astro_check($figure($degrees,$rotation,true)===$actual,'Rotation and order '.$id);
}
astro_check($figure([0,60,214])===[],'Yod outside allowed orb');
$ts=$figure([0,180,90]);astro_check($ts[0]['focal']==='mars','T-square focal vertex');
$yod=$figure([0,60,210]);astro_check($yod[0]['focal']==='mars','Yod focal vertex');
astro_check(array_column($figure([0,120,246]),'id')===['grand-trine'],'Inclusive trine orb boundary');
astro_check($figure([0,120,246.001])===[],'Outside trine orb boundary');
astro_check(isset($wf['western_natal']['patterns'])&&$f['western_natal']===null,'Western profile isolation');
echo "ASTRO_ASPECT_PATTERNS=PASS\n";

// Render the real shared template in its feature scope, without a controller's
// local $h/$t aliases. No ephemeris, database or personal inputs are required.
require_once dirname(__DIR__).'/system/core/locale.php';
$renderHorary=static function(array $chart): string {
    $block=['view'=>'ext-astro-calculations','data'=>['form'=>['allowed'=>true],
        'selected'=>['chart'=>$chart],'facts'=>mod_astro_calculations__facts($chart)]];
    ob_start();try {require dirname(__DIR__).'/templates/base-minimal/modules/astro-calculations/visualizations.php';
        return ob_get_contents();} finally {ob_end_clean();}
};
$_GET['lang']='en';
set_error_handler(static function(int $level,string $message): never {throw new ErrorException($message,0,$level);});
try {
    $prashna=mod_astro_calculations__chart(array_replace($input,['profile'=>'prashna']),$provider);
    foreach([$b,$prashna] as $chart) {
        $html=$renderHorary($chart);$last=-1;
        astro_check(str_contains($html,'data-astro-wheel')&&str_contains($html,'data-wheel-key="aspect-0"'),'Archive uses shared wheel selection');
        foreach(['context','chart','asc-moon','house-rulers','dignities','aspects','supplemental-aspects'] as $stage) {
            $next=strpos($html,'data-astro-stage="'.$stage.'"');
            astro_check($next!==false&&$next>$last,'Ordered horary section '.$stage);$last=$next;
        }
        astro_check(str_contains($html,$chart['input']['utc'])&&str_contains($html,$chart['input']['latitude'])&&
            str_contains($html,$chart['engine']['provider']),'Exact input and engine provenance rendered');
        astro_check(str_contains($html,'data-astro-stage="receptions"')===($chart['profile']['id']==='western-horary'),'School-specific reception');
    }
    astro_check(!str_contains($renderHorary($a),'data-astro-stage="asc-moon"'),'Natal report does not become horary');
} finally {restore_error_handler();unset($_GET['lang']);}
echo "ASTRO_HORARY_REPORT=PASS\n";
