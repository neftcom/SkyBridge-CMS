<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/astrology-wheel.php';

function cms_visualizer_astro_sign_groups(int $asc,array $positions,string $column): array {
    $groups=array_fill(1,12,[]);
    foreach($positions as $i=>$row) {
        $sign=$row[$column];
        if(!is_int($sign)||$sign<1||$sign>12) throw new UnexpectedValueException('invalid_snapshot');
        $item=['body'=>$row['body'],'number'=>$i+1];
        if(isset($row['retrograde'])) $item['retrograde']=$row['retrograde'];
        $groups[$sign][]=$item;
    }
    return ['asc_sign'=>$asc,'groups'=>$groups];
}

function cms_visualizer_astro_north_cells(array $division): array {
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
function cms_visualizer_astro_south_cells(array $division): array {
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

function cms_visualizer_astro_division_scene(string $name,array $division,string $layout,string $title,array $palette): array {
    $p=cms_visualizer_astro_diagram_palette($palette);
    if(!in_array($layout,['north','south'],true)) throw new InvalidArgumentException('astro_diagram_layout');
    // Keep the former four-pixel padding as an explicit display offset.
    $shift=static fn(array $a):array=>[$a[0]+4,$a[1]+4];
    $edge=static fn($id,$a,$b)=>cms_visualizer_astro_diagram_line($id,$shift($a),$shift($b),$p['foreground']);
    $rect=static fn($id,$x,$y,$w,$h)=>['id'=>$id,'type'=>'rect','style'=>cms_visualizer_chart_style('none',$p['foreground']),
        'x'=>(string)($x+4),'y'=>(string)($y+4),'width'=>(string)$w,'height'=>(string)$h];
    $grid=[$rect('outer-border',0,0,400,400)];$labels=[];$tints=[];
    if($layout==='north') {
        $grid[]=$edge('diagonal-a',[0,0],[400,400]);$grid[]=$edge('diagonal-b',[400,0],[0,400]);
        $diamond=[[200,0],[400,200],[200,400],[0,200]];
        foreach($diamond as $i=>$a) $grid[]=$edge('diamond-'.$i,$a,$diamond[($i+1)%4]);
        $cells=cms_visualizer_astro_north_cells($division);
    } else {
        $grid[]=$rect('inner-border',100,100,200,200);
        foreach([100,200,300] as $i) {
            $grid[]=$edge('north-'.$i,[$i,0],[$i,100]);$grid[]=$edge('south-'.$i,[$i,300],[$i,400]);
            $grid[]=$edge('west-'.$i,[0,$i],[100,$i]);$grid[]=$edge('east-'.$i,[300,$i],[400,$i]);
        }
        $cells=cms_visualizer_astro_south_cells($division);
    }
    foreach($cells as $cell) {
        $id='cell-'.$cell['sign'];$x=$cell['x'];$y=$cell['y'];
        $ink=cms_visualizer_astro_sign_ink($cell['sign'],$p);
        $tints[]=['id'=>$id.'-tint','type'=>'polygon','style'=>cms_visualizer_chart_style($ink,'none','0','0.12'),
            'points'=>array_map(static fn($xy)=>['x'=>(string)($xy[0]+4),'y'=>(string)($xy[1]+4)],$cell['polygon'])];
        $labels[]=cms_visualizer_astro_diagram_label($id.'-sign',$shift([$x,$y+($layout==='north'?-8:-20)]),
            (string)$cell['sign'].($cell['asc']?' · ASC':''),$ink);
        foreach(array_chunk(array_column($cell['bodies'],'number'),4) as $i=>$nums)
            $labels[]=cms_visualizer_astro_diagram_label($id.'-bodies-'.$i,
                $shift([$x,$y+($layout==='north'?4+$i*10:-3+$i*12)]),implode(' ',$nums),$p['foreground'],$layout==='north'?9:10);
    }
    if($layout==='south') {
        $labels[]=cms_visualizer_astro_diagram_label('division-label',$shift([200,190]),$name,$p['foreground'],22);
        $labels[]=cms_visualizer_astro_diagram_label('division-asc',$shift([200,215]),'ASC '.$division['asc_sign'],$p['foreground'],13);
    }
    return cms_visualizer_scene(['format'=>1,'title'=>$title,'description'=>'','width'=>408,'height'=>408,
        'layers'=>[['id'=>'diagram-background','visible'=>true,'objects'=>[
            cms_visualizer_chart_rect('background',0,0,408,408,$p['background']),...$tints]],
            ['id'=>'division-grid','visible'=>true,'objects'=>$grid],
            ['id'=>'division-labels','visible'=>true,'objects'=>$labels]]]);
}

function cms_visualizer_astro_varga(array $frame,int $division): array {
    $maps=array_column($frame['maps'],'signs','body');
    $sign=static function(string $body)use($maps,$division):int {
        return array_column($maps[$body],'sign','division')[$division]??throw new InvalidArgumentException('invalid_division');
    };
    $positions=[];
    foreach($frame['positions'] as $p) $positions[]=['body'=>$p['body'],'sign'=>$sign($p['body'])];
    return cms_visualizer_astro_sign_groups($sign('ascendant'),$positions,'sign');
}
