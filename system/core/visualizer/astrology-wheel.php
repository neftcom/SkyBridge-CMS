<?php
// SPDX-License-Identifier: MIT
// Project an already calculated house frame and planet longitudes into a visualizer scene.
require_once dirname(__DIR__).'/service-blocks.php';
function cms_visualizer_astro_wheel_point(float $longitude,float $asc,float $radius): array {
    return cms_geometry_circle_point(180.0+($longitude-$asc),$radius,210.0,210.0);
}
function cms_visualizer_astro_wheel(array $chart,array $frame): array {
    cms_core_service_block_load('geometry');
    $asc=(float)$chart['ascendant'];$signs=[];$cusps=[];$markers=[];
    for($i=0;$i<12;++$i) {
        $a=$i*30.0;
        $signs[]=['sign'=>$i+1,'from'=>cms_visualizer_astro_wheel_point($a,$asc,171),
            'to'=>cms_visualizer_astro_wheel_point($a,$asc,197),'label'=>cms_visualizer_astro_wheel_point($a+15,$asc,184)];
    }
    foreach($frame['houses'] as $row) {
        $a=(float)$row['longitude'];
        $cusps[]=$row+['from'=>cms_visualizer_astro_wheel_point($a,$asc,60),
            'to'=>cms_visualizer_astro_wheel_point($a,$asc,171),
            'label'=>cms_visualizer_astro_wheel_point((float)$row['midpoint'],$asc,78)];
    }
    $ordered=[];
    foreach($chart['positions'] as $i=>$p) $ordered[]=['number'=>$i+1,'longitude'=>(float)$p['longitude'],
        'relative'=>cms_geometry_angle((float)$p['longitude']-$asc)];
    usort($ordered,static fn($a,$b)=>($a['relative']<=>$b['relative'])?:($a['number']<=>$b['number']));
    // Numbered badges have a diameter of 18 at radius 120. Eleven degrees
    // leaves clearance while keeping an uncrowded marker on its true radius.
    $labelAngles=cms_geometry_circle_labels(array_column($ordered,'relative'),11.0);
    foreach($ordered as $i=>$r) $markers[]=['number'=>$r['number'],
        'tick_inner'=>cms_visualizer_astro_wheel_point($r['longitude'],$asc,153),
        'tick_outer'=>cms_visualizer_astro_wheel_point($r['longitude'],$asc,168),
        'label'=>cms_visualizer_astro_wheel_point($asc+$labelAngles[$i],$asc,120)];
    return ['signs'=>$signs,'cusps'=>$cusps,'markers'=>$markers,'axes'=>$frame['axes'],'asc'=>cms_visualizer_astro_wheel_point($asc,$asc,171),
        'mc'=>cms_visualizer_astro_wheel_point((float)$chart['midheaven'],$asc,171)];
}
function cms_visualizer_astro_diagram_palette(array $palette): array {
    require_once __DIR__.'/chart.php';
    require_once __DIR__.'/svg.php';
    $keys=['background','foreground','hard_aspect','soft_aspect','other_aspect','marker','marker_border','asc','mc'];
    $elements=['fire','earth','air','water'];
    if(count($palette)===count($keys)) {
        cms_visualizer_keys($palette,$keys);
        foreach($elements as $element) $palette[$element]=$palette['foreground'];
    }
    cms_visualizer_keys($palette,array_merge($keys,$elements));
    foreach($palette as &$color) {
        $color=cms_visualizer_color($color);
        if($color==='none') throw new InvalidArgumentException('astro_diagram_palette');
    }
    unset($color);return $palette;
}
function cms_visualizer_astro_sign_glyph(int $sign): string {
    return ['♈','♉','♊','♋','♌','♍','♎','♏','♐','♑','♒','♓'][$sign-1]??throw new InvalidArgumentException('Invalid zodiac sign.');
}
function cms_visualizer_astro_aspect_ink(int $aspect,array $palette): string {
    return match($aspect) {90,180=>$palette['hard_aspect'],60,120=>$palette['soft_aspect'],default=>$palette['other_aspect']};
}
function cms_visualizer_astro_sign_ink(int $sign,array $palette): string {
    return $palette[['fire','earth','air','water'][($sign-1)%4]];
}
function cms_visualizer_astro_diagram_line(string $id,array $a,array $b,string $color,string $width='0.8'): array {
    return cms_visualizer_chart_line($id,$a[0],$a[1],$b[0],$b[1],cms_visualizer_chart_style('none',$color,$width));
}
function cms_visualizer_astro_diagram_label(string $id,array $p,string $text,string $color,int $size=12): array {
    return cms_visualizer_chart_text($id,$p[0],$p[1]+0.35*$size,$text,$color,'middle',(string)$size);
}
function cms_visualizer_astro_diagram_circle(string $id,array $p,float $r,string $fill,string $stroke,string $width='1'): array {
    return ['id'=>$id,'type'=>'circle','style'=>cms_visualizer_chart_style($fill,$stroke,$width),
        'cx'=>cms_visualizer_chart_coordinate($p[0]),'cy'=>cms_visualizer_chart_coordinate($p[1]),
        'r'=>cms_visualizer_chart_coordinate($r)];
}
function cms_visualizer_astro_sign_band(int $sign,float $asc,string $ink): array {
    $points=[];$start=($sign-1)*30;
    foreach([197=>range(0,30,5),171=>range(30,0,-5)] as $radius=>$offsets) {
        foreach($offsets as $offset) {
            [$x,$y]=cms_visualizer_astro_wheel_point($start+$offset,$asc,$radius);
            $points[]=['x'=>cms_visualizer_chart_coordinate($x),'y'=>cms_visualizer_chart_coordinate($y)];
        }
    }
    return ['id'=>'band-'.$sign,'type'=>'polygon','style'=>cms_visualizer_chart_style($ink,'none','0','0.17'),'points'=>$points];
}
function cms_visualizer_astro_wheel_scene(array $chart,array $aspectedPairs,string $title,array $palette,array $w): array {
    $p=cms_visualizer_astro_diagram_palette($palette);
    $bands=[];$rings=[];$aspects=[];$signs=[];$houses=[];$bodies=[];$axes=[];$center=[210,210];
    foreach([197,171,60] as $i=>$radius) $rings[]=cms_visualizer_astro_diagram_circle('ring-'.$i,$center,$radius,'none',$p['foreground']);
    $longitudes=array_column($chart['positions'],'longitude','body');
    foreach($aspectedPairs as $i=>$a) {
        if(!isset($longitudes[$a['a']],$longitudes[$a['b']])) continue;
        $color=cms_visualizer_astro_aspect_ink((int)$a['aspect'],$p);
        $aspects[]=cms_visualizer_astro_diagram_line('aspect-'.$i,
            cms_visualizer_astro_wheel_point((float)$longitudes[$a['a']],(float)$chart['ascendant'],57),
            cms_visualizer_astro_wheel_point((float)$longitudes[$a['b']],(float)$chart['ascendant'],57),$color,in_array((int)$a['aspect'],[90,180],true)?'1.8':'1');
    }
    foreach($w['signs'] as $s) {
        $id='sign-'.$s['sign'];
        $bands[]=cms_visualizer_astro_sign_band($s['sign'],(float)$chart['ascendant'],cms_visualizer_astro_sign_ink($s['sign'],$p));
        $signs[]=cms_visualizer_astro_diagram_line($id.'-edge',$s['from'],$s['to'],$p['foreground']);
        $signs[]=cms_visualizer_astro_diagram_label($id.'-label',$s['label'],cms_visualizer_astro_sign_glyph($s['sign']),cms_visualizer_astro_sign_ink($s['sign'],$p));
    }
    foreach($w['cusps'] as $s) {
        $id='house-'.$s['house'];
        $houses[]=cms_visualizer_astro_diagram_line($id.'-edge',$s['from'],$s['to'],$p['foreground'],$s['kind']==='angular'?'1.5':'0.8');
        $houses[]=cms_visualizer_astro_diagram_label($id.'-label',$s['label'],(string)$s['house'],$p['foreground'],10);
    }
    foreach($w['markers'] as $m) {
        $id='body-'.$m['number'];
        $bodies[]=cms_visualizer_astro_diagram_line($id.'-tick',$m['tick_inner'],$m['tick_outer'],$p['marker'],'2.2');
        $bodies[]=cms_visualizer_astro_diagram_line($id.'-leader',$m['tick_inner'],$m['label'],$p['marker'],'0.6');
        $bodies[]=cms_visualizer_astro_diagram_circle($id.'-marker',$m['label'],9,$p['background'],$p['marker_border']);
        $bodies[]=cms_visualizer_astro_diagram_label($id.'-label',$m['label'],(string)$m['number'],$p['foreground'],10);
    }
    $asc=(float)$chart['ascendant'];
    foreach($w['axes'] as $key=>$longitude) {
        $angle=(float)$longitude;
        $color=$p[in_array($key,['asc','dsc'],true)?'asc':'mc'];
        $axes[]=cms_visualizer_astro_diagram_line($key.'-axis',
            cms_visualizer_astro_wheel_point($angle,$asc,148),cms_visualizer_astro_wheel_point($angle,$asc,171),$color,'1.8');
        $axes[]=cms_visualizer_astro_diagram_label($key.'-label',cms_visualizer_astro_wheel_point($angle,$asc,201),strtoupper($key),$p['foreground'],9);
    }
    return cms_visualizer_scene(['format'=>1,'title'=>$title,'description'=>'','width'=>420,'height'=>420,
        'layers'=>[['id'=>'diagram-background','visible'=>true,'objects'=>[
            cms_visualizer_chart_rect('background',0,0,420,420,$p['background'])]],
            ['id'=>'wheel-sign-bands','visible'=>true,'objects'=>$bands],
            ['id'=>'wheel-rings','visible'=>true,'objects'=>$rings],
            ['id'=>'wheel-aspects','visible'=>true,'objects'=>$aspects],
            ['id'=>'wheel-signs','visible'=>true,'objects'=>$signs],
            ['id'=>'wheel-houses','visible'=>true,'objects'=>$houses],
            ['id'=>'wheel-bodies','visible'=>true,'objects'=>$bodies],
            ['id'=>'wheel-axes','visible'=>true,'objects'=>$axes]]]);
}

// Place the second body and the nearest exact ray on the same wheel radius.
// The first body's longitude is fixed in this construction.
function cms_visualizer_astro_orb_marks(string $id,float $first,float $second,int $angle,float $asc,array $p): array {
    $forward=cms_geometry_signed_angle($first+$angle-$second);
    $reverse=cms_geometry_signed_angle($first-$angle-$second);
    $arc=abs($forward)<=abs($reverse)?$forward:$reverse;
    $steps=max(1,(int)ceil(abs($arc)/2.0));
    $points=[];
    for($i=0;$i<=$steps;++$i) {
        [$x,$y]=cms_visualizer_astro_wheel_point($second+$arc*$i/$steps,$asc,139);
        $points[]=['x'=>cms_visualizer_chart_coordinate($x),'y'=>cms_visualizer_chart_coordinate($y)];
    }
    $origin=cms_visualizer_astro_wheel_point($second,$asc,139);
    [$x,$y]=cms_visualizer_astro_wheel_point($second+$arc,$asc,139);
    $diamond=[];
    foreach([[0,-5],[5,0],[0,5],[-5,0]] as [$dx,$dy]) {
        $diamond[]=['x'=>cms_visualizer_chart_coordinate($x+$dx),'y'=>cms_visualizer_chart_coordinate($y+$dy)];
    }
    $color=cms_visualizer_astro_aspect_ink($angle,$p);
    return [
        ['id'=>$id.'-arc','type'=>'polyline','points'=>$points,'style'=>cms_visualizer_chart_style('none',$color,'3')],
        ['id'=>$id.'-target','type'=>'polygon','points'=>$diamond,'style'=>cms_visualizer_chart_style('none',$p['foreground'],'1.5')],
        cms_visualizer_astro_diagram_circle($id.'-actual',$origin,2.4,$color,$p['foreground'],'0.7')
    ];
}

function cms_visualizer_astro_wheel_inspect_svg(array $scene,array $chart,array $pairs,array $palette): array {
    $longitudes=array_column($chart['positions'],'longitude','body');
    $p=cms_visualizer_astro_diagram_palette($palette);
    $objects=[];
    foreach($pairs as $i=>$pair) {
        if(!isset($longitudes[$pair['a']],$longitudes[$pair['b']])) continue;
        array_push($objects,...cms_visualizer_astro_orb_marks('aspect-'.$i,(float)$longitudes[$pair['a']],
            (float)$longitudes[$pair['b']],(int)$pair['aspect'],(float)$chart['ascendant'],$p));
    }
    $scene['layers'][]=['id'=>'wheel-orbs','visible'=>false,'objects'=>$objects];
    return cms_visualizer_svg_render($scene,null,true);
}
