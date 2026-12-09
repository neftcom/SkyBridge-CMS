<?php
// SPDX-License-Identifier: MIT
// Shared presentation adapter. Astronomy supplies physical solar directions;
// Position supplies the sampled terrain-ray states. No new shadow kernel,
// interpolated obstruction, data download or browser-supplied terrain.
require_once __DIR__.'/sky-projection.php';
require_once __DIR__.'/table.php';

function cms_visualizer_sky_section_epoch(array $input,string $raw): int {
    $start=$input['start_utc'];$end=$input['end_utc'];$step=$input['step_seconds'];
    if($step<1||$end<=$start)throw new InvalidArgumentException('visualizer_section_time');
    if($raw==='')return $start+intdiv(intdiv($end-$start,2),$step)*$step;
    if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}(?::[0-9]{2})?$/D',$raw))
        throw new InvalidArgumentException('visualizer_section_time');
    if(strlen($raw)===16)$raw.=':00';
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s',$raw,new DateTimeZone('UTC'));
    if(!$date||$date->format('Y-m-d\TH:i:s')!==$raw)
        throw new InvalidArgumentException('visualizer_section_time');
    $utc=$date->getTimestamp();
    if($utc<$start||$utc>=$end||(($utc-$start)%$step!==0&&$utc!==$end-1))
        throw new InvalidArgumentException('visualizer_section_time');
    return $utc;
}

function cms_visualizer_sky_tile_region(array $tile): array {
    $g=$tile['grid'];$rows=count($g['values_m']);$columns=count($g['values_m'][0]);
    $region=array_intersect_key($g,array_fill_keys(['latitude_south','longitude_west','latitude_step','longitude_step'],true));
    return ['region'=>$region+compact('rows','columns'),'anchor_longitude'=>$g['longitude_west'],
        'window_rows'=>$rows,'window_columns'=>$columns,'tiles'=>[['index'=>0,'terrain'=>$tile]]];
}

// Bind only adjacent, opposite known states. Contact and unknown states
// remain separate; a bracket is NOT a located continuous shadow contour.
function cms_visualizer_sky_section_boundaries(array $rows): array {
    $out=[];$previous=null;
    foreach($rows as $row) {
        if($previous!==null&&in_array($previous['solar_state'],['sampled-clear','sampled-obstructed'],true)&&
            in_array($row['solar_state'],['sampled-clear','sampled-obstructed'],true)&&
            $previous['solar_state']!==$row['solar_state'])
            $out[]=['from_m'=>$previous['distance_m'],'to_m'=>$row['distance_m'],
                'from_state'=>$previous['solar_state'],'to_state'=>$row['solar_state']];
        $previous=$row;
    }
    return $out;
}

function cms_visualizer_sky_section_solar(array $section,?array $tile,array $distances,int $utc,
    CmsCoreApiContext $context,?array $regional=null): array {
    $ephemeris=cms_core_api_call('block.astronomy.equatorial_sample',['utc'=>$utc,'bodies'=>['sun']],$context,1);
    return cms_visualizer_sky_section_solar_projection($section,$tile,$distances,$ephemeris,$context,$regional);
}

// The ephemeris is a trusted typed result, not a second request interface.
// One equatorial sample supplies all exact topocentric directions.
function cms_visualizer_sky_section_solar_projection(array $section,?array $tile,array $distances,
    array $ephemeris,CmsCoreApiContext $context,?array $regional=null): array {
    if(($tile===null)===($regional===null))throw new InvalidArgumentException('visualizer_section_source');
    if(!array_is_list($section)||!$section||count($section)>33||count($ephemeris['positions'])!==1||
        $ephemeris['positions'][0]['body']!=='sun')throw new InvalidArgumentException('visualizer_section_solar');
    $sun=$ephemeris['positions'][0];$direction=['id'=>'sun','right_ascension_degrees'=>$sun['right_ascension_degrees'],
        'declination_degrees'=>$sun['declination_degrees'],'distance_km'=>$sun['distance_km']];
    $requests=[];$indices=[];$rows=[];
    foreach($section as $i=>$row) {
        $rows[]=$row+['solar_state'=>'unknown','solar_altitude_degrees'=>null,'solar_azimuth_degrees'=>null,
            'maximum_sampled_altitude_degrees'=>null,'sampled_clearance_degrees'=>null,'peak_distance_m'=>null,
            'available_samples'=>0];
        if($row['state']!=='ok'||$row['height_m']===null||abs((float)$row['latitude'])===90.0)continue;
        // The same 1 cm ground offset as the native terrain shadow API.
        $height=(float)$row['height_m']+0.01;
        if($height>100000||$height< -10000)continue;
        $observer=['latitude'=>$row['latitude'],'longitude'=>$row['longitude'],'height_m'=>sprintf('%.17H',$height)];
        $requests[]=['observer'=>$observer,'mode'=>'topocentric-geometric',
            'gast_degrees'=>$ephemeris['gast_degrees'],'directions'=>[$direction]];
        $indices[]=$i;
    }
    $queries=[];
    if($requests)foreach(cms_core_api_read_many('block.astronomy.local_directions',$requests,$context) as $j=>$r) {
        $i=$indices[$j];$d=$r['directions'][0];$observer=$requests[$j]['observer'];
        if($r['observer']!==$observer||$d['id']!=='sun')throw new LogicException('Section solar direction identity.');
        $rows[$i]['solar_altitude_degrees']=$d['altitude_degrees'];
        $rows[$i]['solar_azimuth_degrees']=$d['azimuth_degrees'];
        if($d['azimuth_degrees']!==null)
            $queries[]=['id'=>$i,'observer'=>$observer,'azimuth_degrees'=>$d['azimuth_degrees'],
                'altitude_degrees'=>$d['altitude_degrees']];
    }
    $region=$regional??cms_visualizer_sky_tile_region($tile);
    $reference=null;
    // The native API owns validation, finite radial coverage and obstruction
    // classification. Split only its per-call batch budget, never samples.
    foreach($queries?array_chunk($queries,32):[[]] as $batch) {
        $reply=cms_core_api_call('block.position.terrain_region_ray_checks',$region+[
            'queries'=>$batch,'distances_m'=>$distances],$context,1);
        if($reference!==null&&$reply['references']!==$reference)throw new LogicException('Section terrain reference changed.');
        $reference=$reply['references'];
        $expected=array_column($batch,null,'id');
        if(count($reply['queries'])!==count($expected))throw new LogicException('Section solar ray count.');
        foreach($reply['queries'] as $ray) {
            $i=$ray['id'];$q=$expected[$i]??null;
            if($q===null||array_intersect_key($ray,$q)!==$q||
                !in_array($ray['state'],['sampled-clear','sampled-obstructed','sampled-contact','unknown'],true))
                throw new LogicException('Section solar ray identity.');
            unset($expected[$i]);
            $rows[$i]['solar_state']=$ray['state'];
            foreach(['maximum_sampled_altitude_degrees','sampled_clearance_degrees','peak_distance_m','available_samples'] as $key)
                $rows[$i][$key]=$ray[$key];
        }
    }
    $result=['algorithm'=>'sampled-section-solar-centre-v1','coverage'=>'sampled-terrain-rays-only',
        'utc'=>$ephemeris['utc'],'engine'=>$ephemeris['engine'],'references'=>$reference,
        'section_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($section)),
        'observer_offset_m'=>'0.01','distances_m'=>$distances,'rows'=>$rows,
        'boundaries'=>cms_visualizer_sky_section_boundaries($rows)];
    return $result+['result_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($result))];
}

// Overlay existing measured heights, never extrapolate across absent DEM.
function cms_visualizer_sky_section_solar_chart(array $solar,array $labels): ?array {
    $columns=[['id'=>'distance','label'=>$labels['distance'],'kind'=>'number'],
        ['id'=>'height','label'=>$labels['height'],'kind'=>'number']];
    $colors=['sampled-clear'=>'#c88a16','sampled-obstructed'=>'#465c91','sampled-contact'=>'#a761a5','unknown'=>'#89919c'];
    $series=[['column'=>'height','color'=>'#66815c']];
    foreach($colors as $state=>$color) {
        $columns[]=['id'=>$state,'label'=>$labels[$state],'kind'=>'number'];
        $series[]=['column'=>$state,'color'=>$color];
    }
    $rows=[];$heights=[];$xs=[];
    foreach($solar['rows'] as $r) {
        $height=$r['height_m'];$xs[]=$r['distance_m'];if($height!==null)$heights[]=(float)$height;
        $row=[$r['distance_m'],$height];
        foreach($colors as $state=>$color)$row[]=$r['solar_state']===$state?$height:null;
        $rows[]=$row;
    }
    if(!$heights||count($xs)<2)return null;
    $lo=min($heights);$hi=max($heights);
    if($lo===$hi){$pad=max(1.0,abs($lo)*0.01);$lo-=$pad;$hi+=$pad;}
    return cms_visualizer_chart_scene(['dataset'=>['format'=>1,'columns'=>$columns,'rows'=>$rows],
        'kind'=>'line','x_column'=>'distance','series'=>$series,'width'=>960,'height'=>420,
        'title'=>$labels['title'],'description'=>$labels['description'],'axis_color'=>'#243642',
        'x_bounds'=>['min'=>$xs[0],'max'=>$xs[count($xs)-1]],
        'y_bounds'=>['min'=>sprintf('%.17H',$lo),'max'=>sprintf('%.17H',$hi)],'ticks'=>4],true);
}
