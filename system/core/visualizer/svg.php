<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/scene.php';
require_once dirname(__DIR__).'/output-format.php';

// Every emitted element and attribute is owned by this renderer.
// No SVG passthrough, arbitrary CSS, external image URLs, HTML or script.
function cms_visualizer_svg_attr(string $name,string $value): string {
    return ' '.$name.'="'.cms_xml_escape($value).'"';
}
function cms_visualizer_svg_object(array $o,bool $selected=false): string {
    $attr=cms_visualizer_svg_attr('data-object-id',$o['id']);
    if($selected) $attr.=cms_visualizer_svg_attr('data-selected','true');
    $style=$o['style'];
    foreach(['fill'=>'fill','stroke'=>'stroke','stroke_width'=>'stroke-width','opacity'=>'opacity'] as $key=>$name)
        $attr.=cms_visualizer_svg_attr($name,$style[$key]);
    $type=$o['type'];$fields=match($type) {
        'line'=>['x1','y1','x2','y2'],'rect','raster'=>['x','y','width','height'],
        'circle'=>['cx','cy','r'],'text'=>['x','y'],
        'polyline','polygon'=>[],
        default=>throw new LogicException('Unvalidated visualizer primitive.')
    };
    foreach($fields as $field) $attr.=cms_visualizer_svg_attr($field,$o[$field]);
    if($type==='polyline'||$type==='polygon')
        $attr.=cms_visualizer_svg_attr('points',implode(' ',array_map(
            static fn($p)=>$p['x'].','.$p['y'],$o['points'])));
    if($type==='raster') {
        $image=$o['image'];
        return '<image'.$attr.cms_visualizer_svg_attr('preserveAspectRatio','none').
            cms_visualizer_svg_attr('href','data:'.$image['mime'].';base64,'.$image['base64']).'/>';
    }
    if($type==='text') {
        $attr.=cms_visualizer_svg_attr('font-size',$o['font_size']).cms_visualizer_svg_attr('text-anchor',$o['anchor']);
        return '<text'.$attr.'>'.cms_xml_escape($o['text']).'</text>';
    }
    return '<'.$type.$attr.'/>';
}
function cms_visualizer_svg(array $source): array {
    return cms_visualizer_svg_render($source,null);
}
function cms_visualizer_svg_render(array $source,?array $view,bool $interactive=false): array {
    $s=cms_visualizer_scene($source);
    if($view!==null) {
        require_once __DIR__.'/view.php';
        $view=cms_visualizer_view($s,$view);
    }
    $box=$view===null?'0 0 '.$s['width'].' '.$s['height']:
        implode(' ',[$view['x'],$view['y'],$view['width'],$view['height']]);
    $svg='<svg xmlns="http://www.w3.org/2000/svg" role="img"'.
        cms_visualizer_svg_attr('aria-label',$s['title']).
        cms_visualizer_svg_attr('viewBox',$box).
        cms_visualizer_svg_attr('width',(string)$s['width']).cms_visualizer_svg_attr('height',(string)$s['height']).'>'.
        '<title>'.cms_xml_escape($s['title']).'</title><desc>'.cms_xml_escape($s['description']).'</desc>';
    foreach($s['layers'] as $layer) {
        $visible=$view===null?$layer['visible']:in_array($layer['id'],$view['visible_layers'],true);
        if(!$visible&&!$interactive) continue;
        $svg.='<g'.cms_visualizer_svg_attr('data-layer-id',$layer['id']).
            ($visible?'':cms_visualizer_svg_attr('display','none')).'>';
        foreach($layer['objects'] as $o) $svg.=cms_visualizer_svg_object($o,$view!==null&&$view['selected']===$o['id']);
        $svg.='</g>';
    }
    $svg.='</svg>';
    if(strlen($svg)>2097152) throw new InvalidArgumentException('visualizer_output_budget');
    $result=['renderer'=>'neutral-svg-v1','format'=>'image/svg+xml',
        'scene_sha256'=>hash('sha256',cms_visualizer_scene_bytes($s)),
        'sha256'=>hash('sha256',$svg),'svg'=>$svg];
    if($view!==null) $result+=['view'=>$view,'view_sha256'=>hash('sha256',cms_visualizer_scene_bytes($view))];
    return $result;
}
