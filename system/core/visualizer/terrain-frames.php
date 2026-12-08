<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/spatial-model.php';
require_once dirname(__DIR__).'/api.php';
// Optional composition adapter. The caller must obtain this mesh through
// the authorized Position read graph and retain its dataset/rights receipts.
// Do not use this function to admit arbitrary user-supplied terrain.
function cms_visualizer_spatial_region_surfaces(array $mesh,?CmsCoreApiContext $context=null): array {
    $operation=match($mesh['algorithm']??null) {
        'aligned-regional-enu-display-mesh-v1'=>'block.position.terrain_region_mesh',
        'aligned-regional-enu-viewport-mesh-v1'=>'block.position.terrain_region_view_mesh',
        default=>throw new InvalidArgumentException('visualizer_spatial_region_algorithm')
    };
    $contract=cms_core_block_api_definitions()[$operation]['result']??null;
    if($contract===null||!cms_core_api_type($mesh,$contract))
        throw new InvalidArgumentException('visualizer_spatial_region_mesh');
    if(count($mesh['vertices'])!==count($mesh['geographic_vertices'])||
        count($mesh['vertices'])!==count($mesh['values']))
        throw new InvalidArgumentException('visualizer_spatial_region_vertices');
    $source=hash('sha256',cms_visualizer_dataset_bytes($mesh));$ecef=[];
    // Use the authoritative WGS84 conversion, not the renderer's ellipsoid
    // or an approximate lat/lon projection. Empty meshes remain empty.
    foreach(array_chunk($mesh['geographic_vertices'],64) as $batch) {
        $requests=array_map(static fn($v)=>['ellipsoid'=>'WGS84','latitude'=>$v['latitude'],
            'longitude'=>$v['longitude'],'height_m'=>$v['height_m']],$batch);
        foreach(cms_core_api_read_many('block.position.geodetic_to_ecef',$requests,$context) as $r)
            $ecef[]=$r['vector_m'];
    }
    $faces=[];
    foreach($mesh['faces'] as $i=>$f) {
        // Preserve the same face identity used by the existing SVG surface.
        // Fixed color is display-only, not an elevation/illumination result.
        $faces[]=['id'=>'face-'.$i,'a'=>$f['a'],'b'=>$f['b'],'c'=>$f['c'],'color'=>'#668b63'];
    }
    $result=[];
    foreach(['local-ENU-m'=>$mesh['vertices'],'WGS84-ECEF-m'=>$ecef] as $frame=>$vertices) {
        $result[$frame]=cms_visualizer_spatial_surface(['frame'=>$frame,'source_sha256'=>$source,
            'vertices'=>$vertices,'faces'=>$faces],$frame);
    }
    return ['source_sha256'=>$source,'origin'=>$mesh['origin'],'state'=>$mesh['state'],'surfaces'=>$result];
}
