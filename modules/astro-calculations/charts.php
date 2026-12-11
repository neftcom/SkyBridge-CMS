<?php
// SPDX-License-Identifier: MIT
// Pure presentation geometry. Only trusted, verified chart data is passed
// here. Templates escape all captions and use these coordinates verbatim.
function mod_astro_calculations__wheel_point(float $longitude,float $asc,float $radius): array {
    mod_astro_calculations__geometry();
    return cms_geometry_circle_point(180.0+($longitude-$asc),$radius,210.0,210.0);
}
function mod_astro_calculations__wheel(array $chart): array {
    $asc=(float)$chart['ascendant'];$signs=[];$cusps=[];$markers=[];
    for($i=0;$i<12;++$i) {
        $a=$i*30.0;
        $signs[]=['sign'=>$i+1,'from'=>mod_astro_calculations__wheel_point($a,$asc,171),
            'to'=>mod_astro_calculations__wheel_point($a,$asc,197),'label'=>mod_astro_calculations__wheel_point($a+15,$asc,184)];
    }
    $frame=mod_astro_calculations__traditional_call('house_frame',['ascendant'=>$chart['ascendant'],
        'midheaven'=>$chart['midheaven'],'cusps'=>$chart['cusps']]);
    foreach($frame['houses'] as $row) {
        $a=(float)$row['longitude'];
        $cusps[]=$row+['from'=>mod_astro_calculations__wheel_point($a,$asc,60),
            'to'=>mod_astro_calculations__wheel_point($a,$asc,171),
            'label'=>mod_astro_calculations__wheel_point((float)$row['midpoint'],$asc,78)];
    }
    $ordered=[];
    foreach($chart['positions'] as $i=>$p) $ordered[]=['number'=>$i+1,'longitude'=>(float)$p['longitude'],
        'relative'=>mod_astro_calculations__angle((float)$p['longitude']-$asc)];
    usort($ordered,static fn($a,$b)=>($a['relative']<=>$b['relative'])?:($a['number']<=>$b['number']));
    // Numbered badges have a diameter of 18 at radius 120. Eleven degrees
    // leaves clearance while keeping an uncrowded marker on its true radius.
    $labelAngles=cms_geometry_circle_labels(array_column($ordered,'relative'),11.0);
    foreach($ordered as $i=>$r) $markers[]=['number'=>$r['number'],
        'tick_inner'=>mod_astro_calculations__wheel_point($r['longitude'],$asc,153),
        'tick_outer'=>mod_astro_calculations__wheel_point($r['longitude'],$asc,168),
        'label'=>mod_astro_calculations__wheel_point($asc+$labelAngles[$i],$asc,120)];
    return ['signs'=>$signs,'cusps'=>$cusps,'markers'=>$markers,'axes'=>$frame['axes'],'asc'=>mod_astro_calculations__wheel_point($asc,$asc,171),
        'mc'=>mod_astro_calculations__wheel_point((float)$chart['midheaven'],$asc,171)];
}
function mod_astro_calculations__north_cells(array $division): array {
    $centers=[[200,100],[100,34],[34,100],[100,200],[34,300],[100,366],[200,300],[300,366],[366,300],[300,200],[366,100],[300,34]];
    // North layout on a four-by-four lattice, in house order from the ascendant.
    $outlines=[
        [[2,0],[3,1],[2,2],[1,1]], [[0,0],[2,0],[1,1]], [[0,0],[1,1],[0,2]],
        [[0,2],[1,1],[2,2],[1,3]], [[0,2],[1,3],[0,4]], [[0,4],[1,3],[2,4]],
        [[2,2],[3,3],[2,4],[1,3]], [[2,4],[3,3],[4,4]], [[4,4],[3,3],[4,2]],
        [[3,1],[4,2],[3,3],[2,2]], [[4,0],[4,2],[3,1]], [[2,0],[4,0],[3,1]]
    ];
    $out=[];foreach($centers as $i=>[$x,$y]) {
        $sign=(($division['asc_sign']-1+$i)%12)+1;
        $out[]=['x'=>$x,'y'=>$y,'sign'=>$sign,'number'=>$i+1,'asc'=>$i===0,'bodies'=>$division['groups'][$sign],
            'polygon'=>array_map(static fn($v)=>[100*$v[0],100*$v[1]],$outlines[$i])];
    }
    return $out;
}
function mod_astro_calculations__south_cells(array $division): array {
    // Traditional south-Indian fixed sign map: Pisces, Aries, Taurus,
    // Gemini along the top row; then clockwise Cancer through Aquarius.
    $grid=[[1,0],[2,0],[3,0],[3,1],[3,2],[3,3],[2,3],[1,3],[0,3],[0,2],[0,1],[0,0]];
    $out=[];foreach($grid as $i=>[$col,$row]) {
        $sign=$i+1;
        $out[]=['x'=>$col*100+50,'y'=>$row*100+50,'sign'=>$sign,
            'number'=>(($sign-$division['asc_sign']+12)%12)+1,'asc'=>$sign===$division['asc_sign'],'bodies'=>$division['groups'][$sign],
            'polygon'=>[[$col*100,$row*100],[($col+1)*100,$row*100],
                [($col+1)*100,($row+1)*100],[$col*100,($row+1)*100]]];
    }
    return $out;
}

// Domain placement stays with the application. The common visualizer owns
// neutral object validation and SVG serialization. No account lookup or
// new operation grant: callers already hold an authorized chart snapshot.
function mod_astro_calculations__diagram_palette(array $palette): array {
    require_once dirname(__DIR__,2).'/system/core/visualizer/chart.php';
    require_once dirname(__DIR__,2).'/system/core/visualizer/svg.php';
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
function mod_astro_calculations__sign_ink(int $sign,array $palette): string {
    return $palette[['fire','earth','air','water'][($sign-1)%4]];
}
function mod_astro_calculations__diagram_line(string $id,array $a,array $b,string $color,string $width='0.8'): array {
    return cms_visualizer_chart_line($id,$a[0],$a[1],$b[0],$b[1],cms_visualizer_chart_style('none',$color,$width));
}
function mod_astro_calculations__diagram_label(string $id,array $p,string $text,string $color,int $size=12): array {
    return cms_visualizer_chart_text($id,$p[0],$p[1]+0.35*$size,$text,$color,'middle',(string)$size);
}
function mod_astro_calculations__diagram_circle(string $id,array $p,float $r,string $fill,string $stroke,string $width='1'): array {
    return ['id'=>$id,'type'=>'circle','style'=>cms_visualizer_chart_style($fill,$stroke,$width),
        'cx'=>cms_visualizer_chart_coordinate($p[0]),'cy'=>cms_visualizer_chart_coordinate($p[1]),
        'r'=>cms_visualizer_chart_coordinate($r)];
}
function mod_astro_calculations__sign_band(int $sign,float $asc,string $ink): array {
    $points=[];$start=($sign-1)*30;
    foreach([197=>range(0,30,5),171=>range(30,0,-5)] as $radius=>$offsets) {
        foreach($offsets as $offset) {
            [$x,$y]=mod_astro_calculations__wheel_point($start+$offset,$asc,$radius);
            $points[]=['x'=>cms_visualizer_chart_coordinate($x),'y'=>cms_visualizer_chart_coordinate($y)];
        }
    }
    return ['id'=>'band-'.$sign,'type'=>'polygon','style'=>cms_visualizer_chart_style($ink,'none','0','0.17'),'points'=>$points];
}
function mod_astro_calculations__wheel_scene(array $chart,array $facts,string $title,array $palette,?array $w=null): array {
    $p=mod_astro_calculations__diagram_palette($palette);$w??=mod_astro_calculations__wheel($chart);
    $bands=[];$axis=[];$aspects=[];$labels=[];$bodies=[];$center=[210,210];
    foreach([197,171,60] as $i=>$radius) $axis[]=mod_astro_calculations__diagram_circle('ring-'.$i,$center,$radius,'none',$p['foreground']);
    $longitudes=array_column($chart['positions'],'longitude','body');
    foreach($facts['aspects'] as $i=>$a) {
        if(!isset($longitudes[$a['a']],$longitudes[$a['b']])) continue;
        $color=match((int)$a['aspect']) {90,180=>$p['hard_aspect'],60,120=>$p['soft_aspect'],default=>$p['other_aspect']};
        $aspects[]=mod_astro_calculations__diagram_line('aspect-'.$i,
            mod_astro_calculations__wheel_point((float)$longitudes[$a['a']],(float)$chart['ascendant'],57),
            mod_astro_calculations__wheel_point((float)$longitudes[$a['b']],(float)$chart['ascendant'],57),$color,in_array((int)$a['aspect'],[90,180],true)?'1.8':'1');
    }
    $glyphs=['♈','♉','♊','♋','♌','♍','♎','♏','♐','♑','♒','♓'];
    foreach($w['signs'] as $s) {
        $id='sign-'.$s['sign'];
        $bands[]=mod_astro_calculations__sign_band($s['sign'],(float)$chart['ascendant'],mod_astro_calculations__sign_ink($s['sign'],$p));
        $labels[]=mod_astro_calculations__diagram_line($id.'-edge',$s['from'],$s['to'],$p['foreground']);
        $labels[]=mod_astro_calculations__diagram_label($id.'-label',$s['label'],$glyphs[$s['sign']-1],mod_astro_calculations__sign_ink($s['sign'],$p));
    }
    foreach($w['cusps'] as $s) {
        $id='house-'.$s['house'];
        $labels[]=mod_astro_calculations__diagram_line($id.'-edge',$s['from'],$s['to'],$p['foreground'],$s['kind']==='angular'?'1.5':'0.8');
        $labels[]=mod_astro_calculations__diagram_label($id.'-label',$s['label'],(string)$s['house'],$p['foreground'],10);
    }
    foreach($w['markers'] as $m) {
        $id='body-'.$m['number'];
        $bodies[]=mod_astro_calculations__diagram_line($id.'-tick',$m['tick_inner'],$m['tick_outer'],$p['marker'],'2.2');
        $bodies[]=mod_astro_calculations__diagram_line($id.'-leader',$m['tick_inner'],$m['label'],$p['marker'],'0.6');
        $bodies[]=mod_astro_calculations__diagram_circle($id.'-marker',$m['label'],9,$p['background'],$p['marker_border']);
        $bodies[]=mod_astro_calculations__diagram_label($id.'-label',$m['label'],(string)$m['number'],$p['foreground'],10);
    }
    $asc=(float)$chart['ascendant'];
    foreach($w['axes'] as $key=>$longitude) {
        $angle=(float)$longitude;
        $color=$p[in_array($key,['asc','dsc'],true)?'asc':'mc'];
        $bodies[]=mod_astro_calculations__diagram_line($key.'-axis',
            mod_astro_calculations__wheel_point($angle,$asc,148),mod_astro_calculations__wheel_point($angle,$asc,171),$color,'1.8');
        $bodies[]=mod_astro_calculations__diagram_label($key.'-label',mod_astro_calculations__wheel_point($angle,$asc,201),strtoupper($key),$p['foreground'],9);
    }
    return cms_visualizer_scene(['format'=>1,'title'=>$title,'description'=>'','width'=>420,'height'=>420,
        'layers'=>[['id'=>'diagram-background','visible'=>true,'objects'=>[
            cms_visualizer_chart_rect('background',0,0,420,420,$p['background']),...$bands]],
            ['id'=>'wheel-rings','visible'=>true,'objects'=>$axis],
            ['id'=>'wheel-aspects','visible'=>true,'objects'=>$aspects],
            ['id'=>'wheel-houses-signs','visible'=>true,'objects'=>$labels],
            ['id'=>'wheel-bodies','visible'=>true,'objects'=>$bodies]]]);
}
function mod_astro_calculations__division_scene(string $name,array $division,string $layout,string $title,array $palette): array {
    $p=mod_astro_calculations__diagram_palette($palette);
    if(!in_array($layout,['north','south'],true)) throw new InvalidArgumentException('astro_diagram_layout');
    // Keep the former four-pixel padding as an explicit display offset.
    $shift=static fn(array $a):array=>[$a[0]+4,$a[1]+4];
    $edge=static fn($id,$a,$b)=>mod_astro_calculations__diagram_line($id,$shift($a),$shift($b),$p['foreground']);
    $rect=static fn($id,$x,$y,$w,$h)=>['id'=>$id,'type'=>'rect','style'=>cms_visualizer_chart_style('none',$p['foreground']),
        'x'=>(string)($x+4),'y'=>(string)($y+4),'width'=>(string)$w,'height'=>(string)$h];
    $grid=[$rect('outer-border',0,0,400,400)];$labels=[];$tints=[];
    if($layout==='north') {
        $grid[]=$edge('diagonal-a',[0,0],[400,400]);$grid[]=$edge('diagonal-b',[400,0],[0,400]);
        $diamond=[[200,0],[400,200],[200,400],[0,200]];
        foreach($diamond as $i=>$a) $grid[]=$edge('diamond-'.$i,$a,$diamond[($i+1)%4]);
        $cells=mod_astro_calculations__north_cells($division);
    } else {
        $grid[]=$rect('inner-border',100,100,200,200);
        foreach([100,200,300] as $i) {
            $grid[]=$edge('north-'.$i,[$i,0],[$i,100]);$grid[]=$edge('south-'.$i,[$i,300],[$i,400]);
            $grid[]=$edge('west-'.$i,[0,$i],[100,$i]);$grid[]=$edge('east-'.$i,[300,$i],[400,$i]);
        }
        $cells=mod_astro_calculations__south_cells($division);
    }
    foreach($cells as $cell) {
        $id='cell-'.$cell['sign'];$x=$cell['x'];$y=$cell['y'];
        $ink=mod_astro_calculations__sign_ink($cell['sign'],$p);
        $tints[]=['id'=>$id.'-tint','type'=>'polygon','style'=>cms_visualizer_chart_style($ink,'none','0','0.12'),
            'points'=>array_map(static fn($xy)=>['x'=>(string)($xy[0]+4),'y'=>(string)($xy[1]+4)],$cell['polygon'])];
        $labels[]=mod_astro_calculations__diagram_label($id.'-sign',$shift([$x,$y+($layout==='north'?-8:-20)]),
            (string)$cell['sign'].($cell['asc']?' · ASC':''),$ink);
        foreach(array_chunk(array_column($cell['bodies'],'number'),4) as $i=>$nums)
            $labels[]=mod_astro_calculations__diagram_label($id.'-bodies-'.$i,
                $shift([$x,$y+($layout==='north'?4+$i*10:-3+$i*12)]),implode(' ',$nums),$p['foreground'],$layout==='north'?9:10);
    }
    if($layout==='south') {
        $labels[]=mod_astro_calculations__diagram_label('division-label',$shift([200,190]),$name,$p['foreground'],22);
        $labels[]=mod_astro_calculations__diagram_label('division-asc',$shift([200,215]),'ASC '.$division['asc_sign'],$p['foreground'],13);
    }
    return cms_visualizer_scene(['format'=>1,'title'=>$title,'description'=>'','width'=>408,'height'=>408,
        'layers'=>[['id'=>'diagram-background','visible'=>true,'objects'=>[
            cms_visualizer_chart_rect('background',0,0,408,408,$p['background']),...$tints]],
            ['id'=>'division-grid','visible'=>true,'objects'=>$grid],
            ['id'=>'division-labels','visible'=>true,'objects'=>$labels]]]);
}
