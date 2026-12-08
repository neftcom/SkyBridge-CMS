<?php
// SPDX-License-Identifier: MIT
// Right-handed orthographic camera. Azimuth from +x towards +y;
// light vector towards source. Vertical exaggeration is display-only.
function cms_geometry_mesh_camera(array $in): array {
    $count=count($in['vertices']);
    if($count>4096||count($in['values'])!==$count||count($in['faces'])>1024)
        throw new InvalidArgumentException('geometry_mesh_budget');
    $az=cms_geometry_number_exact($in['azimuth_degrees']);
    $el=cms_geometry_number_exact($in['elevation_degrees']);
    $scale=cms_geometry_number_exact($in['vertical_scale']);$ambient=cms_geometry_number_exact($in['ambient']);
    if(abs($az)>360.0||$el<0.0||$el>90.0||$scale<0.1||$scale>50.0||$ambient<0.0||$ambient>1.0)
        throw new InvalidArgumentException('geometry_mesh_camera');
    $light=cms_geometry_unit(cms_geometry_vector($in['light_direction'],3));
    $eye=cms_geometry_spherical_to_cartesian($az,$el,1.0);
    $right=cms_geometry_spherical_to_cartesian($az+90.0,0.0,1.0);
    $up=cms_geometry_unit(cms_geometry_cross($eye,$right));
    $matrix=[$right,$up,cms_geometry_scale($eye,-1.0)];
    $v=[];$projected=[];
    foreach($in['vertices'] as $i=>$raw) {
        $p=cms_geometry_vector($raw,3);$v[]=$p;$p[2]*=$scale;
        $q=cms_geometry_matvec($matrix,$p);
        $value=$in['values'][$i];
        if($value!==null) $value=cms_geometry_exact_text(cms_geometry_number_exact($value));
        $projected[]=['x'=>cms_geometry_exact_text($q[0]),'y'=>cms_geometry_exact_text($q[1]),
            'depth'=>cms_geometry_exact_text($q[2]),'value'=>$value];
    }
    $faces=[];$illumination=[];$seen=[];$degenerate=0;
    foreach($in['faces'] as $f) {
        $ids=[$f['a'],$f['b'],$f['c']];
        foreach($ids as $id) if(!is_int($id)||$id<0||$id>=$count) throw new InvalidArgumentException('geometry_mesh_face');
        if(count(array_unique($ids))!==3) throw new InvalidArgumentException('geometry_mesh_face');
        $key=$ids;sort($key,SORT_NUMERIC);$key=implode(':',$key);
        if(isset($seen[$key])) throw new InvalidArgumentException('geometry_mesh_face_duplicate');
        $seen[$key]=true;$faces[]=$f;
        [$a,$b,$c]=array_map(static fn($id)=>$v[$id],$ids);
        $u=cms_geometry_subtract($b,$a);$w=cms_geometry_subtract($c,$a);
        $nu=cms_geometry_norm($u);$nw=cms_geometry_norm($w);
        if($nu===0.0||$nw===0.0) {$illumination[]=null;++$degenerate;continue;}
        $normal=cms_geometry_cross(cms_geometry_unit_from_norm($u,$nu),cms_geometry_unit_from_norm($w,$nw));
        $nn=cms_geometry_norm($normal);
        if($nn<=1e-12) {$illumination[]=null;++$degenerate;continue;}
        $diffuse=max(0.0,min(1.0,cms_geometry_dot(cms_geometry_unit_from_norm($normal,$nn),$light)));
        $illumination[]=cms_geometry_exact_text($ambient+(1.0-$ambient)*$diffuse);
    }
    return ['algorithm'=>'orthographic-directional-face-light-v1','vertices'=>$projected,'faces'=>$faces,
        'illumination'=>$illumination,'degenerate_faces'=>$degenerate];
}
