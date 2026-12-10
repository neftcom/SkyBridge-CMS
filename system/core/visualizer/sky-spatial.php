<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/spatial-model.php';
require_once __DIR__.'/sky-timeline.php';
require_once __DIR__.'/sky-reference.php';
require_once __DIR__.'/terrain-frames.php';
// Construct a display sphere at one fixed observer. Angles, distances and
// directions come from the typed astronomy result; radius is display-only.
function cms_visualizer_spatial_sky_vectors(array $angles,string $radius,?CmsCoreApiContext $context): array {
    $out=[];
    foreach(array_chunk($angles,64) as $batch) {
        $inputs=array_map(static fn($v)=>['longitude'=>sprintf('%.17H',90.0-(float)$v[0]),
            'latitude'=>sprintf('%.17H',(float)$v[1]),'radius'=>$radius],$batch);
        foreach(cms_core_api_read_many('block.geometry.spherical_to_cartesian',$inputs,$context) as $row)
            $out[]=$row['vector'];
    }
    return $out;
}
function cms_visualizer_spatial_sky_ecef(array $vectors,array $observer,?CmsCoreApiContext $context): array {
    $out=[];
    foreach(array_chunk($vectors,64) as $batch) {
        $in=array_map(static fn($v)=>['ellipsoid'=>'WGS84','latitude_origin'=>$observer['latitude'],
            'longitude_origin'=>$observer['longitude'],'height_origin_m'=>$observer['height_m'],
            'direction'=>'enu_to_ecef','vector_m'=>$v],$batch);
        foreach(cms_core_api_read_many('block.position.local_frame',$in,$context) as $r) $out[]=$r['vector_m'];
    }
    return $out;
}
function cms_visualizer_spatial_sky(array $track,?array $profile,array $options,array $labels,string $radius,
    ?CmsCoreApiContext $context=null,?array &$fallbackOut=null,bool $includeReference=false,?array $terrain=null,?array $section=null): array {
    // Reuse full typed validation, horizon identity and existing SVG fallback.
    $fallback=cms_visualizer_sky_timeline($track,$profile,$options,$labels,$context);
    $fallbackOut=$fallback;
    $sphereRadius=cms_visualizer_sky_number($radius,1000,10000000);
    $radius=sprintf('%.17H',$sphereRadius);$observer=$track['observer'];
    $rows=[];$pointStyles=[];$paths=[];$pathStyles=[];$samples=[];$groups=[];
    $point=static function(?string $layer,string $id,array $v,bool $marker,string $label,string $color,int $size,bool $timed=false)
        use(&$rows,&$pointStyles,&$groups):string {
        if($layer!==null)$groups[$layer][]=$id;
        $rows[]=[$id,...$v];$pointStyles[]=compact('id','marker','label','color','size','timed');return $id;
    };
    $path=static function(string $layer,string $id,array $ids,string $color,int $width)use(&$paths,&$pathStyles,&$groups):void {
        if(count($ids)<2)return;
        $groups[$layer][]=$id;
        $paths[]=['id'=>$id,'points'=>$ids];$pathStyles[]=compact('id','color','width');
    };
    // Two vertical great circles and the geometric horizon, not arbitrary
    // extra planet samples. All ring nodes are nonselectable auxiliaries.
    foreach(['horizon','meridian','east-west'] as $name) {
        $angles=[];
        foreach(range(0,350,10) as $a) {
            if($name==='horizon') $angles[]=[$a,0];
            else {
                $alt=$a<=90?$a:($a<=270?180-$a:$a-360);
                $az=$name==='meridian'?0:90;
                if($a>90&&$a<270)$az+=180;
                $angles[]=[$az,$alt];
            }
        }
        $ids=[];
        foreach(cms_visualizer_spatial_sky_vectors($angles,$radius,$context) as $i=>$v)
            $ids[]=$point('horizon','grid-'.$name.'-'.$i,$v,false,'','#9daab9',2);
        $ids[]=$ids[0];$path('horizon','grid-'.$name,$ids,$name==='horizon'?'#65c5de':'#72879e',$name==='horizon'?3:1);
    }
    $point(null,'observer',['0','0','0'],true,'','#f5e7cc',8);
    $cardinals=cms_visualizer_spatial_sky_vectors([[0,0],[90,0],[180,0],[270,0]],$radius,$context);
    foreach($cardinals as $i=>$v) $point('horizon','cardinal-'.$i,$v,true,$options['cardinal_labels'][$i],'#e8e8dc',5);
    $terrainCount=0;
    if($profile!==null) {
        // The existing horizon helper already splits incomplete and distant
        // samples and never bridges the 0/360 seam without coverage.
        $runs=[];$run=[];
        foreach(cms_visualizer_sky_horizon($profile,$observer,(float)$options['maximum_horizon_gap_degrees']) as $row) {
            if($row['altitude_degrees']===null) {if($run)$runs[]=$run;$run=[];continue;}
            $run[]=[$row['azimuth_degrees'],$row['altitude_degrees']];
        }
        if($run)$runs[]=$run;
        foreach($runs as $j=>$angles) {
            $ids=[];
            foreach(cms_visualizer_spatial_sky_vectors($angles,$radius,$context) as $i=>$v) {
                ++$terrainCount;$ids[]=$point('terrain','terrain-horizon-'.$j.'-'.$i,$v,false,'','#cd9254',2);
            }
            $path('terrain','terrain-horizon-run-'.$j,$ids,'#cd9254',3);
        }
    }
    $references=null;$sharedObjects=[];
    if($includeReference) {
        $references=cms_visualizer_sky_reference_rings($observer,$track['start_utc'],$radius,$context);
        foreach($references['rings'] as $name=>$ring) {
            $ids=[];
            foreach($ring['vectors'] as $i=>$v) {
                $marker=$name==='ecliptic'&&$i%3===0;
                $id='reference-'.$name.'-'.$i;
                $ids[]=$point($name,$id,$v,$marker,$marker?'λ '.($i*10).'°':'',$ring['color'],$marker?5:2);
                if($marker)$sharedObjects[]=$id;
            }
            $ids[]=$ids[0];$id='reference-'.$name;
            $path($name,$id,$ids,$ring['color'],2);$sharedObjects[]=$id;
        }
    }
    $styles=array_column($options['series'],null,'id');
    foreach($track['tracks'] as $j=>$series) {
        $style=$styles[$series['id']];$ids=[];
        foreach($series['samples'] as $i=>$sample) {
            $u=cms_visualizer_spatial_vector($sample['enu_unit']);$v=array_map('floatval',$u);
            if(abs(hypot(hypot($v[0],$v[1]),$v[2])-1)>1e-8)
                throw new InvalidArgumentException('visualizer_spatial_sky_unit');
            $id='sky-point-'.$j.'-'.$i;
            $ids[]=$point('bodies',$id,array_map(static fn($x)=>sprintf('%.17H',$x*$sphereRadius),$v),true,$style['label'],$style['color'],5,true);
            $samples[]=['object_id'=>$id,'body'=>$series['id'],'epoch'=>$sample['utc'],'altitude_degrees'=>$sample['altitude_degrees'],
                'azimuth_degrees'=>$sample['azimuth_degrees'],'distance_km'=>$sample['distance_km']];
        }
        $path('tracks','sky-track-'.$j,$ids,$style['color'],2);
    }
    if($section!==null) {
        if($profile===null||count($section)>33)throw new InvalidArgumentException('visualizer_sky_section');
        $geo=[];$indices=[];
        foreach($section as $i=>$row) if($row['state']==='ok'&&$row['height_m']!==null) {
            $geo[]=['ellipsoid'=>'WGS84','latitude'=>$row['latitude'],'longitude'=>$row['longitude'],'height_m'=>$row['height_m']];
            $indices[]=$i;
        }
        $vectors=[];
        if($geo) {
            $ecef=cms_core_api_read_many('block.position.geodetic_to_ecef',$geo,$context);
            $localInputs=array_map(static fn($r)=>['ellipsoid'=>'WGS84',
                'latitude_origin'=>$observer['latitude'],'longitude_origin'=>$observer['longitude'],
                'height_origin_m'=>$observer['height_m'],'direction'=>'ecef_to_enu','vector_m'=>$r['vector_m']],$ecef);
            foreach(cms_core_api_read_many('block.position.local_frame',$localInputs,$context) as $j=>$localFrame)
                $vectors[$indices[$j]]=$localFrame['vector_m'];
        }
        $run=[];$runId=0;
        $flush=static function()use(&$run,&$runId,&$sharedObjects,$path):void {
            if(count($run)>1){$id='terrain-section-'.$runId++;$path('terrain',$id,$run,'#32c6d9',4);$sharedObjects[]=$id;}
            $run=[];
        };
        foreach($section as $i=>$row) {
            if(!isset($vectors[$i])){$flush();continue;}
            $run[]=$point('terrain','section-point-'.$i,$vectors[$i],false,'','#32c6d9',2);
        }
        $flush();
    }
    $cols=[];foreach(['id','x','y','z'] as $key)$cols[]=['id'=>$key,'label'=>$key,'kind'=>$key==='id'?'text':'number'];
    $local=['format'=>1,'columns'=>$cols,'rows'=>$rows];$earth=$local;$earth['rows']=[];
    $vectors=array_map(static fn($row)=>array_slice($row,1),$rows);
    $ecef=cms_visualizer_spatial_sky_ecef($vectors,$observer,$context);
    foreach($rows as $i=>$row)$earth['rows'][]=[$row[0],...$ecef[$i]];
    $camera=['position'=>array_map(static fn($x)=>sprintf('%.17H',$x*$sphereRadius),[1.6,-2.2,2.4]),
        'target'=>['0','0','0'],'up'=>['0','0','1']];
    [$eye,$target]=cms_visualizer_spatial_sky_ecef([$camera['position'],$camera['target']],$observer,$context);
    $up=cms_core_api_call('block.position.local_vectors',['latitude_origin'=>$observer['latitude'],
        'longitude_origin'=>$observer['longitude'],'direction'=>'enu_to_ecef','vectors'=>[['0','0','1']]],$context,1)['vectors'][0];
    $appearance=['points'=>$pointStyles,'paths'=>$pathStyles];
    $surfaces=null;$terrainReceipt=null;
    if($terrain!==null) {
        if($profile===null||!is_string($terrain['dataset_sha256']??null)||
            !preg_match('/^[a-f0-9]{64}$/D',$terrain['dataset_sha256']))
            throw new InvalidArgumentException('visualizer_sky_surface_source');
        $mesh=$terrain['mesh'];
        if(count($mesh['faces'])>1000)throw new InvalidArgumentException('visualizer_sky_surface_budget');
        foreach(['latitude','longitude','height_m'] as $key)
            if((float)$mesh['origin'][$key] !== (float)$observer[$key])
                throw new InvalidArgumentException('visualizer_sky_surface_origin');
        $surfaces=cms_visualizer_spatial_region_surfaces($mesh,$context);
        $terrainReceipt=['dataset_sha256'=>$terrain['dataset_sha256'],'source_sha256'=>$surfaces['source_sha256'],
            'state'=>$mesh['viewport_state']??$mesh['state'],'stride'=>$mesh['stride'],'faces'=>count($mesh['faces']),
            'represented_cells'=>$mesh['represented_viewport_cells']??$mesh['represented_cells'],
            'omitted_cells'=>$mesh['omitted_viewport_cells']??$mesh['omitted_cells']];
        foreach($surfaces['surfaces']['local-ENU-m']['faces'] as $f) {
            $sharedObjects[]=$f['id'];$groups['terrain'][]=$f['id'];
        }
    }
    $observation=['format'=>1,'observer'=>$observer,'engine'=>$track['engine'],'mode'=>$track['mode'],
        'track_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($track)),
        'terrain_sha256'=>$profile===null?null:hash('sha256',cms_visualizer_dataset_bytes($profile)),
        'display_radius_m'=>$radius,'scale'=>'directions-not-physical-distances'];
    if($references!==null)$observation['reference_rings']=$references['receipt'];
    if($terrainReceipt!==null)$observation['terrain_surface']=$terrainReceipt;
    if($section!==null)$observation['section_sha256']=hash('sha256',cms_visualizer_dataset_bytes($section));
    $observationHash=hash('sha256',cms_visualizer_dataset_bytes($observation));
    $layerSet=['format'=>1,'source_sha256'=>$observationHash,'groups'=>[]];
    foreach($groups as $id=>$objects)$layerSet['groups'][]=compact('id','objects');
    $c=cms_visualizer_spatial_spatial($earth,'WGS84-ECEF-m',['position'=>$eye,'target'=>$target,'up'=>$up],$paths,
        $surfaces['surfaces']['WGS84-ECEF-m']??null,$appearance,$layerSet+['frame'=>'WGS84-ECEF-m']);
    $t=cms_visualizer_spatial_spatial($local,'local-ENU-m',$camera,$paths,
        $surfaces['surfaces']['local-ENU-m']??null,$appearance,$layerSet+['frame'=>'local-ENU-m']);
    $projection=cms_visualizer_sky_altitude_input($track,$options['series'],$labels);
    $chart=cms_visualizer_spatial_chart($projection['input']);
    $models=[$c,$t,$chart];$panels=cms_visualizer_spatial_panels($models);
    $digests=array_column($panels,'scene_sha256');$groups=[];$time=[];
    $chartIds=[];foreach($fallback['altitude']['links'] as $l)$chartIds[$l['column']][$l['row']]=$l['object_id'];
    $epochs=array_flip($projection['epochs']);
    foreach($samples as $sample) {
        $epoch=$sample['epoch'];$id=$sample['object_id'];$members=[];
        $ids=[$id,$id,$chartIds[$sample['body']][$epochs[$epoch]]??null];
        foreach($ids as $i=>$object) if($object!==null) {
            $members[]=['panel'=>$i,'scene_sha256'=>$digests[$i],'object_id'=>$object];
            $time[]=['panel'=>$i,'scene_sha256'=>$digests[$i],'object_id'=>$object,'epoch'=>$epoch];
        }
        $groups[]=['key'=>$id,'members'=>$members];
    }
    foreach($sharedObjects as $id)$groups[]=['key'=>$id,'members'=>[
        ['panel'=>0,'scene_sha256'=>$digests[0],'object_id'=>$id],
        ['panel'=>1,'scene_sha256'=>$digests[1],'object_id'=>$id]]];
    return ['earth'=>$c,'local'=>$t,'chart'=>$chart,'observation'=>$observation,'samples'=>$samples,
        'legend'=>$options['series'],'terrain_points'=>$terrainCount,
        'binding'=>cms_visualizer_spatial_binding($models,$groups,$observationHash),
        'timeline'=>cms_visualizer_timeline_model($panels,$projection['epochs'],$time)];
}
