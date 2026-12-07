<?php
// SPDX-License-Identifier: MIT

// Explicit reference-frame operations. The caller supplies and is
// responsible for the authoritative parameter/data revision, frame and epoch.
function cms_position_geodesy_id(string $id): string {
    if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:+\/-]{0,95}$/D',$id)) throw new InvalidArgumentException('position_reference_id');
    return $id;
}
function cms_position_geodesy_epoch(string $raw): float {
    $v=cms_position_geodesy_number($raw,2400.0);
    if($v<1600.0) throw new InvalidArgumentException('position_epoch');
    return $v;
}
function cms_position_geodesy_bounded_vector(array $raw,float $bound): array {
    if(!array_is_list($raw)||count($raw)!==3) throw new InvalidArgumentException('position_dimension');
    return array_map(static fn(string $v):float=>cms_position_geodesy_number($v,$bound),$raw);
}
function cms_position_geodesy_helmert_parameters(array $p): array {
    return [cms_position_geodesy_bounded_vector($p['translation_m'],1e5),
        cms_position_geodesy_bounded_vector($p['rotation_arcsec'],60.0),
        cms_position_geodesy_number($p['scale_ppm'],10000.0)];
}
function cms_position_geodesy_helmert(array $in): array {
    $source=cms_position_geodesy_id($in['source_frame']);$target=cms_position_geodesy_id($in['target_frame']);
    $definition=cms_position_geodesy_id($in['definition_id']);
    if($source===$target) throw new InvalidArgumentException('position_frame_identity');
    $mode=$in['direction'];
    if(!in_array($mode,['forward','inverse'],true)) throw new InvalidArgumentException('position_frame_direction');
    $sign=match($in['convention']){'position_vector'=>1.0,'coordinate_frame'=>-1.0,default=>throw new InvalidArgumentException('position_helmert_convention')};
    $epoch=cms_position_geodesy_epoch($in['coordinate_epoch']);$ref=cms_position_geodesy_epoch($in['reference_epoch']);$dt=$epoch-$ref;
    [$t,$r,$scale]=cms_position_geodesy_helmert_parameters($in['parameters']);
    // Explicit units per Julian decimal year; no implicit epoch propagation.
    [$vt,$vr,$vs]=cms_position_geodesy_helmert_parameters([
        'translation_m'=>$in['rates']['translation_m_per_year'],
        'rotation_arcsec'=>$in['rates']['rotation_arcsec_per_year'],'scale_ppm'=>$in['rates']['scale_ppm_per_year']]);
    if(abs($dt)>200.0) throw new InvalidArgumentException('position_helmert_epoch_span');
    foreach($t as $i=>$v) {
        $t[$i]+=$vt[$i]*$dt;$r[$i]+=$vr[$i]*$dt;
        if(abs($t[$i])>1e5||abs($r[$i])>60.0) throw new InvalidArgumentException('position_helmert_effective_range');
    }
    $scale+=$vs*$dt;
    if(abs($scale)>10000.0) throw new InvalidArgumentException('position_helmert_effective_range');
    [$rx,$ry,$rz]=array_map(static fn($v)=>$sign*deg2rad($v/3600.0),$r);
    $k=1+$scale*1e-6;
    // EPSG 1033/1032 and 1053/1056, small-angle approximation only.
    // Inverse uses the actual inverse of this affine matrix via geometry.
    $matrix=[[$k,-$k*$rz,$k*$ry],[$k*$rz,$k,-$k*$rx],[-$k*$ry,$k*$rx,$k]];
    $points=$in['points_m'];
    if(!$points||count($points)>512) throw new InvalidArgumentException('position_frame_batch');
    $v=cms_core_api_call('block.geometry.affine_transform',[
        'matrix'=>array_map('cms_position_geodesy_vector_text',$matrix),
        'offset'=>cms_position_geodesy_vector_text($t),
        'points'=>array_map(static fn($p)=>cms_position_geodesy_vector_text(cms_position_geodesy_xyz($p)),$points),
        'mode'=>$mode],null,1);
    // Keep forward and reverse in the same declared coordinate domain.
    foreach($v['points'] as $point) cms_position_geodesy_xyz($point);
    return ['definition_id'=>$definition,'source_frame'=>$mode==='forward'?$source:$target,
        'target_frame'=>$mode==='forward'?$target:$source,'coordinate_epoch'=>cms_position_geodesy_text($epoch),'points_m'=>$v['points']];
}
function cms_position_geodesy_propagate(array $in): array {
    $frame=cms_position_geodesy_id($in['frame']);$motion=cms_position_geodesy_id($in['motion_id']);
    $from=cms_position_geodesy_epoch($in['epoch_from']);$to=cms_position_geodesy_epoch($in['epoch_to']);$dt=$to-$from;
    if(abs($dt)>200.0) throw new InvalidArgumentException('position_motion_epoch_span');
    $points=$in['points'];if(!$points||count($points)>512) throw new InvalidArgumentException('position_frame_batch');
    $matrix=[['1','0','0'],['0','1','0'],['0','0','1']];$requests=[];
    foreach($points as $p) {
        $v=cms_position_geodesy_bounded_vector($p['velocity_m_per_year'],1000.0);
        $requests[]=['matrix'=>$matrix,'offset'=>cms_position_geodesy_vector_text(array_map(static fn($x)=>$x*$dt,$v)),
            'points'=>[cms_position_geodesy_vector_text(cms_position_geodesy_xyz($p['position_m']))],'mode'=>'forward'];
    }
    // Existing read planner validates and groups one provider call; no new executor.
    $out=[];
    foreach(cms_core_api_read_many('block.geometry.affine_transform',$requests) as $r) {
        $point=$r['points'][0];cms_position_geodesy_xyz($point);$out[]=$point;
    }
    return ['frame'=>$frame,'motion_id'=>$motion,'epoch'=>cms_position_geodesy_text($to),'points_m'=>$out];
}
