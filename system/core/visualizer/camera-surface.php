<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/surface.php';
// Fit source-projected camera coordinates to the viewport with one scale,
// so unequal viewport axes cannot distort the orthographic surface.
function cms_visualizer_camera_surface_scene(array $in,array $markers=[]): array {
    cms_visualizer_keys($in,['title','description','width','height','projection',
        'vertices','faces','bands','stroke','illumination']);
    $w=$in['width'];$h=$in['height'];
    if(!is_int($w)||!is_int($h)||$w<32||$h<32||$w>8192||$h>8192)
        throw new InvalidArgumentException('visualizer_surface_options');
    $vertices=cms_visualizer_list($in['vertices'],4096);
    $x=[];$y=[];
    foreach($vertices as $v) {
        if(!is_array($v)) throw new InvalidArgumentException('visualizer_surface_vertex');
        cms_visualizer_keys($v,['x','y','depth','value']);
        $x[]=(float)cms_visualizer_dataset_number($v['x']);$y[]=(float)cms_visualizer_dataset_number($v['y']);
    }
    // Empty mesh is an explicit empty surface, not fabricated terrain.
    $x0=$x?min($x):0.0;$x1=$x?max($x):0.0;$y0=$y?min($y):0.0;$y1=$y?max($y):0.0;
    $scale=max(($x1-$x0)/$w,($y1-$y0)/$h);
    if($scale===0.0) $scale=max(1.0,abs($x0),abs($y0))/min($w,$h);
    $scale*=1.1;$xc=$x0+($x1-$x0)/2;$yc=$y0+($y1-$y0)/2;
    $bounds=static fn(float $center,float $half):array=>['min'=>sprintf('%.17H',$center-$half),'max'=>sprintf('%.17H',$center+$half)];
    $illumination=$in['illumination'];unset($in['illumination']);
    $in+=['mode'=>'depth-preview','x_bounds'=>$bounds($xc,$scale*$w/2),'y_bounds'=>$bounds($yc,$scale*$h/2)];
    $out=cms_visualizer_surface_scene($in,$illumination);
    if(!$vertices||!$markers) return $out;
    // Use the surface's exact display bounds. Markers must not resize
    // the camera or change physical height; out-of-frame points are omitted.
    $xb=cms_visualizer_chart_bounds($in['x_bounds']);$yb=cms_visualizer_chart_bounds($in['y_bounds']);
    $objects=[];
    foreach($markers as $id=>$p) {
        $x=(float)cms_visualizer_dataset_number($p['x']);$y=(float)cms_visualizer_dataset_number($p['y']);
        if($x<$xb[0]||$x>$xb[1]||$y<$yb[0]||$y>$yb[1]) continue;
        $objects[]=cms_visualizer_chart_dot($id,cms_visualizer_chart_project($x,$xb,0,$w),
            cms_visualizer_chart_project($y,$yb,$h,0),'#165da8');
    }
    if($objects) {
        $scene=$out['scene'];$scene['layers'][]=['id'=>'profile-stations','visible'=>true,'objects'=>$objects];
        $out['scene']=cms_visualizer_scene($scene);
        $out['scene_sha256']=hash('sha256',cms_visualizer_scene_bytes($out['scene']));
    }
    return $out;
}
