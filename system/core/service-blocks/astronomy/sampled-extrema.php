<?php
// SPDX-License-Identifier: MIT

// Refine one detected sampled minimum. Keep the known best sample in each
// grid; this is a heuristic local search, not a proof of unimodality.
// Multiple observed valleys and plateaus are explicit stopping states.
function cms_astronomy_extrema_refine(array $times,array $row,string $id,callable $read): array {
    $lo=$times[$row['left_index']];$hi=$times[$row['right_index']];
    $first=$times[$row['first_index']];$last=$times[$row['last_index']];$value=$row['value'];
    $coarseLo=$lo;$coarseHi=$hi;$state='neighboring-seconds';
    while(true) {
        if($first!==$last) {$state='sampled-plateau';break;}
        if($first-$lo<=1&&$hi-$first<=1) break;
        $grid=array_values(array_unique([$lo,$lo+intdiv($first-$lo,2),$first,$first+intdiv($hi-$first,2),$hi]));
        $values=[];foreach($grid as $utc) $values[]=$read($utc)[$id];
        $ext=cms_core_api_call('block.geometry.sampled_extrema',['values'=>$values],null,1);
        $minima=array_values(array_filter($ext['extrema'],static fn($r):bool=>$r['kind']==='minimum'));
        // A retained interior sample below both endpoints must give at
        // least one minimum; a contradiction is a numerical failure.
        if(!$minima) throw new CmsAstronomyUnavailable('extrema_conditioning');
        if(count($minima)>1) {
            $chosen=$minima[0];
            foreach($minima as $candidate) if((float)$candidate['value']<(float)$chosen['value']) $chosen=$candidate;
            $first=$grid[$chosen['first_index']];$last=$grid[$chosen['last_index']];$value=$chosen['value'];
            $state='multiple-sampled-minima';break;
        }
        $r=$minima[0];$nextLo=$grid[$r['left_index']];$nextHi=$grid[$r['right_index']];
        $first=$grid[$r['first_index']];$last=$grid[$r['last_index']];$value=$r['value'];
        if($nextHi-$nextLo>=$hi-$lo&&$first===$last) throw new CmsAstronomyUnavailable('extrema_conditioning');
        $lo=$nextLo;$hi=$nextHi;
    }
    return ['coarse_from_utc'=>$coarseLo,'coarse_to_utc'=>$coarseHi,
        'from_utc'=>$lo,'to_utc'=>$hi,'best_from_utc'=>$first,'best_to_utc'=>$last,
        'minimum_value'=>$value,'state'=>$state];
}
function cms_astronomy_extrema_scan(int $start,int $end,int $step,array $ids,callable $sample): array {
    cms_astronomy_state_window_bounds($start,$end,$step);
    if(!$ids||count($ids)>16||count(array_unique($ids))!==count($ids))
        throw new CmsAstronomyInput('sampled_extrema_targets');
    $cache=[];
    $read=static function(int $utc)use(&$cache,$sample,$ids):array {
        if(!array_key_exists($utc,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $row=$sample($utc);
            if(!is_array($row)||array_keys($row)!==$ids) throw new CmsAstronomyUnavailable('invalid_extrema_sample');
            foreach($row as $value)
                if(!is_string($value)||!is_numeric($value)||!is_finite((float)$value))
                    throw new CmsAstronomyUnavailable('invalid_extrema_sample');
            $cache[$utc]=$row;
        }
        return $cache[$utc];
    };
    $times=cms_astronomy_coarse_epochs($start,$end,$step);
    $coarse=[];foreach($times as $utc) $coarse[]=$read($utc);
    $inputs=[];foreach($ids as $id) $inputs[]=['values'=>array_column($coarse,$id)];
    $results=cms_core_api_read_many('block.geometry.sampled_extrema',$inputs);
    $targets=[];
    foreach($ids as $i=>$id) {
        $candidates=[];
        foreach($results[$i]['extrema'] as $row) if($row['kind']==='minimum')
            $candidates[]=cms_astronomy_extrema_refine($times,$row,$id,$read);
        $targets[]=['id'=>$id,'candidates'=>$candidates];
    }
    return ['algorithm'=>'adaptive-sampled-minima-v1','coverage'=>'detected-interior-minima-only',
        'start_utc'=>$start,'end_utc_exclusive'=>$end,'step_seconds'=>$step,'coarse_samples'=>count($times),
        'evaluations'=>count($cache),'targets'=>$targets];
}
// Combine the numerical-extrema and boolean-contact kernels without a
// second physical sample or a second limb/angle formula. The final pass
// reconstructs every known sample, including the other targets' refinements.
function cms_astronomy_extrema_contacts(int $start,int $end,int $step,array $ids,callable $sample): array {
    cms_astronomy_state_window_bounds($start,$end,$step);
    $cache=[];
    $read=static function(int $utc)use(&$cache,$sample,$ids):array {
        if(!array_key_exists($utc,$cache)) {
            if(count($cache)>=2048) throw new CmsAstronomyUnavailable('event_budget');
            $row=$sample($utc);
            if(!is_array($row)||!is_array($row['values']??null)||!is_array($row['states']??null)||
                array_keys($row['values'])!==$ids||array_keys($row['states'])!==$ids)
                throw new CmsAstronomyUnavailable('invalid_combined_sample');
            foreach($row['states'] as $state) if(!is_bool($state))
                throw new CmsAstronomyUnavailable('invalid_sampled_state');
            foreach($row['values'] as $value) if(!is_string($value)||!is_numeric($value)||!is_finite((float)$value))
                throw new CmsAstronomyUnavailable('invalid_extrema_sample');
            $cache[$utc]=$row;
        }
        return $cache[$utc];
    };
    $extrema=cms_astronomy_extrema_scan($start,$end,$step,$ids,
        static fn(int $utc):array=>$read($utc)['values']);
    for($pass=1;$pass<=16;++$pass) {
        $seed=array_keys($cache);
        $contacts=cms_astronomy_state_windows($start,$end,$step,$ids,
            static fn(int $utc):array=>$read($utc)['states'],$seed);
        if(count($cache)===count($seed)) return ['extrema'=>$extrema,'contacts'=>$contacts,
            'physical_evaluations'=>count($cache),'contact_passes'=>$pass];
    }
    throw new CmsAstronomyUnavailable('event_refinement_budget');
}
function cms_astronomy_body_pair_extrema(array $in): array {
    return cms_astronomy_body_pair_search($in,false);
}
function cms_astronomy_body_pair_contact_window(array $in): array {
    return cms_astronomy_body_pair_search($in,true);
}
function cms_astronomy_body_pair_search(array $in,bool $contacts): array {
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_state_window_bounds($start,$end,$step);
    $pairs=cms_astronomy_disc_pair_options($in);$prepared=cms_astronomy_observer_request($in);
    $provider=new CmsAstronomyCandidate();$metrics=[];
    foreach($pairs as $pair) $metrics[$pair['id']]=match($pair['condition']) {
        'angular-separation'=>'separation_degrees','disc-overlap'=>'limb_gap_degrees',
        'disc-containment'=>'internal_gap_degrees'
    };
    $sample=static function(int $utc)use($provider,$in,$pairs,$prepared,$metrics):array {
        $r=cms_astronomy_disc_pair_at($provider,$in+['utc'=>$utc],$pairs,$prepared);
        $out=[];foreach($r['pairs'] as $p) $out[$p['id']]=$p[$metrics[$p['id']]];
        return ['values'=>$out,'states'=>array_column($r['pairs'],'active','id')];
    };
    if($contacts) {
        $combined=cms_astronomy_extrema_contacts($start,$end,$step,array_keys($metrics),$sample);
        $scan=$combined['extrema'];
    } else $scan=cms_astronomy_extrema_scan($start,$end,$step,array_keys($metrics),
        static fn(int $utc):array=>$sample($utc)['values']);
    foreach($scan['targets'] as &$target) $target['metric']=$metrics[$target['id']];
    unset($target);
    $base=['engine'=>$provider->angularIdentity(),'mode'=>$in['mode'],'observer'=>$in['observer'],'pairs'=>$pairs];
    if(!$contacts) return $base+['scan'=>$scan];
    $combined['extrema']=$scan;
    return $base+['coverage'=>'adaptive-sampled-contacts-only']+$combined;
}
