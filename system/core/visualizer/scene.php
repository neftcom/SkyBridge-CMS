<?php
// SPDX-License-Identifier: MIT
// One neutral, bounded and non-executable 2D visual document. Domain
// coordinates have already been projected by their authoritative source.
require_once dirname(__DIR__).'/plain-text.php';

function cms_visualizer_keys(array $v,array $keys): void {
    if(count($v)!==count($keys)||array_diff($keys,array_keys($v)))
        throw new InvalidArgumentException('visualizer_shape');
}
function cms_visualizer_list($v,int $max): array {
    if(!is_array($v)||!array_is_list($v)||count($v)>$max)
        throw new InvalidArgumentException('visualizer_list');
    return $v;
}
function cms_visualizer_id($id,array &$seen): string {
    if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id)||isset($seen[$id]))
        throw new InvalidArgumentException('visualizer_id');
    $seen[$id]=true;return $id;
}
function cms_visualizer_number($v,float $min=-1000000,float $max=1000000): string {
    // Decimal strings avoid platform-dependent JSON float formatting.
    if(!is_string($v)||!preg_match('/^-?(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,8})?$/D',$v)||
        (float)$v<$min||(float)$v>$max)
        throw new InvalidArgumentException('visualizer_number');
    if((float)$v===0.0) return '0';
    return str_contains($v,'.')?rtrim(rtrim($v,'0'),'.'):$v;
}
function cms_visualizer_color($v): string {
    if(!is_string($v)||($v!=='none'&&!preg_match('/^#[0-9a-fA-F]{6}$/D',$v)))
        throw new InvalidArgumentException('visualizer_color');
    return strtolower($v);
}
function cms_visualizer_style(array $style): array {
    cms_visualizer_keys($style,['fill','stroke','stroke_width','opacity']);
    return ['fill'=>cms_visualizer_color($style['fill']),'stroke'=>cms_visualizer_color($style['stroke']),
        'stroke_width'=>cms_visualizer_number($style['stroke_width'],0,128),
        'opacity'=>cms_visualizer_number($style['opacity'],0,1)];
}
function cms_visualizer_point(array $p): array {
    cms_visualizer_keys($p,['x','y']);
    return ['x'=>cms_visualizer_number($p['x']),'y'=>cms_visualizer_number($p['y'])];
}
function cms_visualizer_object(array $o,array &$seen,int &$vertices): array {
    $type=$o['type']??null;
    $fields=match($type) {
        'line'=>['x1','y1','x2','y2'],'rect'=>['x','y','width','height'],
        'circle'=>['cx','cy','r'],'polyline','polygon'=>['points'],
        'text'=>['x','y','text','font_size','anchor'],
        'raster'=>['x','y','width','height','image'],
        default=>throw new InvalidArgumentException('visualizer_primitive')
    };
    cms_visualizer_keys($o,['id','type','style',...$fields]);
    if(!is_array($o['style'])) throw new InvalidArgumentException('visualizer_style');
    $r=['id'=>cms_visualizer_id($o['id'],$seen),'type'=>$type,'style'=>cms_visualizer_style($o['style'])];
    foreach($fields as $key) {
        $v=$o[$key];
        if($key==='points') {
            $p=cms_visualizer_list($v,4096);$vertices+=count($p);
            if(count($p)<($type==='polygon'?3:2)||$vertices>16384)
                throw new InvalidArgumentException('visualizer_vertex_budget');
            $r[$key]=[];
            foreach($p as $point) {
                if(!is_array($point)) throw new InvalidArgumentException('visualizer_point');
                $r[$key][]=cms_visualizer_point($point);
            }
        } elseif($key==='image') {
            if(!is_array($v)) throw new InvalidArgumentException('visualizer_raster');
            require_once __DIR__.'/raster.php';
            $r[$key]=cms_visualizer_raster($v);
        } elseif($key==='text') $r[$key]=cms_plain_text($v,2048);
        elseif($key==='anchor') {
            if(!in_array($v,['start','middle','end'],true)) throw new InvalidArgumentException('visualizer_anchor');
            $r[$key]=$v;
        } elseif($key==='font_size') $r[$key]=cms_visualizer_number($v,1,256);
        elseif(in_array($key,['r','width','height'],true)) $r[$key]=cms_visualizer_number($v,0,1000000);
        else $r[$key]=cms_visualizer_number($v);
    }
    if($type==='raster'&&((float)$r['width']<=0.0||(float)$r['height']<=0.0))
        throw new InvalidArgumentException('visualizer_raster_extent');
    return $r;
}
function cms_visualizer_scene(array $scene): array {
    cms_visualizer_keys($scene,['format','title','description','width','height','layers']);
    if($scene['format']!==1) throw new InvalidArgumentException('visualizer_format');
    foreach(['width','height'] as $k)
        if(!is_int($scene[$k])||$scene[$k]<1||$scene[$k]>8192)
            throw new InvalidArgumentException('visualizer_viewport');
    $r=['format'=>1,'title'=>cms_plain_text($scene['title'],512),
        'description'=>cms_plain_text($scene['description'],2048,true),
        'width'=>$scene['width'],'height'=>$scene['height'],'layers'=>[]];
    $layers=cms_visualizer_list($scene['layers'],64);$seen=[];$objectCount=0;$vertices=0;$rasterBytes=0;
    foreach($layers as $layer) {
        if(!is_array($layer)) throw new InvalidArgumentException('visualizer_layer');
        cms_visualizer_keys($layer,['id','visible','objects']);
        if(!is_bool($layer['visible'])) throw new InvalidArgumentException('visualizer_visibility');
        $out=['id'=>cms_visualizer_id($layer['id'],$seen),'visible'=>$layer['visible'],'objects'=>[]];
        $objects=cms_visualizer_list($layer['objects'],1024);$objectCount+=count($objects);
        if($objectCount>1024) throw new InvalidArgumentException('visualizer_object_budget');
        foreach($objects as $o) {
            if(!is_array($o)) throw new InvalidArgumentException('visualizer_object');
            if(($o['type']??null)==='raster') {
                $encoded=$o['image']['base64']??null;
                if(!is_string($encoded)||($rasterBytes+=strlen($encoded))>900000)
                    throw new InvalidArgumentException('visualizer_raster_budget');
            }
            $out['objects'][]=cms_visualizer_object($o,$seen,$vertices);
        }
        $r['layers'][]=$out;
    }
    if(strlen(cms_visualizer_scene_bytes($r))>1048576) throw new InvalidArgumentException('visualizer_scene_budget');
    return $r;
}
function cms_visualizer_scene_bytes(array $canonical): string {
    return json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
// Ordered display points; null y splits runs, never bridges missing data.
// No geographic projection, interpolation, or domain-specific formula.
function cms_visualizer_line_objects(array $points,string $color,string $prefix='run'): array {
    $rows=cms_visualizer_list($points,4096);$runs=[];$run=[];
    foreach($rows as $p) {
        if(!is_array($p)) throw new InvalidArgumentException('visualizer_point');
        cms_visualizer_keys($p,['x','y']);
        $x=cms_visualizer_number($p['x']);
        if($p['y']===null) {if($run)$runs[]=$run;$run=[];continue;}
        $run[]=['x'=>$x,'y'=>cms_visualizer_number($p['y'])];
    }
    if($run)$runs[]=$run;
    $objects=[];$color=cms_visualizer_color($color);
    if($color==='none') throw new InvalidArgumentException('visualizer_color');
    foreach($runs as $i=>$points) {
        $style=['fill'=>'none','stroke'=>$color,'stroke_width'=>'2','opacity'=>'1'];
        if(count($points)===1) $objects[]=['id'=>$prefix.'-'.$i,'type'=>'circle',
            'style'=>array_replace($style,['fill'=>$color]),'cx'=>$points[0]['x'],'cy'=>$points[0]['y'],'r'=>'2'];
        else $objects[]=['id'=>$prefix.'-'.$i,'type'=>'polyline','style'=>$style,'points'=>$points];
    }
    return $objects;
}
function cms_visualizer_line_scene(array $in): array {
    $objects=cms_visualizer_line_objects($in['points'],$in['color']);
    return cms_visualizer_scene(['format'=>1,'title'=>$in['title'],'description'=>$in['description'],
        'width'=>$in['width'],'height'=>$in['height'],'layers'=>[['id'=>'data','visible'=>true,'objects'=>$objects]]]);
}
