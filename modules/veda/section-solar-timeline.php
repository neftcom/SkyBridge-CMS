<?php
// SPDX-License-Identifier: MIT
// Compose the existing exact-epoch section adapter. Neither Veda nor the
// browser owns a terrain sampler, ephemeris or shadow intersection solver.
require_once __DIR__.'/terrain-solar.php';

function veda_section_solar_context(array $reviewed,array $model,int $bearing): ?array {
    $section=$reviewed['section']??null;$profile=$reviewed['profile']??null;
    $in=$reviewed['input']??[];$o=$model['observation']??[];
    $plan=$reviewed['terrain_plan_sha256']??null;$source=$reviewed['source']??[];
    $dataset=$source['region_sha256']??$source['dataset_sha256']??null;
    if(!is_array($section)||!array_is_list($section)||!$section||count($section)>33||
        !is_array($profile)||$bearing<0||$bearing>=180||$bearing%5!==0||
        ($in['mode']??null)!=='topocentric-geometric'||($o['mode']??null)!==$in['mode']||
        ($o['observer']??null)!==$in['observer']||
        $section!==cms_visualizer_sky_section($profile,$bearing)||
        ($o['terrain_sha256']??null)!==hash('sha256',cms_visualizer_dataset_bytes($profile))||
        ($o['section_sha256']??null)!==hash('sha256',cms_visualizer_dataset_bytes($section))||
        ($reviewed['terrain_navigation']['plan_sha256']??null)!==$plan||
        (isset($o['terrain_surface'])&&$o['terrain_surface']['dataset_sha256']!==$dataset))return null;
    $binding=$model['binding']['observation_sha256']??null;
    foreach([$plan,$dataset,$binding,$o['track_sha256']??null] as $digest)
        if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return null;
    $epochs=array_column($model['timeline']['frames']??[],'epoch');
    if(!$epochs||$epochs[0]!==$in['start_utc']||end($epochs)!==$in['end_utc']-1||$in['step_seconds']<1)return null;
    $last=null;
    foreach($epochs as $t){
        if(!is_int($t)||($last!==null&&($t<=$last||$t!==min($in['end_utc']-1,$last+$in['step_seconds']))))return null;
        $last=$t;
    }
    $points=[];$last=null;
    foreach($section as $i=>$row){
        if(!veda_solar_decimal($row['distance_m'],-500000,500000)||
            !veda_solar_decimal($row['latitude'],-90,90)||!veda_solar_decimal($row['longitude'],-180,180)||
            ($row['state']==='ok'?!veda_solar_decimal($row['height_m'],-10000,12000):$row['height_m']!==null)||
            ($last!==null&&(float)$row['distance_m']<=$last))return null;
        $last=(float)$row['distance_m'];
        $points[]=['point_id'=>$row['state']==='ok'?'section-point-'.$i:null]+$row;
    }
    return ['format'=>1,'plan_sha256'=>$plan,'dataset_sha256'=>$dataset,
        'terrain_sha256'=>$o['terrain_sha256'],'section_sha256'=>$o['section_sha256'],
        'track_sha256'=>$o['track_sha256'],'observation_sha256'=>$binding,'engine'=>$o['engine'],
        'bearing'=>$bearing,'epochs'=>$epochs,'points'=>$points,'state'=>'unavailable','distances_m'=>[],'frames'=>[]];
}
function veda_section_solar_budget(array $base,array $distances): bool {
    $count=count($base['points'])*count($base['epochs']);
    return $count>0&&$count<=2048&&count($distances)>0&&count($distances)<=128&&$count*count($distances)<=65536;
}
function veda_section_solar_frame(array $base,array $reply,array $references,array $distances,int $epoch): array {
    $hash=$reply['result_sha256']??null;$body=$reply;unset($body['result_sha256']);
    if(!is_string($hash)||$hash!==hash('sha256',cms_visualizer_dataset_bytes($body))||
        $reply['algorithm']!=='sampled-section-solar-centre-v1'||$reply['coverage']!=='sampled-terrain-rays-only'||
        $reply['utc']!==$epoch||$reply['engine']!==$base['engine']||
        $reply['section_sha256']!==$base['section_sha256']||$reply['references']!==$references||
        $reply['observer_offset_m']!=='0.01'||$reply['distances_m']!==$distances||
        !array_is_list($reply['rows'])||count($reply['rows'])!==count($base['points'])||
        $reply['boundaries']!==cms_visualizer_sky_section_boundaries($reply['rows']))
        throw new LogicException('Section solar frame receipt mismatch.');
    $rows=[];$boundaries=[];$previous=null;
    foreach($reply['rows'] as $i=>$row){
        $point=$base['points'][$i];$identity=$point;unset($identity['point_id']);
        if(array_intersect_key($row,$identity)!==$identity||
            !in_array($row['solar_state'],['sampled-clear','sampled-obstructed','sampled-contact','unknown'],true)||
            ($point['point_id']===null&&$row['solar_state']!=='unknown')||
            !is_int($row['available_samples'])||$row['available_samples']<0||$row['available_samples']>count($distances))
            throw new LogicException('Section solar row mismatch.');
        foreach(['solar_altitude_degrees'=>[-90,90],'solar_azimuth_degrees'=>[0,360],
            'maximum_sampled_altitude_degrees'=>[-90,90],'sampled_clearance_degrees'=>[-180,180],
            'peak_distance_m'=>[1,500000]] as $key=>[$lo,$hi])
            if($row[$key]!==null&&!veda_solar_decimal($row[$key],$lo,$hi))
                throw new LogicException('Section solar sample range.');
        $state=$row['solar_state'];
        if($point['point_id']===null&&($row['solar_altitude_degrees']!==null||$row['solar_azimuth_degrees']!==null||
            $row['maximum_sampled_altitude_degrees']!==null||$row['sampled_clearance_degrees']!==null||
            $row['peak_distance_m']!==null||$row['available_samples']!==0))
            throw new LogicException('Section solar missing terrain received values.');
        if($state!=='unknown'&&($row['solar_altitude_degrees']===null||$row['solar_azimuth_degrees']===null||
            $row['sampled_clearance_degrees']===null||$row['maximum_sampled_altitude_degrees']===null||
            $row['available_samples']<1))throw new LogicException('Section solar missing ray evidence.');
        if(in_array($state,['sampled-clear','sampled-contact'],true)&&$row['available_samples']!==count($distances))
            throw new LogicException('Section solar incomplete clear ray.');
        if($previous!==null&&in_array($previous,['sampled-clear','sampled-obstructed'],true)&&
            in_array($state,['sampled-clear','sampled-obstructed'],true)&&$previous!==$state)$boundaries[]=[$i-1,$i];
        $previous=$state;$rows[]=array_intersect_key($row,array_fill_keys(['solar_state','solar_altitude_degrees',
            'solar_azimuth_degrees','maximum_sampled_altitude_degrees','sampled_clearance_degrees','peak_distance_m','available_samples'],true));
    }
    return ['epoch'=>$epoch,'result_sha256'=>$hash,'rows'=>$rows,'boundaries'=>$boundaries];
}
// Reconstruct the original ordered numerical reply from the current
// admitted section and compact cached samples. The original source SHA-256
// must match, even though no raw observer/section positions were retained.
function veda_section_solar_cached_reply(array $base,array $part,array $references,array $distances,int $epoch): array {
    if(!cms_block_dataset_keys($part,['epoch','result_sha256','rows','boundaries'])||
        $part['epoch']!==$epoch||!is_array($part['rows'])||!array_is_list($part['rows'])||
        count($part['rows'])!==count($base['points']))throw new LogicException('Cached section frame shape.');
    $rows=[];
    $fields=['solar_state','solar_altitude_degrees','solar_azimuth_degrees','maximum_sampled_altitude_degrees',
        'sampled_clearance_degrees','peak_distance_m','available_samples'];
    foreach($base['points'] as $i=>$point){
        unset($point['point_id']);$sample=$part['rows'][$i];
        if(!is_array($sample)||array_keys($sample)!==$fields)throw new LogicException('Cached section row shape.');
        $rows[]=$point+$sample;
    }
    $body=['algorithm'=>'sampled-section-solar-centre-v1','coverage'=>'sampled-terrain-rays-only',
        'utc'=>$epoch,'engine'=>$base['engine'],'references'=>$references,'section_sha256'=>$base['section_sha256'],
        'observer_offset_m'=>'0.01','distances_m'=>$distances,'rows'=>$rows,
        'boundaries'=>cms_visualizer_sky_section_boundaries($rows)];
    return $body+['result_sha256'=>$part['result_sha256']];
}
function veda_observer_section_solar(PDO $db,array $reviewed,array $model,string $radius,int $now,int $bearing): ?array {
    $base=veda_section_solar_context($reviewed,$model,$bearing);if($base===null)return null;
    $distances=cms_visualizer_sky_terrain_grid($radius)['distances_m'];
    if(!veda_section_solar_budget($base,$distances))return array_replace($base,['state'=>'budget']);
    $anchor=$reviewed['section_solar']??null;
    // The existing reviewed anchor supplies the exact source reference
    // list; do not mix independently selected or unreviewed sources.
    if(!is_array($anchor)||!in_array($anchor['utc'],$base['epochs'],true))return $base;
    try{
        return cms_transaction($db,static function(PDO $db)use($base,$reviewed,$radius,$now,$anchor,$distances):array {
            $point=array_intersect_key($reviewed['input']['observer'],array_fill_keys(['latitude','longitude'],true));
            $plan=cms_geodata_observer_terrain_plan_inside($db,$point,$radius,$now);$source=$plan['source'];
            if($source===null||$plan['plan_sha256']!==$base['plan_sha256']||
                $plan['catalogue_sha256']!==$reviewed['source']['catalogue_sha256']||
                ($source['region_sha256']??$source['dataset_sha256'])!==$base['dataset_sha256'])return $base;
            $spec=$plan['regional']??cms_visualizer_sky_tile_region($plan['tile']);
            if(array_intersect_key($spec,array_fill_keys(['region','anchor_longitude','window_rows','window_columns'],true))!==
                $reviewed['terrain_navigation']['spec'])return $base;
            $ctx=CmsCoreApiContext::session($db);$frames=[];$stats=veda_solar_cache_stats();
            $cache=veda_solar_cache_scope($db,$base,$plan,$spec,$anchor['references'],$now);
            foreach($base['epochs'] as $epoch){
                if(PHP_SAPI!=='cli'&&time()>=$source['valid_until'])return $base;
                $validate=static fn(array $reply):array=>veda_section_solar_frame($base,$reply,$anchor['references'],$distances,$epoch);
                if($epoch===$anchor['utc']){$frames[]=$validate($anchor);continue;}
                $query=['operation'=>'section-solar-centre','version'=>1,'section_sha256'=>$base['section_sha256'],
                    'utc'=>$epoch,'distances_m'=>$distances];
                $frames[]=veda_solar_cache_resolve($cache,$query,static fn()=>cms_visualizer_sky_section_solar(
                    $reviewed['section'],$plan['tile'],$distances,$epoch,$ctx,$plan['regional']),$validate,$stats,
                    static fn(array $part):array=>$part,
                    static fn(array $part):array=>veda_section_solar_cached_reply($base,$part,$anchor['references'],$distances,$epoch));
            }
            if(PHP_SAPI!=='cli'&&time()>=$source['valid_until'])return $base;
            return array_replace($base,['state'=>'ready','distances_m'=>$distances,'frames'=>$frames,'cache'=>$stats]);
        });
    }catch(Throwable $e){error_log('Veda section solar timeline unavailable: '.get_class($e));return $base;}
}
