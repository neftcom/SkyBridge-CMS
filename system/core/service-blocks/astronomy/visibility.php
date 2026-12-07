<?php
// SPDX-License-Identifier: MIT
function cms_astronomy_visibility_options(array $in): array {
    cms_astronomy_targets($in['bodies']);
    $alt=cms_astronomy_threshold_text($in['minimum_altitude_degrees']);
    $sun=cms_astronomy_threshold_text($in['maximum_solar_altitude_degrees']);
    $sep=cms_astronomy_window_angle($in['minimum_solar_separation_degrees']);
    if($sep>180.0) throw new CmsAstronomyInput('visibility_separation');
    $targets=$in['bodies'];$bodies=$targets;if(!in_array('sun',$bodies,true)) $bodies[]='sun';
    return compact('alt','sun','sep','targets','bodies');
}
function cms_astronomy_visibility_sample(array $in): array {
    cms_astronomy_utc($in['utc']);
    $opts=cms_astronomy_visibility_options($in);
    $prepared=cms_astronomy_observer_request(array_replace($in,['bodies'=>$opts['bodies']]));
    return cms_astronomy_visibility_at(new CmsAstronomyCandidate(),$in,$opts,$prepared);
}
function cms_astronomy_visibility_at(CmsAstronomyCandidate $provider,array $in,array $opts,array $prepared): array {
    ['alt'=>$alt,'sun'=>$sun,'sep'=>$sep,'targets'=>$targets,'bodies'=>$bodies]=$opts;
    $sample=cms_astronomy_observer_sample($provider,array_replace($in,['bodies'=>$bodies]),$prepared);
    $local=array_column($sample['local']['directions'],null,'id');
    $sunDir=$local['sun'];$sunAltitude=(float)$sunDir['altitude_degrees'];
    $metrics=cms_core_api_read_many('block.geometry.vector_metrics',array_map(
        static fn($id)=>['a'=>$local[$id]['enu_unit'],'b'=>$sunDir['enu_unit']],$targets));
    $out=[];
    foreach($targets as $i=>$id) {
        $row=$local[$id];$distance=$metrics[$i]['angle_degrees'];
        if($distance===null) throw new CmsAstronomyUnavailable('visibility_direction');
        $altitude=(float)$row['altitude_degrees'];$above=$altitude>=$alt;$dark=$sunAltitude<=$sun;$separated=(float)$distance>=$sep;
        $out[]=$row+['solar_separation_degrees'=>$distance,'above_altitude_threshold'=>$above,
            'sun_below_threshold'=>$dark,'meets_separation_threshold'=>$separated,'passes_geometry_filter'=>$above&&$dark&&$separated];
    }
    return ['engine'=>$sample['engine'],'utc'=>$in['utc'],'mode'=>$in['mode'],'observer'=>$in['observer'],
        'jd_tt'=>$sample['jd_tt'],'jd_ut1'=>$sample['jd_ut1'],'gast_degrees'=>$sample['gast_degrees'],
        'algorithm'=>'geometric-visibility-filter-v1','solar_altitude_degrees'=>$sunDir['altitude_degrees'],
        'minimum_altitude_degrees'=>cms_astronomy_decimal($alt),'maximum_solar_altitude_degrees'=>cms_astronomy_decimal($sun),
        'minimum_solar_separation_degrees'=>cms_astronomy_decimal($sep),'directions'=>$out];
}


// Shared one-second bracket refinement. This finds a transition in a
// bracket with opposite endpoint states; it does not prove uniqueness.
function cms_astronomy_state_bracket(int $lo,int $hi,bool $initial,callable $read): array {
    while($hi-$lo>1) {
        $mid=$lo+intdiv($hi-$lo,2);
        if($read($mid)===$initial) $lo=$mid;else $hi=$mid;
    }
    return [$lo,$hi];
}
function cms_astronomy_state_window_bounds(int $start,int $end,int $step): void {
    cms_astronomy_utc($start);cms_astronomy_utc($end);
    if($end<=$start||$end-$start>31*86400||$step<1||$step>21600||
        (int)ceil(($end-$start-1)/$step)+1>512) throw new CmsAstronomyInput('sampled_state_window_budget');
}
// One coarse time grid for the two bounded search kernels.
function cms_astronomy_coarse_epochs(int $start,int $end,int $step): array {
    $times=[$start];
    while(end($times)<$end-1) $times[]=min($end-1,end($times)+$step);
    return $times;
}
// A bounded sampled reconstruction of boolean states at ordinary UTC
// integer seconds. All targets share each physical sample. A short
// same-side event or multiple transitions between samples may be missed.
// Additional epochs are trusted internal seeds, not user-supplied callbacks.
function cms_astronomy_state_windows(int $start,int $end,int $step,array $ids,callable $sample,array $additional=[]): array {
    cms_astronomy_state_window_bounds($start,$end,$step);
    if(!$ids||count($ids)>16||count(array_unique($ids))!==count($ids))
        throw new CmsAstronomyInput('sampled_state_targets');
    $cache=[];
    $read=static function(int $t)use(&$cache,$sample,$ids):array {
        if(!array_key_exists($t,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $v=$sample($t);
            if(!is_array($v)||array_keys($v)!==$ids) throw new CmsAstronomyUnavailable('invalid_sampled_state');
            foreach($v as $state) if(!is_bool($state)) throw new CmsAstronomyUnavailable('invalid_sampled_state');
            $cache[$t]=$v;
        }
        return $cache[$t];
    };
    $times=cms_astronomy_coarse_epochs($start,$end,$step);$coarse=count($times);
    if(count($additional)>2048) throw new CmsAstronomyUnavailable('event_budget');
    foreach($additional as $utc) if(!is_int($utc)||$utc<$start||$utc>=$end)
        throw new CmsAstronomyUnavailable('invalid_seed_epoch');
    $times=array_values(array_unique(array_merge($times,$additional)));sort($times,SORT_NUMERIC);
    if(count($times)>2048) throw new CmsAstronomyUnavailable('event_budget');
    $left=$start;$before=$read($left);$out=[];$open=[];
    foreach($ids as $id) {
        $out[$id]=['id'=>$id,'initial_active'=>$before[$id],'final_active'=>$before[$id],
            'events'=>[],'intervals'=>[]];
        if($before[$id]) $open[$id]=['from_utc'=>$start,'start_bracket'=>[],'start_clipped'=>true];
    }
    for($i=1;$i<count($times);++$i) {
        $right=$times[$i];$after=$read($right);
        foreach($ids as $id) {
            if($before[$id]===$after[$id]) continue;
            [$lo,$hi]=cms_astronomy_state_bracket($left,$right,$before[$id],
                static fn(int $t):bool=>$read($t)[$id]);
            $active=$after[$id];
            $out[$id]['events'][]=['kind'=>$active?'enter':'leave','from_utc'=>$lo,'to_utc'=>$hi];
            if($active) $open[$id]=['from_utc'=>$hi,'start_bracket'=>[$lo,$hi],'start_clipped'=>false];
            else {
                if(!isset($open[$id])) throw new LogicException('sampled_state_interval');
                $out[$id]['intervals'][]=$open[$id]+['to_utc_exclusive'=>$hi,'end_bracket'=>[$lo,$hi],'end_clipped'=>false];
                unset($open[$id]);
            }
        }
        $left=$right;$before=$after;
    }
    foreach($ids as $id) {
        $out[$id]['final_active']=$before[$id];
        if(isset($open[$id])) $out[$id]['intervals'][]=$open[$id]+['to_utc_exclusive'=>$end,'end_bracket'=>[],'end_clipped'=>true];
    }
    return ['algorithm'=>'sampled-boolean-transitions-v1','coverage'=>'sampled-crossings-only',
        'start_utc'=>$start,'end_utc_exclusive'=>$end,'step_seconds'=>$step,'coarse_samples'=>$coarse,
        'evaluations'=>count($cache),'targets'=>array_values($out)];
}
function cms_astronomy_visibility_window(array $in): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    $opts=cms_astronomy_visibility_options($in);
    $prepared=cms_astronomy_observer_request(array_replace($in,['bodies'=>$opts['bodies']]));
    $provider=new CmsAstronomyCandidate();
    $scan=cms_astronomy_state_windows($start,$end,$step,$opts['targets'],
        static function(int $utc)use($provider,$in,$opts,$prepared):array {
            $r=cms_astronomy_visibility_at($provider,$in+['utc'=>$utc],$opts,$prepared);
            return array_column($r['directions'],'passes_geometry_filter','id');
        });
    return ['engine'=>$provider->angularIdentity(),'mode'=>$in['mode'],'observer'=>$in['observer'],
        'minimum_altitude_degrees'=>cms_astronomy_decimal($opts['alt']),
        'maximum_solar_altitude_degrees'=>cms_astronomy_decimal($opts['sun']),
        'minimum_solar_separation_degrees'=>cms_astronomy_decimal($opts['sep']),'scan'=>$scan];
}
