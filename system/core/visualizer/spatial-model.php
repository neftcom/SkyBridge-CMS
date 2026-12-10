<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/chart.php';
require_once __DIR__.'/browser-selection.php';
// Renderer-neutral inputs for already authorized data, not a public API or
// permission grant. Source decimal strings are retained. The renderer owns
// display transforms only; it cannot change the underlying observation.
function cms_visualizer_spatial_vector(array $v): array {
    if(!array_is_list($v)||count($v)!==3) throw new InvalidArgumentException('visualizer_spatial_vector');
    return array_map(static function($n): string {
        $n=cms_visualizer_dataset_number($n);
        if(abs((float)$n)>1e12) throw new InvalidArgumentException('visualizer_spatial_coordinate');
        return $n;
    },$v);
}
// A layer names objects already present in the admitted model. An object without
// a layer stays visible. Membership and source identity participate in the hash.
function cms_visualizer_spatial_layers(array $layers, string $frame, array $objects): array {
    cms_visualizer_keys($layers, ['format','frame','source_sha256','groups']);
    if ($layers['format'] !== 1 || $layers['frame'] !== $frame || !is_string($layers['source_sha256']) ||
        !preg_match('/^[a-f0-9]{64}$/D', $layers['source_sha256'])) throw new InvalidArgumentException('visualizer_layer_source');
    $seen = $assigned = [];
    foreach (cms_visualizer_list($layers['groups'], 128) as $group) {
        cms_visualizer_keys($group, ['id','objects']);
        cms_visualizer_id($group['id'], $seen);
        foreach (cms_visualizer_list($group['objects'], 2176) as $id) {
            cms_visualizer_id($id, $assigned);
            if (!isset($objects[$id])) throw new InvalidArgumentException('visualizer_layer_object');
        }
    }
    return $layers;
}

function cms_visualizer_spatial_spatial(array $data,string $frame,array $camera,array $paths=[],?array $surface=null,?array $appearance=null,?array $layers=null): array {
    if(!in_array($frame,['WGS84-ECEF-m','local-ENU-m'],true)) throw new InvalidArgumentException('visualizer_spatial_frame');
    $data=cms_visualizer_dataset($data);
    $ids=cms_visualizer_dataset_index($data,'id');$columns=[];
    foreach(['x','y','z'] as $axis) {
        $i=cms_visualizer_dataset_index($data,$axis);
        if($data['columns'][$i]['kind']!=='number') throw new InvalidArgumentException('visualizer_spatial_coordinate');
        $columns[]=$i;
    }
    if($data['columns'][$ids]['kind']!=='text'||count($data['rows'])>1024) throw new InvalidArgumentException('visualizer_spatial_points');
    $seen=[];$points=[];
    foreach($data['rows'] as $row) {
        $id=cms_visualizer_id($row[$ids],$seen);
        $points[]=['id'=>$id,'position'=>cms_visualizer_spatial_vector(array_map(static fn($i)=>$row[$i],$columns))];
    }
    $links=[];$pathIds=[];$count=0;
    foreach(cms_visualizer_list($paths,128) as $p) {
        cms_visualizer_keys($p,['id','points']);$id=cms_visualizer_id($p['id'],$pathIds);
        if(isset($seen[$id])) throw new InvalidArgumentException('visualizer_spatial_path_id');
        $members=cms_visualizer_list($p['points'],1024);$count+=count($members);
        if(count($members)<2||$count>4096) throw new InvalidArgumentException('visualizer_spatial_path');
        foreach($members as $member) if(!is_string($member)||!isset($seen[$member])) throw new InvalidArgumentException('visualizer_spatial_point');
        $links[]=['id'=>$id,'points'=>$members];
    }
    cms_visualizer_keys($camera,['position','target','up']);
    foreach($camera as &$v) $v=cms_visualizer_spatial_vector($v);unset($v);
    $d=[];$u=[];for($i=0;$i<3;$i++) {$d[]=(float)$camera['target'][$i]-(float)$camera['position'][$i];$u[]=(float)$camera['up'][$i];}
    $cross=[$d[1]*$u[2]-$d[2]*$u[1],$d[2]*$u[0]-$d[0]*$u[2],$d[0]*$u[1]-$d[1]*$u[0]];
    if(max(array_map('abs',$cross))===0.0) throw new InvalidArgumentException('visualizer_spatial_camera');
    $model=['format'=>1,'frame'=>$frame,'dataset_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($data)),
        'points'=>$points,'paths'=>$links,'camera'=>$camera];
    if($appearance!==null) $model['appearance']=cms_visualizer_spatial_appearance($appearance,$seen,$pathIds);
    if($surface!==null) {
        $surface=cms_visualizer_spatial_surface($surface,$frame);
        foreach($surface['faces'] as $face)
            if(isset($seen[$face['id']])||isset($pathIds[$face['id']])) throw new InvalidArgumentException('visualizer_spatial_face_id');
        $model['surface']=$surface;
    }
    if ($layers !== null) {
        $objects = $seen + $pathIds + array_fill_keys(array_column($model['surface']['faces'] ?? [], 'id'), true);
        $model['layers'] = cms_visualizer_spatial_layers($layers, $frame, $objects);
    }
    return $model+['model_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($model))];
}
function cms_visualizer_spatial_chart(array $input): array {
    // The existing chart validator and object IDs remain authoritative.
    $r=cms_visualizer_chart_scene($input,true);$data=cms_visualizer_dataset($input['dataset']);
    if(!in_array($input['kind'],['line','scatter'],true)) throw new InvalidArgumentException('visualizer_spatial_chart_kind');
    $x=cms_visualizer_dataset_index($data,$input['x_column']);$series=cms_visualizer_chart_series($data,$input['series'],$x);
    $links=[];foreach($r['links'] as $link) $links[$link['column']][$link['row']]=$link['object_id'];
    $out=[];
    foreach($series as $s) {
        $column=$data['columns'][$s['index']]['id'];$points=[];
        foreach($data['rows'] as $i=>$row) $points[]=['x'=>$row[$x],'y'=>$row[$s['index']],'object_id'=>$links[$column][$i]??null];
        $out[]=['label'=>$s['label'],'color'=>$s['color'],'points'=>$points];
    }
    return ['format'=>1,'kind'=>$input['kind'],'title'=>$r['scene']['title'],'scene_sha256'=>$r['scene_sha256'],
        'dataset_sha256'=>$r['dataset_sha256'],'x_label'=>$data['columns'][$x]['label'],
        'x_bounds'=>$input['x_bounds'],'y_bounds'=>$input['y_bounds'],'series'=>$out];
}

// A display surface consumes reviewed, already projected vertices. Neither
// missing terrain cells nor heights are reconstructed by the renderer.
function cms_visualizer_spatial_surface(array $in,string $frame): array {
    cms_visualizer_keys($in,['frame','source_sha256','vertices','faces']);
    if($in['frame']!==$frame||!in_array($frame,['WGS84-ECEF-m','local-ENU-m'],true)||
        !is_string($in['source_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$in['source_sha256']))
        throw new InvalidArgumentException('visualizer_spatial_surface_frame');
    $vertices=[];
    foreach(cms_visualizer_list($in['vertices'],4096) as $v) $vertices[]=cms_visualizer_spatial_vector($v);
    $faces=[];$seen=[];
    foreach(cms_visualizer_list($in['faces'],1024) as $f) {
        cms_visualizer_keys($f,['id','a','b','c','color']);
        $id=cms_visualizer_id($f['id'],$seen);$indices=[$f['a'],$f['b'],$f['c']];
        foreach($indices as $i) if(!is_int($i)||!isset($vertices[$i]))
            throw new InvalidArgumentException('visualizer_spatial_face_vertex');
        if(count(array_unique($indices))!==3) throw new InvalidArgumentException('visualizer_spatial_face_degenerate');
        $color=cms_visualizer_color($f['color']);
        if($color==='none') throw new InvalidArgumentException('visualizer_spatial_face_color');
        $faces[]=['id'=>$id,'a'=>$f['a'],'b'=>$f['b'],'c'=>$f['c'],'color'=>$color];
    }
    return ['frame'=>$frame,'source_sha256'=>$in['source_sha256'],'vertices'=>$vertices,'faces'=>$faces];
}
// Reuse the existing SVG selection-group validator rather than defining
// a second linking protocol. Only server-built, authorized models belong
// here. An observation digest is provenance, not permission to read data.
function cms_visualizer_spatial_panels(array $models): array {
    $panels=[];
    foreach(cms_visualizer_list($models,4) as $m) {
        $ids=[];$seen=[];
        if(isset($m['model_sha256'])) {
            $hash=$m['model_sha256'];$copy=$m;unset($copy['model_sha256']);
            if(!is_string($hash)||!hash_equals($hash,hash('sha256',cms_visualizer_dataset_bytes($copy))))
                throw new InvalidArgumentException('visualizer_spatial_model_digest');
            $appearance=array_column($m['appearance']['points']??[],null,'id');
            foreach([$m['points'],$m['paths'],$m['surface']['faces']??[]] as $items)
                foreach($items as $item) {
                    $id=cms_visualizer_id($item['id'],$seen);
                    if(($appearance[$id]['marker']??true)===true) $ids[]=$id;
                }
        } else {
            $hash=$m['scene_sha256']??null;
            foreach($m['series'] as $series) foreach($series['points'] as $p)
                if($p['object_id']!==null) $ids[]=cms_visualizer_id($p['object_id'],$seen);
        }
        $panels[]=['scene_sha256'=>$hash,'objects'=>array_map(static fn($id)=>['id'=>$id],$ids)];
    }
    return $panels;
}
function cms_visualizer_spatial_binding(array $models,array $groups,string $observation): array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$observation)) throw new InvalidArgumentException('visualizer_spatial_observation');
    return cms_visualizer_browser_selection_group(cms_visualizer_spatial_panels($models),$groups)['binding']+['observation_sha256'=>$observation];
}

// Appearance is optional, bounded and inert; an auxiliary point belongs to
// path geometry only and is never a selectable marker.
function cms_visualizer_spatial_appearance(array $in,array $points,array $paths): array {
    cms_visualizer_keys($in,['points','paths']);$out=['points'=>[],'paths'=>[]];
    $seen=[];
    foreach(cms_visualizer_list($in['points'],1024) as $p) {
        cms_visualizer_keys($p,['id','marker','label','color','size','timed']);
        $id=cms_visualizer_id($p['id'],$seen);
        $color=cms_visualizer_color($p['color']);
        if(!isset($points[$id])||!is_bool($p['marker'])||!is_bool($p['timed'])||
            !is_int($p['size'])||$p['size']<2||$p['size']>20||$color==='none')
            throw new InvalidArgumentException('visualizer_spatial_point_appearance');
        $label=cms_plain_text($p['label'],128,true);
        if(!$p['marker']&&($p['timed']||$label!=='')) throw new InvalidArgumentException('visualizer_spatial_auxiliary');
        $out['points'][]=['id'=>$id,'marker'=>$p['marker'],'label'=>$label,'color'=>$color,'size'=>$p['size'],'timed'=>$p['timed']];
    }
    $seen=[];
    foreach(cms_visualizer_list($in['paths'],128) as $p) {
        cms_visualizer_keys($p,['id','color','width']);
        $id=cms_visualizer_id($p['id'],$seen);$color=cms_visualizer_color($p['color']);
        if(!isset($paths[$id])||!is_int($p['width'])||$p['width']<1||$p['width']>8||$color==='none')
            throw new InvalidArgumentException('visualizer_spatial_path_appearance');
        $out['paths'][]=['id'=>$id,'color'=>$color,'width'=>$p['width']];
    }
    return $out;
}
