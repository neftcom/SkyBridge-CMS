<?php
// SPDX-License-Identifier: MIT
// Display-only axes and chart layouts; subject math stays with its owner.
require_once __DIR__.'/dataset.php';

function cms_visualizer_chart_bounds($bounds): array {
    if(!is_array($bounds)) throw new InvalidArgumentException('visualizer_chart_bounds');
    cms_visualizer_keys($bounds,['min','max']);
    $a=(float)cms_visualizer_dataset_number($bounds['min']);
    $b=(float)cms_visualizer_dataset_number($bounds['max']);
    if(!($a<$b)||!is_finite($b-$a)) throw new InvalidArgumentException('visualizer_chart_bounds');
    return [$a,$b];
}
function cms_visualizer_chart_value(?string $v,array $bounds): ?float {
    if($v===null) return null;
    $n=(float)cms_visualizer_dataset_number($v);
    if($n<$bounds[0]||$n>$bounds[1]) throw new InvalidArgumentException('visualizer_chart_out_of_bounds');
    return $n;
}
function cms_visualizer_chart_coordinate(float $n): string {
    return cms_visualizer_number(number_format($n,6,'.',''));
}
function cms_visualizer_chart_project(float $n,array $bounds,float $from,float $to): float {
    return $from+($n-$bounds[0])/($bounds[1]-$bounds[0])*($to-$from);
}
function cms_visualizer_chart_style(string $fill,string $stroke,string $width='1',string $opacity='1'): array {
    return ['fill'=>$fill,'stroke'=>$stroke,'stroke_width'=>$width,'opacity'=>$opacity];
}
function cms_visualizer_chart_line(string $id,float $x,float $y,float $x2,float $y2,array $style): array {
    $c='cms_visualizer_chart_coordinate';
    return ['id'=>$id,'type'=>'line','style'=>$style,'x1'=>$c($x),'y1'=>$c($y),'x2'=>$c($x2),'y2'=>$c($y2)];
}
function cms_visualizer_chart_text(string $id,float $x,float $y,string $text,string $color,string $anchor='middle',string $font='11'): array {
    return ['id'=>$id,'type'=>'text','style'=>cms_visualizer_chart_style($color,'none'),
        'x'=>cms_visualizer_chart_coordinate($x),'y'=>cms_visualizer_chart_coordinate($y),
        'text'=>$text,'anchor'=>$anchor,'font_size'=>$font];
}
function cms_visualizer_chart_dot(string $id,float $x,float $y,string $color): array {
    return ['id'=>$id,'type'=>'circle','style'=>cms_visualizer_chart_style($color,'none'),
        'cx'=>cms_visualizer_chart_coordinate($x),'cy'=>cms_visualizer_chart_coordinate($y),'r'=>'3'];
}
function cms_visualizer_chart_rect(string $id,float $x,float $y,float $w,float $h,string $color): array {
    $c='cms_visualizer_chart_coordinate';
    return ['id'=>$id,'type'=>'rect','style'=>cms_visualizer_chart_style($color,'none'),
        'x'=>$c($x),'y'=>$c($y),'width'=>$c($w),'height'=>$c($h)];
}
function cms_visualizer_chart_tick(float $n): string {
    return $n==0.0?'0':sprintf('%.6H',$n);
}
function cms_visualizer_chart_axes(array $plot,array $yb,?array $xb,int $ticks,string $color,string $xlabel): array {
    [$l,$t,$r,$b]=$plot;$objects=[];
    $axis=cms_visualizer_chart_style('none',$color);
    $grid=cms_visualizer_chart_style('none',$color,'1','0.2');
    for($i=0;$i<=$ticks;$i++) {
        $y=$b-($b-$t)*$i/$ticks;
        $v=$i===$ticks?$yb[1]:$yb[0]+($yb[1]-$yb[0])*$i/$ticks;
        $objects[]=cms_visualizer_chart_line('grid-y-'.$i,$l,$y,$r,$y,$grid);
        $objects[]=cms_visualizer_chart_text('tick-y-'.$i,$l-6,$y+4,cms_visualizer_chart_tick($v),$color,'end');
        if($xb!==null) {
            $x=$l+($r-$l)*$i/$ticks;
            $value=$i===$ticks?$xb[1]:$xb[0]+($xb[1]-$xb[0])*$i/$ticks;
            $objects[]=cms_visualizer_chart_line('grid-x-'.$i,$x,$t,$x,$b,$grid);
            $objects[]=cms_visualizer_chart_text('tick-x-'.$i,$x,$b+16,cms_visualizer_chart_tick($value),$color);
        }
    }
    $objects[]=cms_visualizer_chart_line('axis-y',$l,$t,$l,$b,$axis);
    $objects[]=cms_visualizer_chart_line('axis-x',$l,$b,$r,$b,$axis);
    $objects[]=cms_visualizer_chart_text('axis-x-title',($l+$r)/2,$b+45,$xlabel,$color);
    if($yb[0]<0.0&&$yb[1]>0.0) {
        $zero=cms_visualizer_chart_project(0.0,$yb,$b,$t);
        $objects[]=cms_visualizer_chart_line('zero-baseline',$l,$zero,$r,$zero,$axis);
    }
    return $objects;
}
function cms_visualizer_chart_series(array $data,array $series,int $x): array {
    $out=[];$seen=[];
    // Every numeric dataset column except the X axis can be a series.
    // The dataset, viewport, object and point budgets still apply.
    foreach(cms_visualizer_list($series,count($data['columns'])-1) as $s) {
        if(!is_array($s)) throw new InvalidArgumentException('visualizer_chart_series');
        cms_visualizer_keys($s,['column','color']);
        if(!is_string($s['column'])) throw new InvalidArgumentException('visualizer_chart_series');
        $index=cms_visualizer_dataset_index($data,$s['column']);$color=cms_visualizer_color($s['color']);
        if($index===$x||isset($seen[$index])||$color==='none'||$data['columns'][$index]['kind']!=='number')
            throw new InvalidArgumentException('visualizer_chart_series');
        $seen[$index]=true;$out[]=['index'=>$index,'color'=>$color,'label'=>$data['columns'][$index]['label']];
    }
    if(!$out) throw new InvalidArgumentException('visualizer_chart_series');
    return $out;
}
// A paired build uses the same validated dataset, links and scene identity
// for the SVG fallback and the native chart. The public scene result stays unchanged.
function cms_visualizer_chart_scene(array $in,bool $withLinks=false,bool $withSpatial=false): array {
    if($withSpatial&&!$withLinks) throw new InvalidArgumentException('visualizer_spatial_chart_links');
    $data=cms_visualizer_dataset($in['dataset']);$kind=$in['kind'];$w=$in['width'];$h=$in['height'];
    if(!in_array($kind,['line','scatter','bar'],true)||!is_int($w)||!is_int($h)||
        $w<480||$h<240||$w>8192||$h>8192||!is_int($in['ticks'])||$in['ticks']<2||$in['ticks']>10)
        throw new InvalidArgumentException('visualizer_chart_options');
    $title=cms_plain_text($in['title'],512);$description=cms_plain_text($in['description'],2048,true);
    $color=cms_visualizer_color($in['axis_color']);
    if($color==='none') throw new InvalidArgumentException('visualizer_color');
    $x=cms_visualizer_dataset_index($data,$in['x_column']);$series=cms_visualizer_chart_series($data,$in['series'],$x);
    $yb=cms_visualizer_chart_bounds($in['y_bounds']);
    $count=count($data['rows']);$seriesCount=count($series);
    if($count*$seriesCount>8192||(($kind==='scatter'||$withLinks)&&$count*$seriesCount>850))
        throw new InvalidArgumentException('visualizer_chart_budget');
    if($kind==='bar') {
        if($data['columns'][$x]['kind']!=='text'||$in['x_bounds']!==null||
            $yb[0]>0.0||$yb[1]<0.0||$count>24)
            throw new InvalidArgumentException('visualizer_chart_bar');
        $xb=null;
    } else {
        if($data['columns'][$x]['kind']!=='number') throw new InvalidArgumentException('visualizer_chart_x');
        $xb=cms_visualizer_chart_bounds($in['x_bounds']);
    }
    // A fixed preview plot with separate legend space. Advanced typography,
    // automatic label fitting and interaction belong to later renderers.
    $plot=[88.0,32.0,$w-166.0,$h-62.0];[$l,$t,$r,$b]=$plot;
    if($r-$l<100||$b-$t<100||$t+18*$seriesCount>$h-12)
        throw new InvalidArgumentException('visualizer_chart_viewport');
    $axes=cms_visualizer_chart_axes($plot,$yb,$xb,$in['ticks'],$color,$data['columns'][$x]['label']);
    $axes[]=cms_visualizer_chart_text('chart-title',$w/2,20,$title,$color,'middle','15');
    foreach($series as $i=>$s) {
        $axes[]=cms_visualizer_chart_rect('legend-key-'.$i,$r+12,$t+18*$i,10,10,$s['color']);
        $axes[]=cms_visualizer_chart_text('legend-label-'.$i,$r+28,$t+9+18*$i,$s['label'],$color,'start','10');
    }
    $layers=[['id'=>'axes','visible'=>true,'objects'=>$axes]];$plotted=0;$missing=0;$links=[];
    $gap=$kind==='bar'?($r-$l)/max(1,$count):0.0;
    $barWidth=$kind==='bar'?$gap*0.8/$seriesCount:0.0;
    if($kind==='bar'&&$count>0&&$barWidth<1.0) throw new InvalidArgumentException('visualizer_chart_bar_width');
    if($kind==='bar') {
        $labels=[];
        foreach($data['rows'] as $i=>$row) if($row[$x]!==null&&$row[$x]!=='')
            $labels[]=cms_visualizer_chart_text('category-'.$i,$l+$gap*($i+0.5),$b+16,$row[$x],$color,'middle','10');
        $layers[]=['id'=>'categories','visible'=>true,'objects'=>$labels];
    }
    foreach($series as $j=>$s) {
        $objects=[];$points=[];$markers=[];
        foreach($data['rows'] as $i=>$row) {
            $yv=cms_visualizer_chart_value($row[$s['index']],$yb);
            $xv=$xb===null?$row[$x]:cms_visualizer_chart_value($row[$x],$xb);
            if($xv===null||$yv===null) {
                ++$missing;
                if($kind==='line') $points[]=['x'=>'0','y'=>null];
                continue;
            }
            ++$plotted;$yp=cms_visualizer_chart_project($yv,$yb,$b,$t);
            if($kind==='bar') {
                $base=cms_visualizer_chart_project(0.0,$yb,$b,$t);
                $xp=$l+$gap*($i+0.1)+$barWidth*$j;
                $id='bar-'.$j.'-'.$i;
                $objects[]=cms_visualizer_chart_rect($id,$xp,min($yp,$base),$barWidth,abs($yp-$base),$s['color']);
            } else {
                $xp=cms_visualizer_chart_project($xv,$xb,$l,$r);
                $id='dot-'.$j.'-'.$i;
                if($kind==='scatter') $objects[]=cms_visualizer_chart_dot($id,$xp,$yp,$s['color']);
                else {
                    $points[]=['x'=>cms_visualizer_chart_coordinate($xp),'y'=>cms_visualizer_chart_coordinate($yp)];
                    if($withLinks) $markers[]=cms_visualizer_chart_dot($id,$xp,$yp,$s['color']);
                }
            }
            if($withLinks) $links[]=['row'=>$i,'column'=>$data['columns'][$s['index']]['id'],'object_id'=>$id];
        }
        if($kind==='line') $objects=array_merge(
            cms_visualizer_line_objects($points,$s['color'],'series-'.$j.'-run'),$markers);
        $layers[]=['id'=>'series-'.$j,'visible'=>true,'objects'=>$objects];
    }
    $scene=cms_visualizer_scene(['format'=>1,'title'=>$title,'description'=>$description,
        'width'=>$w,'height'=>$h,'layers'=>$layers]);
    $out=['scene'=>$scene,'dataset_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($data)),
        'chart_kind'=>$kind,'projection'=>'display-linear-v1','plotted'=>$plotted,'missing'=>$missing];
    if($withLinks) $out+=['links'=>$links,'scene_sha256'=>hash('sha256',cms_visualizer_scene_bytes($scene))];
    if($withSpatial) {
        if(!in_array($kind,['line','scatter'],true)) throw new InvalidArgumentException('visualizer_spatial_chart_kind');
        $ids=[];foreach($links as $link) $ids[$link['column']][$link['row']]=$link['object_id'];
        $native=[];
        foreach($series as $s) {
            $column=$data['columns'][$s['index']]['id'];$points=[];
            foreach($data['rows'] as $i=>$row) $points[]=['x'=>$row[$x],'y'=>$row[$s['index']],'object_id'=>$ids[$column][$i]??null];
            $native[]=['label'=>$s['label'],'color'=>$s['color'],'points'=>$points];
        }
        $out['spatial']=['format'=>1,'kind'=>$kind,'title'=>$scene['title'],'scene_sha256'=>$out['scene_sha256'],
            'dataset_sha256'=>$out['dataset_sha256'],'x_label'=>$data['columns'][$x]['label'],
            'x_bounds'=>$in['x_bounds'],'y_bounds'=>$in['y_bounds'],'series'=>$native];
    }
    return $out;
}
