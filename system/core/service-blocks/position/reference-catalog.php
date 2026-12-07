<?php
// SPDX-License-Identifier: MIT

// Named definitions are independent of geometric formulas. This is a
// reviewed finite catalogue, not a generic EPSG database or identity guess.
function cms_position_geodesy_reference_catalog(): array {
    $crs=[];
    $add=static function(string $id,string $frame,string $kind,string $ellipsoid,?string $epoch,array $axes)use(&$crs):void {
        $crs[]=['id'=>$id,'frame'=>$frame,'kind'=>$kind,'ellipsoid'=>$ellipsoid,'frame_epoch'=>$epoch,'axes'=>$axes];
    };
    $ll=['latitude_deg','longitude_deg'];$llh=[...$ll,'ellipsoidal_height_m'];$xyz=['x_m','y_m','z_m'];$xy=['easting_m','northing_m'];
    $add('EPSG:4326','WGS84-ensemble','geographic-2d','WGS84',null,$ll);
    $add('EPSG:4979','WGS84-ensemble','geographic-3d','WGS84',null,$llh);
    $add('EPSG:4978','WGS84-ensemble','geocentric','WGS84',null,$xyz);
    $add('EPSG:7789','ITRF2014','geocentric','GRS80','2010',$xyz);
    $add('EPSG:7912','ITRF2014','geographic-3d','GRS80','2010',$llh);
    $add('EPSG:9988','ITRF2020','geocentric','GRS80','2015',$xyz);
    $add('EPSG:9989','ITRF2020','geographic-3d','GRS80','2015',$llh);
    foreach(['EPSG:3857','EPSG:3395','EPSG:5041','EPSG:5042'] as $id) $add($id,'WGS84-ensemble','projected','WGS84',null,$xy);
    foreach([32600,32700] as $prefix) for($z=1;$z<=60;++$z)
        $add('EPSG:'.($prefix+$z),'WGS84-ensemble','projected','WGS84',null,$xy);
    return ['revision'=>'position-reference-2026-12-07-v1','crs'=>$crs,
        'transforms'=>array_map(static fn($r)=>['id'=>$r['id'],'source_crs'=>$r['source_crs'],'target_crs'=>$r['target_crs'],
            'reference_epoch'=>$r['reference_epoch'],'authority_revision'=>$r['authority_revision'],'source_url'=>$r['source_url'],
            'authority_accuracy_m'=>$r['authority_accuracy_m']],cms_position_geodesy_registered_definitions()),
        'geoids'=>[
            ['id'=>'EGM96','vertical_crs'=>'EPSG:5773','horizontal_crs'=>'EPSG:4979','spacing_arcminutes'=>'15',
                'source_url'=>'https://cdn.proj.org/us_nga_egm96_15.tif','license'=>'public-domain','data_state'=>'external-unbundled'],
            ['id'=>'EGM2008','vertical_crs'=>'EPSG:3855','horizontal_crs'=>'EPSG:4979','spacing_arcminutes'=>'2.5',
                'source_url'=>'https://cdn.proj.org/us_nga_egm08_25.tif','license'=>'public-domain','data_state'=>'external-unbundled']]];
}
function cms_position_geodesy_registered_definitions(): array {
    // EPSG operation 9991 (2022-06-21). Metres and ppm, not mm and ppb.
    // The pinned definition covers the named original realizations, not
    // automatic replacement by a later ITRF solution or deformation model.
    return [[
        'id'=>'EPSG:9991','source_crs'=>'EPSG:7789','target_crs'=>'EPSG:9988',
        'authority_revision'=>'2022-06-21','source_url'=>'https://epsg.io/9991','authority_accuracy_m'=>'0.001',
        'reference_epoch'=>'2015','convention'=>'position_vector',
        'parameters'=>['translation_m'=>['0.0014','0.0009','-0.0014'],'rotation_arcsec'=>['0','0','0'],'scale_ppm'=>'0.00042'],
        'rates'=>['translation_m_per_year'=>['0','0.0001','-0.0002'],'rotation_arcsec_per_year'=>['0','0','0'],'scale_ppm_per_year'=>'0']]];
}
function cms_position_geodesy_registered_transform(array $in): array {
    $r=null;
    foreach(cms_position_geodesy_registered_definitions() as $row) if($row['id']===$in['operation_id']) {$r=$row;break;}
    if($r===null) throw new InvalidArgumentException('position_registered_transform');
    $forward=$in['source_crs']===$r['source_crs']&&$in['target_crs']===$r['target_crs'];
    $reverse=$in['source_crs']===$r['target_crs']&&$in['target_crs']===$r['source_crs'];
    if(!$forward&&!$reverse) throw new InvalidArgumentException('position_registered_crs_pair');
    // No claim of authority accuracy when coordinate epoch, velocities,
    // site deformation or source observations are uncertain.
    return cms_position_geodesy_helmert([
        'definition_id'=>$r['id'].':'.$r['authority_revision'],'source_frame'=>$r['source_crs'],'target_frame'=>$r['target_crs'],
        'reference_epoch'=>$r['reference_epoch'],'coordinate_epoch'=>$in['coordinate_epoch'],'direction'=>$forward?'forward':'inverse',
        'convention'=>$r['convention'],'parameters'=>$r['parameters'],'rates'=>$r['rates'],'points_m'=>$in['points_m']]);
}
