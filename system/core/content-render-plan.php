<?php
// Internal, request-local dependencies of already authorized content models.
// Keys and source identities never come from the HTTP request or a manifest.
function cms_content_render_demands(array $demands,callable $read): array {
    $groups=[];$results=[];$failed=[];
    foreach($demands as $job=>$requests) {
        $results[$job]=[];
        foreach($requests as $kind=>$request) {
            if (!in_array($kind,['stats','counts','fields','page','discussion'],true)) throw new LogicException('Unknown content render demand.');
            $order=$kind==='fields'?$request['order']:'';
            if (in_array($kind,['page','discussion'],true)) {
                // Full request identity includes the live placement object,
                // all filters, pagination and moderation mode.
                $key=serialize([$kind,$request]);
                if (!isset($groups[$key])) $groups[$key]=['kind'=>$kind,'order'=>'','inputs'=>[$request],'targets'=>[]];
                $groups[$key]['targets'][$job]=true;
                continue;
            }
            $key=serialize([$kind,$order]);
            if (!isset($groups[$key])) $groups[$key]=['kind'=>$kind,'order'=>$order,'inputs'=>[],'targets'=>[]];
            $g=&$groups[$key];$target=[];
            if ($kind==='fields') {
                foreach($request['entries'] as $entry) {
                    $type=$entry['type_key'];$id=$entry['entry_id'];
                    $g['inputs'][$type][$id]=['type_key'=>$type,'entry_id'=>$id];$target[$type][$id]=true;
                }
            } else foreach($request['ids'] as $id) {$g['inputs'][$id]=$id;$target[$id]=true;}
            $g['targets'][$job]=$target;
            unset($g);
        }
    }
    // Stats already count the same visible reply tree. Retain the cheaper
    // count-only aggregate for threads not requesting statistics.
    $statsKey=serialize(['stats','']);$countsKey=serialize(['counts','']);
    $sharedCounts=[];$statsData=[];$statsFailed=false;
    if (isset($groups[$statsKey],$groups[$countsKey])) {
        $sharedCounts=array_intersect_key($groups[$countsKey]['inputs'],$groups[$statsKey]['inputs']);
        if ($sharedCounts) $groups=[$statsKey=>$groups[$statsKey]]+$groups;
    }
    foreach($groups as $key=>$g) {
        $kind=$g['kind'];$inputs=[];
        if ($kind==='fields') foreach($g['inputs'] as $entries) foreach($entries as $entry) $inputs[]=$entry;
        else $inputs=array_values($g['inputs']);
        try {
            if ($kind==='counts'&&$sharedCounts&&!$statsFailed) {
                $remaining=array_values(array_diff_key($g['inputs'],$sharedCounts));
                $counts=$remaining?$read($kind,$remaining,$g['order']):[];
                $data=[];
                foreach($g['inputs'] as $id) {
                    if (isset($sharedCounts[$id])) {
                        if (isset($statsData[$id])) $data[$id]=(int)$statsData[$id]['total'];
                    } elseif (isset($counts[$id])) $data[$id]=$counts[$id];
                }
            } else $data=$inputs?$read($kind,$inputs,$g['order']):[];
            if ($kind==='stats') $statsData=$data;
        } catch(Throwable $e) {
            if ($kind==='stats') $statsFailed=true;
            foreach($g['targets'] as $job=>$target) if ($target) $failed[$job]=$e;
            $data=[];
        }
        foreach($g['targets'] as $job=>$target) {
            if (in_array($kind,['page','discussion'],true)) {$results[$job][$kind]=$data;continue;}
            if ($kind!=='fields') {$results[$job][$kind]=array_intersect_key($data,$target);continue;}
            $projection=[];
            foreach($target as $type=>$ids) if (isset($data[$type])) {
                $records=array_intersect_key($data[$type],$ids);
                if ($records) $projection[$type]=$records;
            }
            $results[$job][$kind]=$projection;
        }
    }
    return compact('results','failed');
}
// Each model advances only after its current dependencies have been resolved.
// A failed model is never retried via a separate read path; unrelated models
// continue. The caller owns the database snapshot and authenticated actor.
function cms_content_render_schedule(array $jobs,callable $read): array {
    $out=array_fill(0,count($jobs),['model'=>null,'failed'=>0]);$waiting=[];
    $fail=static function(int $i,Throwable $e) use(&$out,&$waiting): void {
        error_log('CMS: content render unavailable: '.get_class($e));
        $out[$i]=['model'=>null,'failed'=>1];unset($waiting[$i]);
    };
    $advance=static function(int $i,Generator $job) use(&$out,&$waiting): void {
        if ($job->valid()) $waiting[$i]=$job;
        else {$out[$i]=['model'=>$job->getReturn(),'failed'=>0];unset($waiting[$i]);}
    };
    foreach($jobs as $i=>$job) if ($job!==null) {
        try {$advance($i,$job);} catch(Throwable $e) {$fail($i,$e);}
    }
    while($waiting) {
        $demands=[];foreach($waiting as $i=>$job) $demands[$i]=$job->current();
        $batch=cms_content_render_demands($demands,$read);
        foreach($waiting as $i=>$job) {
            if (isset($batch['failed'][$i])) {$fail($i,$batch['failed'][$i]);continue;}
            try {$job->send($batch['results'][$i]);$advance($i,$job);} catch(Throwable $e) {$fail($i,$e);}
        }
    }
    return $out;
}
