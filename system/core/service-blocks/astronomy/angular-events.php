<?php
// SPDX-License-Identifier: MIT

function cms_astronomy_angular_targets(int $start,int $end,array $targets,int $step): array {
    if ($end<=$start||$step<60||$step>21600||$end-$start>31*86400||!$targets||count($targets)>60)
        throw new CmsAstronomyInput('invalid_event_window');
    cms_astronomy_utc($start);cms_astronomy_utc($end);
    $angles=[];foreach($targets as $name=>$v) {
        if (!is_string($name)||$name===''||(!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>=360)
            throw new CmsAstronomyInput('invalid_event_target');
        $angles[$name]=(float)$v;
    }
    return $angles;
}
// Search observed crossings in [start,end), with 1-second enclosing brackets.
// A sampled search is not a completeness theorem: same-side touches and
// multiple crossings between samples can be missed. Never imply no event
// from an empty result. Caller records sample step and bounded window.
// A left-end exact hit belongs to this window, a right-end hit to the next.
// Both normalizers are trusted, in-process callables supplied by the existing
// geometry service consumer. No request-selected callable enters a block API.
// This keeps the original binary64 normalization without a ten-decimal roundtrip.
function cms_astronomy_angular_crossings(callable $phase,int $start,int $end,array $targets,callable $normalize,callable $signed,int $step=10800): array {
    $angles=cms_astronomy_angular_targets($start,$end,$targets,$step);
    $cache=[];
    $read=static function(int $time)use($phase,$normalize,&$cache): float {
        if (!array_key_exists($time,$cache)) {
            if (count($cache)>=4096) throw new CmsAstronomyUnavailable('event_budget');
            $v=$phase($time);
            if ((!is_int($v)&&!is_float($v))||!is_finite((float)$v)) throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $cache[$time]=$normalize((float)$v);
        }
        return $cache[$time];
    };
    $events=[];$seen=[];$left=$start;$l=$read($left);
    while($left<$end) {
        $right=$left+min($step,$end-$left);$r=$read($right);
        $delta=$signed($r-$l);
        // Reject intervals that cannot be safely unwrapped under this contract.
        if (abs($delta)>=90) throw new CmsAstronomyUnavailable('event_unwrap');
        $unwrapped=$l;$next=$l+$delta;
        foreach($angles as $name=>$angle) {
            $min=min($unwrapped,$next);$max=max($unwrapped,$next);
            for($k=(int)ceil(($min-$angle-1e-10)/360.0);$k<=(int)floor(($max-$angle+1e-10)/360.0);++$k) {
                $target=$angle+360.0*$k;
                $a=$left;$b=$right;$fa=$unwrapped-$target;$fb=$next-$target;
                if ($l===$angle&&abs($fa)<1e-9) $fa=0.0;
                if ($r===$angle&&abs($fb)<1e-9) $fb=0.0;
                if ($fa===0.0&&$fb===0.0) continue; // flat interval not a crossing
                if ($fa===0.0) $b=$a;
                elseif ($fb===0.0) $a=$b;
                elseif (($fa>0)==($fb>0)) continue;
                else {
                    while($b-$a>1) {
                        $mid=$a+intdiv($b-$a,2);
                        $sample=$read($mid);
                        $fm=$sample===$angle?0.0:$unwrapped+$signed($sample-$l)-$target;
                        if ($fm===0.0) {$a=$mid;$b=$mid;break;}
                        if (($fm>0)==($fa>0)) {$a=$mid;$fa=$fm;}
                        else {$b=$mid;$fb=$fm;}
                    }
                }
                // Exclude exact end boundary. Adjacent windows can continue.
                if ($a===$end) continue;
                $key=$name.'|'.$a.'|'.$b;
                if (isset($seen[$key])) continue;
                $seen[$key]=true;
                $events[]=['target'=>$name,'angle'=>number_format($angle==0.0?0.0:$angle,10,'.',''),
                    'from_utc'=>gmdate('Y-m-d\TH:i:s\Z',$a),'to_utc'=>gmdate('Y-m-d\TH:i:s\Z',$b),
                    'direction'=>$delta>0?'increasing':'decreasing'];
            }
        }
        $left=$right;$l=$r;
    }
    usort($events,static fn($a,$b)=>[$a['from_utc'],$a['to_utc'],$a['target']]<=>[$b['from_utc'],$b['to_utc'],$b['target']]);
    return ['events'=>$events,'samples'=>count($cache),'step_seconds'=>$step,'algorithm'=>'sampled-angular-crossings-v1',
        'coverage'=>'sampled-crossings-only'];
}

// Request-owned values only. A typed angular window has one physical phase
// expression, not a PHP formula, arbitrary provider path or account input.
function cms_astronomy_window_angle(string $raw): float {
    if(strlen($raw)>40||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,3})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',$raw))
        throw new CmsAstronomyInput('invalid_event_target');
    $v=(float)$raw;
    if(!is_finite($v)||$v<0.0||$v>=360.0||($v==0.0&&preg_match('/[1-9]/',preg_split('/[eE]/',$raw,2)[0])))
        throw new CmsAstronomyInput('invalid_event_target');
    return $v;
}
function cms_astronomy_angular_window_input(array $in): array {
    $mode=$in['phase'];$bodies=$in['bodies'];$reference=$in['reference_degrees'];
    cms_astronomy_ayanamsa($in['ayanamsa']);cms_astronomy_targets($bodies);
    if(!in_array($mode,['longitude','difference','sum','fixed_difference'],true)||
        count($bodies)!==(in_array($mode,['difference','sum'],true)?2:1)||
        ($mode!=='fixed_difference'&&$reference!=='')) throw new CmsAstronomyInput('invalid_event_target');
    $fixed=$mode==='fixed_difference'?cms_astronomy_window_angle($reference):0.0;
    if(!$in['targets']||count($in['targets'])>60) throw new CmsAstronomyInput('invalid_event_window');
    $targets=[];
    foreach($in['targets'] as $row) {
        $key=$row['id'];
        if(!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$key)||isset($targets[$key])) throw new CmsAstronomyInput('invalid_event_target');
        $targets[$key]=cms_astronomy_window_angle($row['degrees']);
    }
    $start=$in['start_utc'];$end=$in['end_utc'];$step=$in['step_seconds'];
    cms_astronomy_angular_targets($start,$end,$targets,$step);
    return ['start'=>$start,'end'=>$end,'step'=>$step,'ayanamsa'=>$in['ayanamsa'],'phase'=>$mode,
        'bodies'=>$bodies,'fixed'=>$fixed,'targets'=>$targets];
}
// Raw samples come from the deployment-owned ephemeris. The exact geometric
// functions enter through the declared dependency API; fixture samplers are
// trusted in-process test code only. No account data enters this layer.
function cms_astronomy_angular_window_scan(array $request,callable $sample,callable $normalize,callable $signed): array {
    $phase=static function(int $utc)use($request,$sample,$normalize,$signed):float {
        $r=$sample($utc,$request['ayanamsa'],$request['bodies']);
        $offset=$r['ayanamsa']??null;$delta=$r['ayanamsa_delta']??null;
        foreach([$offset,$delta] as $v) if((!is_float($v)&&!is_int($v))||!is_finite((float)$v))
            throw new CmsAstronomyUnavailable('invalid_ephemeris');
        if(abs($offset)>180.0) throw new CmsAstronomyUnavailable('invalid_ephemeris');
        $rate=$signed((float)$delta);$positions=[];
        foreach($request['bodies'] as $body) {
            $p=$r['positions'][$body]??null;
            if(!is_array($p)) throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $lon=$p['longitude']??null;$speed=$p['speed']??null;
            foreach([$lon,$speed] as $v) if((!is_float($v)&&!is_int($v))||!is_finite((float)$v))
                throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $adjusted=$speed-$rate;
            if(!is_finite($adjusted)||$adjusted< -101.0||$adjusted>101.0) throw new CmsAstronomyUnavailable('invalid_ephemeris');
            $v=$normalize((float)$lon-(float)$offset);
            if(!is_finite($v)||$v<0.0||$v>360.0) throw new CmsAstronomyUnavailable('invalid_ephemeris');
            // Preserve the application adapter's second normalization at the
            // exceptional binary64 boundary where a negative tiny angle rounds to 360.
            $positions[]=$v===360.0?$normalize($v):$v;
        }
        return match($request['phase']) {
            'longitude'=>$positions[0],
            'difference'=>$normalize($positions[0]-$positions[1]),
            'sum'=>$normalize($positions[0]+$positions[1]),
            'fixed_difference'=>$normalize($positions[0]-$request['fixed'])
        };
    };
    return cms_astronomy_angular_crossings($phase,$request['start'],$request['end'],$request['targets'],$normalize,$signed,$request['step']);
}
